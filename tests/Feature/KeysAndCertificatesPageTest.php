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

    public function test_oidc_key_page_shows_state_address_and_older_keys(): void
    {
        $this->actingAs($this->admin)->get(route('admin.oidc-keys.index'))
            ->assertOk()
            ->assertSee('Öffentliche Adresse (JWKS)');

        $this->actingAs($this->admin)->post(route('admin.oidc-keys.rotate'))->assertRedirect();
        $this->actingAs($this->admin)->post(route('admin.oidc-keys.rotate'))->assertRedirect();

        $this->actingAs($this->admin)->get(route('admin.oidc-keys.index'))
            ->assertOk()
            ->assertSee('Alles in Ordnung')
            ->assertSee('Nächster Wechsel empfohlen bis')
            ->assertSee('Frühere Schlüssel')
            ->assertSee('/.well-known/jwks.json', false);
    }

    public function test_saml_certificate_page_shows_state_and_address(): void
    {
        $this->actingAs($this->admin)->get(route('admin.saml-certificates.index'))
            ->assertOk()
            ->assertSee('Metadaten-Adresse');

        $this->actingAs($this->admin)->post(route('admin.saml-certificates.rotate'))->assertRedirect();

        $this->actingAs($this->admin)->get(route('admin.saml-certificates.index'))
            ->assertOk()
            ->assertSee('Alles in Ordnung')
            ->assertSee('Gültig bis')
            ->assertSee('/saml/metadata', false);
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
