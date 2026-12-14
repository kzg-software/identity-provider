<?php

namespace Tests\Feature;

use App\Models\OidcKey;
use App\Models\SamlCertificate;
use App\Models\SystemSetting;
use App\Models\User;
use App\Oidc\OidcKeyService;
use App\Saml\SamlCertificateService;
use App\Support\KeyRotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeyRotationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');
    }

    private function admin(): User
    {
        return User::factory()->create(['auth_source' => 'local', 'is_admin' => true, 'is_active' => true]);
    }

    private function ageOidcKey(int $days): OidcKey
    {
        $key = app(OidcKeyService::class)->activeKey();
        $key->forceFill(['created_at' => now()->subDays($days), 'rotated_at' => now()->subDays($days)])->save();

        return $key->fresh();
    }

    public function test_automatic_renewal_is_on_by_default(): void
    {
        $this->assertTrue(KeyRotation::enabled('oidc'));
        $this->assertTrue(KeyRotation::enabled('saml'));
    }

    public function test_an_oidc_key_close_to_its_year_is_renewed_and_the_old_one_stays_published(): void
    {
        $old = $this->ageOidcKey(340);

        $this->assertSame(['oidc'], KeyRotation::runDue());

        $active = OidcKey::where('is_active', true)->first();
        $this->assertNotSame($old->kid, $active->kid);
        $this->assertTrue(OidcKey::where('kid', $old->kid)->exists());
        $this->assertNotNull(KeyRotation::lastRun('oidc'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'oidc.key_rotated']);
    }

    public function test_a_young_oidc_key_is_left_alone(): void
    {
        $key = $this->ageOidcKey(100);

        $this->assertSame([], KeyRotation::runDue());
        $this->assertSame($key->kid, OidcKey::where('is_active', true)->first()->kid);
    }

    public function test_nothing_is_renewed_when_the_switch_is_off(): void
    {
        $this->ageOidcKey(400);
        KeyRotation::setEnabled('oidc', false);

        $this->assertSame([], KeyRotation::runDue());
        $this->assertSame(1, OidcKey::count());
    }

    public function test_a_saml_certificate_close_to_expiry_is_renewed(): void
    {
        $old = app(SamlCertificateService::class)->activeSigningCertificate();
        $old->forceFill(['expires_at' => now()->addDays(20)])->save();

        $this->assertSame(['saml'], KeyRotation::runDue());

        $active = SamlCertificate::where('type', 'signing')->where('is_active', true)->first();
        $this->assertNotSame($old->id, $active->id);
        $this->assertTrue($active->expires_at->isAfter(now()->addYears(5)));
        $this->assertTrue(SamlCertificate::whereKey($old->id)->exists());
    }

    public function test_a_valid_saml_certificate_is_left_alone(): void
    {
        app(SamlCertificateService::class)->activeSigningCertificate();

        $this->assertSame([], KeyRotation::runDue());
        $this->assertSame(1, SamlCertificate::count());
    }

    public function test_the_command_does_the_work(): void
    {
        $this->ageOidcKey(350);

        $this->artisan('keys:rotate-due')->expectsOutput('OIDC-Schlüssel erneuert.')->assertExitCode(0);
        $this->artisan('keys:rotate-due')->expectsOutput('Nichts fällig.')->assertExitCode(0);
    }

    public function test_the_switch_can_be_changed_on_both_pages_and_the_pages_show_the_next_date(): void
    {
        $admin = $this->admin();
        $this->ageOidcKey(100);
        app(SamlCertificateService::class)->activeSigningCertificate();

        $this->actingAs($admin)->get(route('admin.signing.index'))
            ->assertOk()->assertSee('automatisch erneuern')->assertSee('Nächster automatischer Wechsel');
        $this->actingAs($admin)->get(route('admin.signing.index'))
            ->assertOk()->assertSee('automatisch erneuern')->assertSee('Nächster automatischer Wechsel');

        $this->actingAs($admin)->put(route('admin.oidc-keys.auto'), ['auto_rotate' => '0'])->assertRedirect();
        $this->actingAs($admin)->put(route('admin.saml-certificates.auto'), ['auto_rotate' => '0'])->assertRedirect();

        $this->assertFalse(KeyRotation::enabled('oidc'));
        $this->assertFalse(KeyRotation::enabled('saml'));

        $this->actingAs($admin)->get(route('admin.signing.index'))->assertSee('Du musst rechtzeitig selbst wechseln');
    }

    public function test_the_switch_is_for_administrators_only(): void
    {
        $user = User::factory()->create(['is_admin' => false, 'is_active' => true]);

        $this->actingAs($user)->put(route('admin.oidc-keys.auto'), ['auto_rotate' => '0'])->assertForbidden();
        $this->assertTrue(KeyRotation::enabled('oidc'));
    }
}
