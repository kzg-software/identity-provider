<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\MailErrorHints;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');
        $this->admin = User::factory()->create(['auth_source' => 'local', 'is_admin' => true, 'is_active' => true]);
    }

    private function settingsPayload(array $extra = []): array
    {
        return array_merge([
            'system_name' => 'Auth',
            'base_url' => 'https://auth.example.com',
            'timezone' => 'Europe/Berlin',
            'locale' => 'de',
            'session_lifetime' => 120,
        ], $extra);
    }

    public function test_certificate_check_is_on_by_default_and_can_be_switched_off(): void
    {
        $this->assertTrue(MailSettings::verifiesCertificate());

        $this->actingAs($this->admin)
            ->put(route('admin.settings.update'), $this->settingsPayload(['mail_verify_peer' => '0']))
            ->assertSessionHasNoErrors();

        $this->assertSame('0', SystemSetting::get('mail_verify_peer'));
        $this->assertFalse(MailSettings::verifiesCertificate());

        // Fehlt das Feld ganz, bleibt die Prüfung an.
        $this->actingAs($this->admin)
            ->put(route('admin.settings.update'), $this->settingsPayload())
            ->assertSessionHasNoErrors();

        $this->assertTrue(MailSettings::verifiesCertificate());
    }

    public function test_certificate_option_is_passed_to_the_smtp_transport(): void
    {
        SystemSetting::set('mail_enabled', '1');
        SystemSetting::set('mail_host', 'smtp.example.test');
        SystemSetting::set('mail_verify_peer', '0');

        MailSettings::apply();

        $this->assertFalse(config('mail.mailers.smtp.verify_peer'));
    }

    public function test_the_mail_section_shows_what_is_required_and_the_test_in_place(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('E-Mail-Versand einschalten')
            ->assertSee('Zertifikat des Servers prüfen')
            ->assertSee('Microsoft 365')
            ->assertSee('Testnachricht senden')
            ->assertSee('Du musst vorher nicht speichern');
    }

    public function test_draft_test_mail_reports_a_failure_with_a_hint_as_json(): void
    {
        // Nichts lauscht auf Port 1: die Verbindung wird sofort abgelehnt.
        $response = $this->actingAs($this->admin)->postJson(route('admin.settings.test-mail'), [
            'test_email' => 'a@example.test',
            'mail_host' => '127.0.0.1',
            'mail_port' => 1,
            'mail_encryption' => 'none',
            'mail_from_address' => 'absender@example.test',
        ]);

        $response->assertOk()->assertJson(['ok' => false]);
        $this->assertStringContainsString('Versand fehlgeschlagen', $response->json('message'));
        $this->assertNotEmpty($response->json('hint'));
    }

    public function test_test_mail_json_without_any_smtp_configuration_says_so(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.settings.test-mail'), ['test_email' => 'a@example.test'])
            ->assertOk()
            ->assertJson(['ok' => false]);
    }

    public function test_hints_explain_the_common_smtp_errors(): void
    {
        $this->assertStringContainsString('Zertifikat', MailErrorHints::explain('stream_socket_enable_crypto(): SSL operation failed: certificate verify failed'));
        $this->assertStringContainsString('Benutzername und Passwort', MailErrorHints::explain('Failed to authenticate on SMTP server: 535 Authentication unsuccessful'));
        $this->assertStringContainsString('nicht erreichbar', MailErrorHints::explain('Connection could not be established with host "smtp.x"'));
        $this->assertStringContainsString('Servername', MailErrorHints::explain('irgendetwas Unbekanntes'));
    }
}
