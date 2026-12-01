<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeysAndCertificatesPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');
        $this->admin = User::factory()->create(['auth_source' => 'local', 'is_admin' => true, 'is_active' => true]);
    }

    public function test_one_page_shows_oidc_keys_and_saml_certificates(): void
    {
        $this->actingAs($this->admin)->get(route('admin.signing.index'))
            ->assertOk()
            ->assertSee('Schlüssel &amp; Zertifikate', false)
            ->assertSee('OpenID Connect')
            ->assertSee('SAML')
            ->assertSee('Öffentliche Adresse (JWKS)')
            ->assertSee('Metadaten-Adresse');

        $this->actingAs($this->admin)->post(route('admin.oidc-keys.rotate'))->assertRedirect();
        $this->actingAs($this->admin)->post(route('admin.oidc-keys.rotate'))->assertRedirect();
        $this->actingAs($this->admin)->post(route('admin.saml-certificates.rotate'))->assertRedirect();

        $this->actingAs($this->admin)->get(route('admin.signing.index'))
            ->assertOk()
            ->assertSee('Alles in Ordnung')
            ->assertSee('Wechsel empfohlen bis')
            ->assertSee('Gültig bis')
            ->assertSee('Frühere (1)')
            ->assertSee('/.well-known/jwks.json', false)
            ->assertSee('/saml/metadata', false);
    }

    public function test_the_old_single_pages_lead_to_the_combined_page(): void
    {
        $this->actingAs($this->admin)->get('/admin/oidc-keys')->assertRedirect('/admin/signing');
        $this->actingAs($this->admin)->get('/admin/saml-certificates')->assertRedirect('/admin/signing');
    }

    public function test_the_menu_has_a_single_entry_for_both(): void
    {
        $this->actingAs($this->admin)->get(route('admin.signing.index'))
            ->assertOk()
            ->assertSee('Schlüssel &amp; Zertifikate', false)
            ->assertDontSee('OIDC-Schlüssel')
            ->assertDontSee('SAML-Zertifikate');
    }

    public function test_application_and_provider_creation_pages_explain_the_choices(): void
    {
        $this->actingAs($this->admin)->get(route('admin.providers.create'))
            ->assertOk()
            ->assertSee('Was verlangt die Anwendung?')
            ->assertSee('Client Secret');

        $this->actingAs($this->admin)->get(route('admin.applications.create'))
            ->assertOk()
            ->assertSee('Soll sich die Anwendung hier anmelden?');
    }
}
