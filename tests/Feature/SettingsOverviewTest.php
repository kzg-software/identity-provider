<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');
        $this->admin = User::factory()->create(['name' => 'Anna Admin', 'auth_source' => 'local', 'is_admin' => true, 'is_active' => true]);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'system_name' => 'Auth',
            'base_url' => 'https://auth.example.com',
            'timezone' => 'Europe/Berlin',
            'locale' => 'de',
            'session_lifetime' => 120,
        ], $extra);
    }

    public function test_overview_shows_the_security_check_and_points_out_admins_without_second_factor(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Sicherheits-Check')
            ->assertSee('Administratoren mit Zwei-Faktor')
            ->assertSee('keinen zweiten Faktor eingerichtet')
            ->assertSee('Zuletzt geändert')
            ->assertSee('Einstellung suchen');
    }

    public function test_overview_warns_when_the_address_is_not_https(): void
    {
        SystemSetting::set('base_url', 'http://auth.example.com');

        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Die Basis-URL beginnt nicht mit https://');
    }

    public function test_saving_records_what_changed_and_the_overview_lists_it(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.update'), $this->payload(['password_min_length' => 14]))
            ->assertSessionHasNoErrors();

        $log = AuditLog::query()->where('event', 'admin.settings_updated')->latest('id')->first();
        $this->assertContains('password_min_length', $log->metadata['changed']);

        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Anna Admin')
            ->assertSee('Passwort-Mindestlänge');
    }

    public function test_export_contains_the_shared_settings_but_no_secrets_or_server_specific_values(): void
    {
        SystemSetting::set('mail_password', 'geheim');
        SystemSetting::set('mail_host', 'smtp.intern');
        SystemSetting::set('password_min_length', '14');

        $response = $this->actingAs($this->admin)->get(route('admin.settings.export'));

        $response->assertOk()->assertHeader('Content-Disposition');
        $data = json_decode($response->getContent(), true);

        $this->assertSame('auth-settings', $data['format']);
        $this->assertSame('14', $data['settings']['password_min_length']);
        $this->assertArrayNotHasKey('mail_password', $data['settings']);
        $this->assertArrayNotHasKey('mail_host', $data['settings']);
        $this->assertArrayNotHasKey('base_url', $data['settings']);
        $this->assertArrayNotHasKey('maintenance_mode', $data['settings']);
        $this->assertStringNotContainsString('geheim', $response->getContent());
    }

    public function test_export_is_for_administrators_only(): void
    {
        $user = User::factory()->create(['is_admin' => false, 'is_active' => true]);

        $this->actingAs($user)->get(route('admin.settings.export'))->assertForbidden();
    }
}
