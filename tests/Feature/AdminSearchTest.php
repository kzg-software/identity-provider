<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Directory;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');
        $this->admin = User::factory()->create(['auth_source' => 'local', 'is_admin' => true, 'is_active' => true, 'name' => 'Ada Admin', 'username' => 'ada']);
    }

    public function test_only_admins_can_search(): void
    {
        $this->getJson(route('admin.search', ['q' => 'ada']))->assertUnauthorized();

        $user = User::factory()->create(['auth_source' => 'local', 'is_admin' => false, 'is_active' => true]);
        $this->actingAs($user)->getJson(route('admin.search', ['q' => 'ada']))->assertForbidden();
    }

    public function test_empty_search_lists_pages_only(): void
    {
        $response = $this->actingAs($this->admin)->getJson(route('admin.search'))->assertOk();

        $this->assertNotEmpty($response->json('pages'));
        $this->assertSame([], $response->json('users'));
        $this->assertSame([], $response->json('applications'));
    }

    public function test_finds_users_by_name_username_and_email(): void
    {
        User::factory()->create(['auth_source' => 'active_directory', 'is_active' => false, 'name' => 'Berta Beispiel', 'username' => 'bberta', 'email' => 'berta@example.org']);

        foreach (['Berta', 'bberta', 'berta@example'] as $term) {
            $users = $this->actingAs($this->admin)->getJson(route('admin.search', ['q' => $term]))->json('users');

            $this->assertCount(1, $users, $term);
            $this->assertSame('Berta Beispiel', $users[0]['title']);
            $this->assertStringContainsString('gesperrt', $users[0]['hint']);
            $this->assertStringContainsString('Active Directory', $users[0]['hint']);
        }
    }

    public function test_finds_applications_and_directories(): void
    {
        Application::create(['name' => 'Zeiterfassung', 'slug' => 'zeit', 'launch_url' => 'https://zeit.example', 'is_active' => true]);
        Directory::create(['name' => 'Zentrale AD', 'type' => 'active_directory', 'base_dn' => 'DC=a,DC=b', 'is_active' => true]);

        $json = $this->actingAs($this->admin)->getJson(route('admin.search', ['q' => 'Ze']))->json();

        $this->assertSame('Zeiterfassung', $json['applications'][0]['title']);
        $this->assertSame('Zentrale AD', $json['directories'][0]['title']);
        $this->assertStringContainsString('/admin/applications/', $json['applications'][0]['url']);
    }

    public function test_finds_pages_and_settings_by_keyword(): void
    {
        $json = $this->actingAs($this->admin)->getJson(route('admin.search', ['q' => 'smtp']))->json();

        $titles = array_column($json['pages'], 'title');
        $this->assertContains('E-Mail-Versand (SMTP)', $titles);

        $json = $this->actingAs($this->admin)->getJson(route('admin.search', ['q' => 'windows']))->json();
        $this->assertContains('Windows-Anmeldung', array_column($json['pages'], 'title'));
    }

    public function test_percent_sign_does_not_match_everything(): void
    {
        $json = $this->actingAs($this->admin)->getJson(route('admin.search', ['q' => '%']))->json();

        $this->assertSame([], $json['users']);
        $this->assertSame([], $json['applications']);
    }

    public function test_admin_pages_contain_the_search_dialog(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('open-admin-search', false)
            ->assertSee('Benutzer, Anwendung oder Einstellung suchen');
    }

    public function test_first_steps_can_be_hidden(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Erste Schritte')
            ->assertSee('dashboard_setup_hidden', false)
            ->assertSee('Erste Schritte wieder einblenden');
    }
}
