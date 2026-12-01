<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WebauthnCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $overrides = []): User
    {
        SystemSetting::set('installed', '1');

        return User::factory()->create(array_merge([
            'auth_source' => 'local', 'is_admin' => true, 'is_active' => true,
        ], $overrides));
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('users.csv', $content);
    }

    public function test_export_returns_a_csv_of_users(): void
    {
        $admin = $this->admin(['username' => 'chef']);
        User::factory()->create(['username' => 'anna', 'email' => 'anna@example.test', 'auth_source' => 'local']);

        $body = $this->actingAs($admin)->get(route('admin.users.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('username,first_name,last_name', $body);
        $this->assertStringContainsString('anna', $body);
        $this->assertStringContainsString('chef', $body);
    }

    public function test_export_respects_the_search_filter(): void
    {
        $admin = $this->admin(['username' => 'chef']);
        User::factory()->create(['username' => 'anna', 'name' => 'Anna Muster', 'email' => 'am@example.test', 'auth_source' => 'local']);
        User::factory()->create(['username' => 'bob', 'name' => 'Bob Beispiel', 'email' => 'bb@example.test', 'auth_source' => 'local']);

        $body = $this->actingAs($admin)->get(route('admin.users.export', ['q' => 'anna']))->streamedContent();

        $this->assertStringContainsString('anna', $body);
        $this->assertStringNotContainsString('bob', $body);
    }

    public function test_import_creates_local_users(): void
    {
        $admin = $this->admin();

        $csv = "username,email,first_name,last_name,password,is_admin\n"
            ."neu1,neu1@example.test,Neu,Eins,Sicheres-Passwort-1,0\n"
            ."neu2,neu2@example.test,Neu,Zwei,,1\n";

        $response = $this->actingAs($admin)->post(route('admin.users.import.run'), ['file' => $this->csv($csv)]);
        $response->assertRedirect(route('admin.users.import'));

        $this->assertDatabaseHas('users', ['username' => 'neu1', 'email' => 'neu1@example.test', 'auth_source' => 'local']);
        $this->assertTrue(User::where('username', 'neu2')->first()->is_admin);

        $result = $response->getSession()->get('import_result');
        $this->assertSame(2, $result['created']);
        $this->assertArrayHasKey('neu2', $result['generated']);
    }

    public function test_import_updates_an_existing_local_user_without_touching_the_password(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create([
            'username' => 'anna', 'email' => 'old@example.test', 'name' => 'Alt',
            'auth_source' => 'local', 'is_active' => true,
        ]);
        $hash = $user->password;

        $csv = "username,email,name,is_active\nanna,neu@example.test,Anna Neu,0\n";
        $this->actingAs($admin)->post(route('admin.users.import.run'), ['file' => $this->csv($csv)]);

        $user->refresh();
        $this->assertSame('neu@example.test', $user->email);
        $this->assertFalse($user->is_active);
        $this->assertSame($hash, $user->password);
    }

    public function test_import_skips_a_directory_user_and_a_bad_row(): void
    {
        $admin = $this->admin();
        User::factory()->create(['username' => 'aduser', 'auth_source' => 'active_directory']);

        $csv = "username,email\naduser,x@example.test\nkaputt,keine-email\n";
        $response = $this->actingAs($admin)->post(route('admin.users.import.run'), ['file' => $this->csv($csv)]);

        $result = $response->getSession()->get('import_result');
        $this->assertSame(0, $result['created']);
        $this->assertCount(2, $result['skipped']);
    }

    public function test_bulk_lock_and_unlock(): void
    {
        $admin = $this->admin();
        $a = User::factory()->create(['auth_source' => 'local', 'is_active' => true]);
        $b = User::factory()->create(['auth_source' => 'local', 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.users.bulk'), ['action' => 'lock', 'ids' => [$a->id, $b->id]])
            ->assertRedirect(route('admin.users.index'));

        $this->assertFalse($a->fresh()->is_active);
        $this->assertFalse($b->fresh()->is_active);

        $this->actingAs($admin)->post(route('admin.users.bulk'), ['action' => 'unlock', 'ids' => [$a->id]]);
        $this->assertTrue($a->fresh()->is_active);
    }

    public function test_bulk_delete_removes_users_but_skips_self(): void
    {
        $admin = $this->admin();
        $a = User::factory()->create(['auth_source' => 'local']);

        $this->actingAs($admin)->post(route('admin.users.bulk'), ['action' => 'delete', 'ids' => [$admin->id, $a->id]]);

        $this->assertDatabaseMissing('users', ['id' => $a->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_bulk_delete_protects_the_last_local_admin(): void
    {
        // Der handelnde Admin kommt aus dem Verzeichnis, der einzige lokale
        // Admin ist das Ziel -> er darf nicht geloescht werden.
        $adActor = $this->admin(['auth_source' => 'active_directory']);
        $localAdmin = User::factory()->admin()->create(['auth_source' => 'local', 'is_active' => true]);

        $this->actingAs($adActor)->post(route('admin.users.bulk'), ['action' => 'delete', 'ids' => [$localAdmin->id]]);

        $this->assertDatabaseHas('users', ['id' => $localAdmin->id]);
    }

    // ---------------------------------------------------------------
    // Liste: Suche, Filter, Sortierung
    // ---------------------------------------------------------------

    /** @return array<int, string> Benutzernamen in der Reihenfolge der Ausgabe */
    private function listed(User $admin, array $query = []): array
    {
        $response = $this->actingAs($admin)->get(route('admin.users.index', $query))->assertOk();

        return $response->viewData('users')->getCollection()->pluck('username')->all();
    }

    public function test_list_filters_by_status_source_and_role(): void
    {
        $admin = $this->admin(['username' => 'chef', 'name' => 'Chef']);
        User::factory()->create(['username' => 'gesperrt1', 'auth_source' => 'local', 'is_active' => false]);
        User::factory()->create(['username' => 'ad1', 'auth_source' => 'active_directory', 'is_active' => true]);

        $this->assertEqualsCanonicalizing(['gesperrt1'], $this->listed($admin, ['status' => 'locked']));
        $this->assertEqualsCanonicalizing(['chef', 'ad1'], $this->listed($admin, ['status' => 'active']));
        $this->assertEqualsCanonicalizing(['ad1'], $this->listed($admin, ['source' => 'active_directory']));
        $this->assertEqualsCanonicalizing(['chef'], $this->listed($admin, ['role' => 'admin']));
        $this->assertEqualsCanonicalizing([], $this->listed($admin, ['status' => 'locked', 'source' => 'active_directory']));
    }

    public function test_list_filters_by_two_factor(): void
    {
        $admin = $this->admin(['username' => 'chef']);
        $withKey = User::factory()->create(['username' => 'mitpasskey', 'auth_source' => 'local']);
        User::factory()->create(['username' => 'ohne', 'auth_source' => 'local']);

        WebauthnCredential::forceCreate([
            'user_id' => $withKey->id, 'name' => 'Schlüssel', 'credential_id' => 'abc', 'public_key' => 'x',
            'sign_count' => 0, 'transports' => [],
        ]);

        $this->assertEqualsCanonicalizing(['mitpasskey'], $this->listed($admin, ['mfa' => 'with']));
        $this->assertEqualsCanonicalizing(['chef', 'ohne'], $this->listed($admin, ['mfa' => 'without']));
    }

    public function test_list_search_also_finds_department_and_ignores_wildcards(): void
    {
        $admin = $this->admin(['username' => 'chef']);
        User::factory()->create(['username' => 'buch1', 'auth_source' => 'local', 'department' => 'Buchhaltung']);

        $this->assertSame(['buch1'], $this->listed($admin, ['q' => 'Buchhal']));
        $this->assertCount(2, $this->listed($admin, ['q' => '%']));
    }

    public function test_list_sorts_and_puts_never_logged_in_last(): void
    {
        $admin = $this->admin(['username' => 'chef', 'last_login_at' => now()->subDay()]);
        User::factory()->create(['username' => 'frisch', 'auth_source' => 'local', 'last_login_at' => now()]);
        User::factory()->create(['username' => 'nie', 'auth_source' => 'local', 'last_login_at' => null]);

        $this->assertSame(['frisch', 'chef', 'nie'], $this->listed($admin, ['sort' => 'last_login_at', 'dir' => 'desc']));
        $this->assertSame(['chef', 'frisch', 'nie'], $this->listed($admin, ['sort' => 'last_login_at', 'dir' => 'asc']));
        // Unbekannte Spalten werden ignoriert, es bleibt bei der Sortierung nach Name.
        $this->actingAs($admin)->get(route('admin.users.index', ['sort' => 'password']))->assertOk();
    }

    public function test_export_uses_the_same_filters_as_the_list(): void
    {
        $admin = $this->admin(['username' => 'chef']);
        User::factory()->create(['username' => 'gesperrt1', 'auth_source' => 'local', 'is_active' => false]);

        $body = $this->actingAs($admin)->get(route('admin.users.export', ['status' => 'locked']))->streamedContent();

        $this->assertStringContainsString('gesperrt1', $body);
        $this->assertStringNotContainsString('chef', $body);
    }

    public function test_list_shows_readable_source_and_empty_state(): void
    {
        $admin = $this->admin();
        User::factory()->create(['auth_source' => 'active_directory']);

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()->assertSee('Active Directory')->assertDontSeeText('active_directory');

        $this->actingAs($admin)->get(route('admin.users.index', ['q' => 'gibtesnicht']))
            ->assertOk()->assertSee('Keine Benutzer gefunden')->assertSee('Filter zurücksetzen');
    }

    // ---------------------------------------------------------------
    // Detailseite
    // ---------------------------------------------------------------

    public function test_detail_page_can_lock_and_unlock_and_stays_on_the_page(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['auth_source' => 'local', 'is_active' => true, 'name' => 'Erika Muster']);

        $this->actingAs($admin)->get(route('admin.users.show', $user))
            ->assertOk()->assertSee('Konto sperren')->assertSee('Anmelden als');

        $this->actingAs($admin)->from(route('admin.users.show', $user))
            ->post(route('admin.users.bulk'), ['action' => 'lock', 'ids' => [$user->id], 'stay' => '1'])
            ->assertRedirect(route('admin.users.show', $user));

        $this->assertFalse($user->fresh()->is_active);
        $this->actingAs($admin)->get(route('admin.users.show', $user))->assertSee('Konto entsperren');
    }

    public function test_detail_page_shows_recent_activity_and_hides_directory_card_for_local_users(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['auth_source' => 'local']);
        AuditLog::record('login.success', $user);

        $this->actingAs($admin)->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('Letzte Aktivität')
            ->assertSee('Anmeldung erfolgreich')
            ->assertDontSee('Object GUID');

        $ad = User::factory()->create(['auth_source' => 'active_directory']);
        $this->actingAs($admin)->get(route('admin.users.show', $ad))->assertOk()->assertSee('Object GUID');
    }
}
