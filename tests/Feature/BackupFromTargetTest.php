<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Backup\BackupService;
use App\Services\Backup\DatabaseTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BackupFromTargetTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');

        // Eigener Speicherbereich, damit nichts im echten storage/ landet.
        $this->root = sys_get_temp_dir().'/idp-target-test-'.uniqid();
        foreach (['app/public', 'app/private', 'framework/backups', 'framework/testing'] as $sub) {
            File::ensureDirectoryExists($this->root.'/'.$sub);
        }
        $this->app->useStoragePath($this->root);

        // In-Memory-SQLite lässt sich nicht kopieren, der Datenbank-Export ist hier nicht das Thema.
        $this->mock(DatabaseTransfer::class, function ($mock) {
            $mock->shouldReceive('dump')->andReturnUsing(function (string $dir) {
                File::ensureDirectoryExists($dir);
                File::put($dir.'/database.sqlite', 'FAKE-DB');

                return ['driver' => 'sqlite', 'database' => 'fake.sqlite', 'tables' => 0];
            });
        });

        $this->dir = sys_get_temp_dir().'/idp-target-dir-'.uniqid();
        File::ensureDirectoryExists($this->dir);
        SystemSetting::set('auto_backup_target', 'local');
        SystemSetting::set('auto_backup_dir', $this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create([
            'auth_source' => 'local', 'is_admin' => true, 'is_active' => true,
            'password' => Hash::make('Password123!'),
        ]);
    }

    private function putBackupAtTarget(string $password = 'a-long-backup-password'): string
    {
        $built = app(BackupService::class)->create($password);
        $name = basename($built);
        File::copy($built, $this->dir.'/'.$name);
        File::deleteDirectory(dirname($built));

        return $name;
    }

    public function test_available_lists_backups_at_the_target_newest_first(): void
    {
        File::put($this->dir.'/auth-sicherung-2026-01-01-000000.authbak', 'a');
        File::put($this->dir.'/auth-sicherung-2026-03-01-000000.authbak', 'bb');
        File::put($this->dir.'/notizen.txt', 'x');

        $response = $this->actingAs($this->admin())->getJson(route('admin.backups.available'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $names = collect($response->json('files'))->pluck('name')->all();
        $this->assertSame(['auth-sicherung-2026-03-01-000000.authbak', 'auth-sicherung-2026-01-01-000000.authbak'], $names);
    }

    public function test_available_says_what_is_missing_when_the_target_is_not_set_up(): void
    {
        SystemSetting::set('auto_backup_target', 's3');
        SystemSetting::set('auto_backup_s3_bucket', '');

        $this->actingAs($this->admin())->getJson(route('admin.backups.available'))
            ->assertOk()
            ->assertJson(['ok' => false])
            ->assertJsonFragment(['message' => 'Beim S3-Ziel ist noch kein Bucket eingetragen.']);
    }

    public function test_available_is_empty_for_a_missing_local_folder(): void
    {
        SystemSetting::set('auto_backup_dir', $this->dir.'/gibt-es-nicht');

        $this->actingAs($this->admin())->getJson(route('admin.backups.available'))
            ->assertOk()
            ->assertJson(['ok' => true, 'files' => []]);
    }

    public function test_inspect_reads_a_backup_from_the_target_and_changes_nothing(): void
    {
        $name = $this->putBackupAtTarget();

        $this->actingAs($this->admin())->postJson(route('admin.backups.inspect'), [
            'source' => 'target', 'file' => $name, 'password' => 'a-long-backup-password',
        ])->assertOk()->assertJson(['ok' => true, 'files' => true])->assertJsonStructure(['created_at', 'app_version', 'database']);

        // Die Arbeitsdatei bleibt nicht liegen.
        $this->assertSame([], glob(storage_path('framework/backups/ziel-*.authbak')) ?: []);
    }

    public function test_inspect_reports_a_wrong_password_in_plain_words(): void
    {
        $name = $this->putBackupAtTarget();

        $response = $this->actingAs($this->admin())->postJson(route('admin.backups.inspect'), [
            'source' => 'target', 'file' => $name, 'password' => 'falsch-falsch-falsch',
        ])->assertOk()->assertJson(['ok' => false]);

        $this->assertNotEmpty($response->json('message'));
    }

    public function test_only_files_the_target_really_lists_can_be_used(): void
    {
        $this->actingAs($this->admin())->postJson(route('admin.backups.inspect'), [
            'source' => 'target', 'file' => '../../.env', 'password' => 'egal-egal-egal',
        ])->assertOk()->assertJson(['ok' => false, 'message' => 'Diese Sicherung liegt nicht mehr am Ziel.']);
    }

    public function test_restore_from_target_still_needs_confirmation_and_the_account_password(): void
    {
        $name = $this->putBackupAtTarget();
        $admin = $this->admin();

        $this->actingAs($admin)->from(route('admin.backups.index'))->post(route('admin.backups.restore'), [
            'source' => 'target', 'file' => $name, 'password' => 'a-long-backup-password', 'current_password' => 'Password123!',
        ])->assertSessionHasErrors('confirm');

        $this->actingAs($admin)->from(route('admin.backups.index'))->post(route('admin.backups.restore'), [
            'source' => 'target', 'file' => $name, 'password' => 'a-long-backup-password', 'current_password' => 'falsch', 'confirm' => '1',
        ])->assertSessionHasErrors('current_password');
    }

    public function test_a_backup_can_be_deleted_at_the_target_with_the_account_password(): void
    {
        File::put($this->dir.'/auth-sicherung-a.authbak', 'a');
        File::put($this->dir.'/auth-sicherung-b.authbak', 'b');
        $admin = $this->admin();

        $this->actingAs($admin)->deleteJson(route('admin.backups.target.destroy'), [
            'file' => 'auth-sicherung-a.authbak', 'current_password' => 'falsch',
        ])->assertOk()->assertJson(['ok' => false]);
        $this->assertFileExists($this->dir.'/auth-sicherung-a.authbak');

        $this->actingAs($admin)->deleteJson(route('admin.backups.target.destroy'), [
            'file' => 'auth-sicherung-a.authbak', 'current_password' => 'Password123!',
        ])->assertOk()->assertJson(['ok' => true]);

        $this->assertFileDoesNotExist($this->dir.'/auth-sicherung-a.authbak');
        $this->assertFileExists($this->dir.'/auth-sicherung-b.authbak');
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.backup_deleted']);
    }

    public function test_directory_accounts_confirm_with_a_typed_word_instead_of_a_password(): void
    {
        File::put($this->dir.'/auth-sicherung-a.authbak', 'a');
        $adAdmin = User::factory()->create(['auth_source' => 'active_directory', 'password' => null, 'is_admin' => true, 'is_active' => true]);

        $this->actingAs($adAdmin)->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('BESTÄTIGEN');

        $this->actingAs($adAdmin)->deleteJson(route('admin.backups.target.destroy'), [
            'file' => 'auth-sicherung-a.authbak', 'current_password' => 'irgendwas',
        ])->assertOk()->assertJson(['ok' => false]);
        $this->assertFileExists($this->dir.'/auth-sicherung-a.authbak');

        $this->actingAs($adAdmin)->deleteJson(route('admin.backups.target.destroy'), [
            'file' => 'auth-sicherung-a.authbak', 'current_password' => 'bestätigen',
        ])->assertOk()->assertJson(['ok' => true]);
        $this->assertFileDoesNotExist($this->dir.'/auth-sicherung-a.authbak');
    }

    public function test_directory_accounts_can_also_download_and_restore_with_the_word(): void
    {
        $adAdmin = User::factory()->create(['auth_source' => 'active_directory', 'password' => null, 'is_admin' => true, 'is_active' => true]);

        $this->actingAs($adAdmin)->from(route('admin.backups.index'))->post(route('admin.backups.download'), [
            'password' => 'a-long-backup-password', 'password_confirmation' => 'a-long-backup-password', 'current_password' => 'falsch',
        ])->assertSessionHasErrors('current_password');

        // Mit dem Wort geht die Bestätigung durch, es fehlt hier nur die Überschreib-Bestätigung.
        $this->actingAs($adAdmin)->from(route('admin.backups.index'))->post(route('admin.backups.restore'), [
            'source' => 'target', 'file' => 'x.authbak', 'password' => 'a-long-backup-password', 'current_password' => 'BESTÄTIGEN',
        ])->assertSessionHasErrors('confirm')->assertSessionDoesntHaveErrors('current_password');
    }

    public function test_only_listed_backups_can_be_deleted(): void
    {
        File::put($this->dir.'/notizen.txt', 'x');

        $this->actingAs($this->admin())->deleteJson(route('admin.backups.target.destroy'), [
            'file' => 'notizen.txt', 'current_password' => 'Password123!',
        ])->assertOk()->assertJson(['ok' => false]);

        $this->assertFileExists($this->dir.'/notizen.txt');
    }

    public function test_the_page_offers_choosing_from_the_target(): void
    {
        $this->actingAs($this->admin())->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('Welche Sicherung?')
            ->assertSee('Vom Ziel')
            ->assertSee('Datei hochladen')
            ->assertSee('Sicherungen am Ziel');
    }
}
