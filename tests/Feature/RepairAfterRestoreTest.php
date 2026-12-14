<?php

namespace Tests\Feature;

use App\Console\Commands\RepairAfterRestore;
use App\Services\Backup\DatabaseTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RepairAfterRestoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_tables_only_in_the_current_system_are_found_for_removal(): void
    {
        $this->assertSame(
            ['workflows', 'scim_targets'],
            DatabaseTransfer::leftoverTables(['users', 'workflows', 'settings', 'scim_targets'], ['users', 'settings'])
        );
        $this->assertSame([], DatabaseTransfer::leftoverTables(['users'], ['users', 'extra']));
    }

    public function test_table_names_are_read_from_the_migration_preview(): void
    {
        $output = "CreateWorkflowsTables: create table `workflows` (`id` bigint)\nCreateWorkflowsTables: create table `workflow_versions` (`id` bigint)\nAddX: alter table `users` add `x` int\n";

        $this->assertSame(['workflows', 'workflow_versions'], RepairAfterRestore::createdTables($output));
        $this->assertSame(['workflows'], RepairAfterRestore::createdTables('Migration: create table "workflows" ("id" integer)'));
    }

    public function test_a_table_that_blocks_a_pending_migration_is_dropped_and_created_again(): void
    {
        // Zustand nach der Wiederherstellung einer älteren Sicherung: Die Tabelle gibt es,
        // aber die Migrationstabelle kennt ihre Migration nicht.
        DB::table('migrations')->where('migration', 'like', '%create_workflows_tables')->delete();
        DB::table('workflows')->insert([
            'phase' => 'login', 'name' => 'Alt', 'graph' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(0, Artisan::call('db:repair-after-restore', ['--force' => true]));

        $this->assertTrue(Schema::hasTable('workflows'));
        $this->assertSame(0, DB::table('workflows')->where('name', 'Alt')->count());
        $this->assertTrue(DB::table('migrations')->where('migration', 'like', '%create_workflows_tables')->exists());
    }

    public function test_the_workflow_migration_survives_leftover_tables_and_uses_a_short_index_name(): void
    {
        // Ein abgebrochener Lauf (MySQL) hinterlässt die Tabellen, aber keinen Eintrag in der Migrationstabelle.
        DB::table('migrations')->where('migration', 'like', '%create_workflows_tables')->delete();

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertTrue(Schema::hasIndex('workflow_acceptances', 'wf_accept_user_doc_ver_unique'));
        $this->assertLessThanOrEqual(64, strlen('wf_accept_user_doc_ver_unique'));
    }

    public function test_nothing_happens_when_no_table_is_in_the_way(): void
    {
        $this->artisan('db:repair-after-restore', ['--force' => true])
            ->expectsOutput('Keine Tabelle steht einer offenen Migration im Weg.')
            ->assertExitCode(0);
    }
}
