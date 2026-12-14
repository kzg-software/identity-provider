<?php

namespace Tests\Feature;

use App\Auth\Kerberos\KerberosCrypto;
use App\Auth\Kerberos\KerberosService;
use App\Auth\Kerberos\Keytab;
use App\Auth\Kerberos\KeytabEntry;
use App\Directory\DirectoryConnectionResolver;
use App\Directory\LdapConnectionFactory;
use App\Models\AuditLog;
use App\Models\Directory;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use LdapRecord\Container;
use LdapRecord\Laravel\Testing\DirectoryEmulator;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;
use Tests\Support\KerberosTicketFactory;
use Tests\TestCase;

class KerberosAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');
        $this->admin = User::factory()->create(['auth_source' => 'local', 'is_admin' => true, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        DirectoryEmulator::tearDown();

        parent::tearDown();
    }

    private function keytabUpload(KerberosTicketFactory $factory): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('auth.keytab', $factory->keytab());
    }

    public function test_only_admins_can_open_the_page(): void
    {
        $user = User::factory()->create(['auth_source' => 'local', 'is_admin' => false, 'is_active' => true]);

        $this->actingAs($user)->get(route('admin.kerberos.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.kerberos.upload'), [])->assertForbidden();
        $this->actingAs($user)->get(route('admin.kerberos.probe'))->assertForbidden();
    }

    public function test_page_explains_what_is_missing_without_a_keytab(): void
    {
        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('Noch nicht eingerichtet')
            ->assertSee('Kerberos einrichten')
            ->assertSee('nicht eingerichtet')
            ->assertSee('HTTP/'.parse_url((string) config('app.url'), PHP_URL_HOST), false);
    }

    public function test_keytab_upload_is_validated_stored_encrypted_and_shown(): void
    {
        $factory = new KerberosTicketFactory(realm: 'FIRMA.LOCAL', host: 'auth.firma.local');

        $this->actingAs($this->admin)
            ->post(route('admin.kerberos.upload'), ['keytab' => $this->keytabUpload($factory)])
            ->assertRedirect()
            ->assertSessionHas('status');

        $stored = (string) SystemSetting::get('kerberos_keytab');
        $this->assertNotSame('', $stored);
        $this->assertStringNotContainsString(base64_encode($factory->serviceKey), $stored);
        $this->assertStringNotContainsString(bin2hex($factory->serviceKey), $stored);

        $this->assertTrue(app(KerberosService::class)->isConfigured());
        $this->assertNotNull(AuditLog::query()->where('event', 'kerberos.keytab_uploaded')->first());

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('HTTP/auth.firma.local@FIRMA.LOCAL')
            ->assertSee('AES256-CTS-HMAC-SHA1-96')
            ->assertSee('keins zugeordnet')
            ->assertDontSee(bin2hex($factory->serviceKey));
    }

    public function test_realm_without_a_directory_is_pointed_out_and_with_one_it_is_matched(): void
    {
        $factory = new KerberosTicketFactory(realm: 'FIRMA.LOCAL', host: 'auth.firma.local');
        app(KerberosService::class)->storeUploaded($factory->keytab());

        Directory::create(['name' => 'Firmen-AD', 'type' => 'active_directory', 'domain' => 'firma.local', 'kerberos_realm' => 'FIRMA.LOCAL', 'is_active' => true]);

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('Firmen-AD')
            ->assertDontSee('keins zugeordnet');
    }

    public function test_invalid_uploads_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.kerberos.upload'), ['keytab' => UploadedFile::fake()->createWithContent('x.keytab', 'das ist kein keytab')])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertFalse(app(KerberosService::class)->isConfigured());

        // Keytab nur mit nicht unterstütztem Typ (DES)
        $des = Keytab::build([new KeytabEntry('FIRMA.LOCAL', ['HTTP', 'x'], 1, 1, 3, random_bytes(8))]);

        $this->actingAs($this->admin)
            ->post(route('admin.kerberos.upload'), ['keytab' => UploadedFile::fake()->createWithContent('des.keytab', $des)])
            ->assertSessionHas('error');

        $this->assertFalse(app(KerberosService::class)->isConfigured());

        $this->actingAs($this->admin)->post(route('admin.kerberos.upload'), [])->assertSessionHasErrors('keytab');
    }

    public function test_keytab_can_be_removed(): void
    {
        app(KerberosService::class)->storeUploaded((new KerberosTicketFactory)->keytab());

        $this->actingAs($this->admin)->delete(route('admin.kerberos.destroy'))->assertRedirect();

        $this->assertFalse(app(KerberosService::class)->isConfigured());
        $this->assertNotNull(AuditLog::query()->where('event', 'kerberos.keytab_removed')->first());
    }

    public function test_keytab_file_from_the_environment_takes_precedence_and_blocks_uploads(): void
    {
        $factory = new KerberosTicketFactory(realm: 'ENV.LOCAL', host: 'auth.env.local');
        $path = tempnam(sys_get_temp_dir(), 'krb');
        file_put_contents($path, $factory->keytab());
        config(['kerberos.keytab_path' => $path]);

        try {
            $this->assertTrue(app(KerberosService::class)->isConfigured());

            $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
                ->assertOk()->assertSee('KERBEROS_KEYTAB', false)->assertSee('HTTP/auth.env.local@ENV.LOCAL');

            $this->actingAs($this->admin)
                ->post(route('admin.kerberos.upload'), ['keytab' => $this->keytabUpload(new KerberosTicketFactory)])
                ->assertSessionHas('error');
        } finally {
            @unlink($path);
        }
    }

    public function test_missing_keytab_file_is_reported(): void
    {
        config(['kerberos.keytab_path' => '/nicht/vorhanden.keytab']);

        $this->assertFalse(app(KerberosService::class)->isConfigured());

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()->assertSee('existiert nicht oder ist nicht lesbar');
    }

    public function test_the_three_switches_are_saved_together(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.kerberos.settings'), ['windows_sso_enabled' => '1', 'windows_login_button_enabled' => '0', 'ntlm_legacy_enabled' => '0'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertTrue(SystemSetting::windowsSsoEnabled());
        $this->assertFalse(SystemSetting::windowsLoginButtonEnabled());
        $this->assertFalse(SystemSetting::ntlmLegacyEnabled());
        $this->assertNotNull(AuditLog::query()->where('event', 'kerberos.settings_changed')->first());

        $this->actingAs($this->admin)
            ->put(route('admin.kerberos.settings'), ['windows_sso_enabled' => '0', 'windows_login_button_enabled' => '1', 'ntlm_legacy_enabled' => '1'])
            ->assertRedirect();

        $this->assertFalse(SystemSetting::windowsSsoEnabled());
        $this->assertTrue(SystemSetting::windowsLoginButtonEnabled());
        $this->assertTrue(SystemSetting::ntlmLegacyEnabled());
    }

    public function test_networks_are_saved_normalised_and_the_own_address_is_shown(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.kerberos.settings'), [
                'windows_sso_enabled' => '1',
                'windows_sso_networks' => "10.0.0.0/8, 192.168.1.0/24\n 127.0.0.1 ",
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame("10.0.0.0/8\n192.168.1.0/24\n127.0.0.1", SystemSetting::windowsSsoNetworks());

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('Deine Adresse laut System')
            ->assertSee('liegt in den eingetragenen Netzen');

        $this->actingAs($this->admin)
            ->put(route('admin.kerberos.settings'), ['windows_sso_enabled' => '1', 'windows_sso_networks' => '10.0.0.0/8'])
            ->assertRedirect();

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()->assertSee('liegt außerhalb');
    }

    public function test_empty_networks_mean_no_restriction(): void
    {
        SystemSetting::set('windows_sso_networks', '10.0.0.0/8');

        $this->actingAs($this->admin)
            ->put(route('admin.kerberos.settings'), ['windows_sso_enabled' => '1', 'windows_sso_networks' => ''])
            ->assertRedirect();

        $this->assertSame('', SystemSetting::windowsSsoNetworks());

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))->assertOk()->assertSee('keine Einschränkung');
    }

    public function test_invalid_networks_are_rejected_and_nothing_is_saved(): void
    {
        SystemSetting::set('windows_sso_networks', '10.0.0.0/8');

        $this->actingAs($this->admin)
            ->put(route('admin.kerberos.settings'), ['windows_sso_enabled' => '0', 'windows_sso_networks' => "10.0.0.0/33\nbanane"])
            ->assertSessionHasErrors('windows_sso_networks');

        $this->assertSame('10.0.0.0/8', SystemSetting::windowsSsoNetworks());
        $this->assertTrue(SystemSetting::windowsSsoEnabled());
    }

    public function test_overview_lists_all_ways_of_windows_login(): void
    {
        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('Kerberos')
            ->assertSee('Webserver')
            ->assertSee('NTLM')
            ->assertSee('veraltet')
            ->assertSee('Button „Mit Windows anmelden“', false);
    }

    public function test_webserver_login_is_shown_as_detected_when_the_server_reports_a_user(): void
    {
        $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_USER' => 'FIRMA\\jdoe'])
            ->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('Für diese Seite meldet der Webserver');
    }

    public function test_setup_guide_uses_the_values_of_this_system(): void
    {
        Directory::create(['name' => 'AD', 'type' => 'active_directory', 'domain' => 'rieger-ludwig.local', 'netbios_domain' => 'RL', 'is_active' => true]);
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('Kerberos einrichten')
            ->assertSee('setspn -S HTTP/'.$host.' RL', false)
            ->assertSee('svc-auth@RIEGER-LUDWIG.LOCAL', false)
            ->assertSee('Kopieren')
            ->assertSee('Schritt 1: Dienstkonto anlegen');
    }

    public function test_a_finished_setup_is_summarised_and_the_guide_stays_available(): void
    {
        $factory = new KerberosTicketFactory;
        app(KerberosService::class)->storeUploaded($factory->keytab());
        Directory::create(['name' => 'AD', 'type' => 'active_directory', 'domain' => 'test.local', 'kerberos_realm' => 'TEST.LOCAL', 'is_active' => true]);
        SystemSetting::set('kerberos_probe_ok_at', now()->toIso8601String());

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('Windows-Anmeldung läuft')
            ->assertSee('Alle 7 Schritte sind erledigt')
            ->assertSee('Anzeigen und ändern');
    }

    public function test_setup_guide_ticks_off_what_is_done(): void
    {
        $factory = new KerberosTicketFactory(realm: 'FIRMA.LOCAL', host: 'auth.firma.local');
        app(KerberosService::class)->storeUploaded($factory->keytab());
        Directory::create(['name' => 'AD', 'type' => 'active_directory', 'domain' => 'firma.local', 'kerberos_realm' => 'FIRMA.LOCAL', 'is_active' => true]);

        $html = $this->actingAs($this->admin)->get(route('admin.kerberos.index'))->getContent();

        $this->assertStringContainsString('5 von 7 Schritten erledigt', $html);
    }

    public function test_a_successful_probe_ticks_off_the_last_steps(): void
    {
        $factory = new KerberosTicketFactory;
        app(KerberosService::class)->storeUploaded($factory->keytab());
        $directory = Directory::create([
            'name' => 'AD', 'type' => 'active_directory', 'domain' => 'test.local', 'kerberos_realm' => 'TEST.LOCAL',
            'base_dn' => 'DC=test,DC=local', 'is_active' => true,
        ]);
        $name = DirectoryConnectionResolver::connectionName($directory);
        Container::addConnection(LdapConnectionFactory::make($directory), $name);
        DirectoryEmulator::setup($name);
        $ldap = new LdapUser(['cn' => 'Jane', 'samaccountname' => 'jdoe', 'userprincipalname' => 'jdoe@test.local', 'objectguid' => (string) Str::uuid()]);
        $ldap->setConnection($name);
        $ldap->save();

        $this->actingAs($this->admin)->get(route('admin.kerberos.probe'), ['Authorization' => $factory->header()])->assertOk();

        $this->assertNotNull(SystemSetting::get('kerberos_probe_ok_at'));
        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()->assertSee('Alle 7 Schritte sind erledigt')->assertSee('Letzter erfolgreicher Test');
    }

    public function test_legacy_endpoint_is_on_by_default(): void
    {
        $this->assertTrue(SystemSetting::ntlmLegacyEnabled());
    }

    // ---------------------------------------------------------------
    // Diagnose
    // ---------------------------------------------------------------

    public function test_probe_asks_for_negotiate_first(): void
    {
        app(KerberosService::class)->storeUploaded((new KerberosTicketFactory)->keytab());

        $this->actingAs($this->admin)->get(route('admin.kerberos.probe'))
            ->assertStatus(401)->assertHeader('WWW-Authenticate', 'Negotiate');
    }

    public function test_probe_reports_who_the_server_sees_without_logging_anyone_in(): void
    {
        $factory = new KerberosTicketFactory;
        app(KerberosService::class)->storeUploaded($factory->keytab());

        $directory = Directory::create([
            'name' => 'AD', 'type' => 'active_directory', 'domain' => 'test.local', 'kerberos_realm' => 'TEST.LOCAL',
            'base_dn' => 'DC=test,DC=local', 'is_active' => true,
        ]);
        $name = DirectoryConnectionResolver::connectionName($directory);
        Container::addConnection(LdapConnectionFactory::make($directory), $name);
        DirectoryEmulator::setup($name);
        $ldap = new LdapUser(['cn' => 'Jane Doe', 'displayname' => 'Jane Doe', 'samaccountname' => 'jdoe', 'userprincipalname' => 'jdoe@test.local', 'objectguid' => (string) Str::uuid()]);
        $ldap->setConnection($name);
        $ldap->save();

        $response = $this->actingAs($this->admin)->get(route('admin.kerberos.probe'), ['Authorization' => $factory->header()]);

        $response->assertOk()->assertJson([
            'ok' => true,
            'principal' => 'jdoe@TEST.LOCAL',
            'directory' => 'AD',
            'user' => 'Jane Doe',
            'message' => null,
        ]);

        $this->assertDatabaseMissing('users', ['sam_account_name' => 'jdoe']);
    }

    public function test_probe_says_what_to_fix_when_the_realm_has_no_directory(): void
    {
        $factory = new KerberosTicketFactory;
        app(KerberosService::class)->storeUploaded($factory->keytab());

        $this->actingAs($this->admin)->get(route('admin.kerberos.probe'), ['Authorization' => $factory->header()])
            ->assertOk()
            ->assertJson(['ok' => true, 'directory' => null])
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Kerberos Realm') && str_contains($m, 'TEST.LOCAL'));
    }

    public function test_probe_shows_the_exact_reason_to_admins(): void
    {
        $factory = new KerberosTicketFactory;
        app(KerberosService::class)->storeUploaded($factory->keytab());

        $response = $this->actingAs($this->admin)->get(route('admin.kerberos.probe'), [
            'Authorization' => $factory->header(['serviceKey' => random_bytes(32)]),
        ]);

        $response->assertOk()->assertJson(['ok' => false, 'reason' => 'no_key']);
        $this->assertStringContainsString('Keytab', $response->json('message'));
    }

    public function test_status_page_warns_about_the_deprecated_endpoint(): void
    {
        $this->actingAs($this->admin)->get(route('admin.status.index'))
            ->assertOk()
            ->assertSee('Kerberos-Anmeldung')
            ->assertSee('NTLM');
    }

    public function test_rc4_only_keytab_gets_a_warning(): void
    {
        app(KerberosService::class)->storeUploaded((new KerberosTicketFactory(etype: KerberosCrypto::RC4))->keytab());

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()->assertSee('nur den veralteten Schlüsseltyp RC4');
    }
}
