<?php

namespace Tests\Feature;

use App\Auth\Kerberos\Asn1;
use App\Auth\Kerberos\KerberosCrypto;
use App\Auth\Kerberos\KerberosException;
use App\Auth\Kerberos\KerberosService;
use App\Auth\Kerberos\SpnegoToken;
use App\Directory\DirectoryConnectionResolver;
use App\Directory\LdapConnectionFactory;
use App\Models\AuditLog;
use App\Models\Directory;
use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LdapRecord\Container;
use LdapRecord\Laravel\Testing\DirectoryEmulator;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;
use Tests\Support\KerberosTicketFactory;
use Tests\TestCase;

class KerberosLoginTest extends TestCase
{
    use RefreshDatabase;

    private KerberosTicketFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');

        $this->factory = new KerberosTicketFactory;
        app(KerberosService::class)->storeUploaded($this->factory->keytab());
    }

    protected function tearDown(): void
    {
        DirectoryEmulator::tearDown();

        parent::tearDown();
    }

    private function makeDirectory(array $overrides = []): Directory
    {
        return Directory::create(array_merge([
            'name' => 'AD',
            'type' => 'active_directory',
            'domain' => 'test.local',
            'netbios_domain' => 'RL',
            'upn_suffix' => 'test.local',
            'kerberos_realm' => 'TEST.LOCAL',
            'base_dn' => 'DC=test,DC=local',
            'is_active' => true,
            'priority' => 10,
        ], $overrides));
    }

    private function emulateWithUser(Directory $directory, string $sam = 'jdoe', array $attributes = []): void
    {
        $name = DirectoryConnectionResolver::connectionName($directory);
        Container::addConnection(LdapConnectionFactory::make($directory), $name);
        DirectoryEmulator::setup($name);

        $user = new LdapUser(array_merge([
            'cn' => 'Jane Doe',
            'samaccountname' => $sam,
            'userprincipalname' => $sam.'@test.local',
            'givenname' => 'Jane',
            'sn' => 'Doe',
            'mail' => $sam.'@test.local',
            'objectguid' => (string) Str::uuid(),
        ], $attributes));
        $user->setConnection($name);
        $user->save();
    }

    private function negotiate(array $ticket = [], ?string $user = null): array
    {
        return ['Authorization' => $this->factory->header(($user ? ['user' => $user] : []) + $ticket)];
    }

    // ---------------------------------------------------------------
    // Ablauf
    // ---------------------------------------------------------------

    public function test_missing_header_asks_the_browser_for_negotiate(): void
    {
        $response = $this->get(route('auth.kerberos'));

        $response->assertStatus(401);
        $response->assertHeader('WWW-Authenticate', 'Negotiate');
    }

    public function test_valid_ticket_logs_in_the_directory_user(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        $response = $this->get(route('auth.kerberos'), $this->negotiate());

        $response->assertOk()->assertJson(['success' => true, 'redirect' => route('dashboard')]);
        $this->assertAuthenticated();

        $this->assertDatabaseHas('users', [
            'sam_account_name' => 'jdoe',
            'auth_source' => 'active_directory',
            'last_login_method' => 'windows_sso_kerberos',
        ]);

        $log = AuditLog::query()->where('event', 'login.windows_sso')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('jdoe@TEST.LOCAL', $log->metadata['principal'] ?? null);
        $this->assertSame('windows_sso_kerberos', $log->metadata['method'] ?? null);
    }

    public function test_raw_kerberos_token_without_spnego_also_works(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        $this->get(route('auth.kerberos'), ['Authorization' => 'Negotiate '.base64_encode($this->factory->raw())])
            ->assertOk()->assertJson(['success' => true]);
    }

    public function test_rc4_keytab_works_too(): void
    {
        $this->factory = new KerberosTicketFactory(etype: KerberosCrypto::RC4);
        app(KerberosService::class)->storeUploaded($this->factory->keytab());
        $this->emulateWithUser($this->makeDirectory());

        $this->get(route('auth.kerberos'), $this->negotiate())->assertOk()->assertJson(['success' => true]);
    }

    public function test_login_returns_to_the_originally_intended_url(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        $intended = 'https://auth.test/oauth/authorize?client_id=abc&response_type=code';
        $this->withSession(['url.intended' => $intended])
            ->get(route('auth.kerberos'), $this->negotiate())
            ->assertOk()
            ->assertJson(['success' => true, 'redirect' => $intended]);

        $this->assertNull(session('url.intended'));
    }

    public function test_login_resumes_a_pending_saml_request(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        $this->withSession(['saml.pending' => ['sp_id' => 1, 'request_id' => 'x', 'acs_url' => 'https://sp.test/acs', 'relay_state' => null]])
            ->get(route('auth.kerberos'), $this->negotiate())
            ->assertOk()
            ->assertJson(['success' => true, 'redirect' => route('saml.sso.resume')]);
    }

    public function test_realm_is_matched_without_regard_to_case_and_via_the_domain(): void
    {
        $this->emulateWithUser($this->makeDirectory(['kerberos_realm' => null, 'realm' => null, 'domain' => 'Test.Local']));

        $this->get(route('auth.kerberos'), $this->negotiate())->assertOk()->assertJson(['success' => true]);
    }

    public function test_user_is_found_by_user_principal_name_when_the_account_name_differs(): void
    {
        $directory = $this->makeDirectory();
        $this->emulateWithUser($directory, 'jane.doe', ['userprincipalname' => 'jdoe@test.local']);

        $this->get(route('auth.kerberos'), $this->negotiate())->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('users', ['sam_account_name' => 'jane.doe']);
    }

    public function test_mutual_authentication_sends_the_proof_back(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        [$apReq, $session] = $this->factory->apReqWithSession(['mutual' => true]);
        $token = SpnegoToken::negTokenInit([SpnegoToken::OID_KRB5], SpnegoToken::gssWrap("\x01\x00", $apReq));

        $response = $this->get(route('auth.kerberos'), ['Authorization' => 'Negotiate '.base64_encode($token)]);

        $response->assertOk();

        $header = $response->headers->get('WWW-Authenticate');
        $this->assertStringStartsWith('Negotiate ', $header);

        $resp = SpnegoToken::parse(base64_decode(substr($header, 10)));
        $this->assertSame('resp', $resp->kind);
        $this->assertSame([SpnegoToken::OID_KRB5], $resp->mechanisms);

        // Das Antwort-Token ist ein GSS-Rahmen mit AP-REP (Token-ID 02 00).
        $gss = Asn1::parse($resp->mechToken);
        $offset = 0;
        Asn1::read($gss->value, $offset);
        $rest = substr($gss->value, $offset);
        $this->assertSame("\x02\x00", substr($rest, 0, 2));

        $apRep = Asn1::parse(substr($rest, 2));
        $this->assertSame(0x6F, $apRep->tag);

        $encPart = $apRep->unwrapSequence()->requireField(2, 'enc-part');
        $plain = KerberosCrypto::decrypt(
            $encPart->requireField(0, 'etype')->asInt(),
            $session,
            KerberosCrypto::USAGE_AP_REP,
            $encPart->requireField(2, 'cipher')->asString(),
        );
        $this->assertSame(0x7B, Asn1::parse($plain)->tag);
    }

    // ---------------------------------------------------------------
    // Ablehnung
    // ---------------------------------------------------------------

    public function test_unknown_realm_does_not_fall_back_to_another_directory(): void
    {
        // Es gibt nur dieses eine Verzeichnis, aber der Benutzer kommt aus einem fremden Realm.
        $this->emulateWithUser($this->makeDirectory());

        $this->get(route('auth.kerberos'), $this->negotiate(['clientRealm' => 'OTHER.EXAMPLE']))
            ->assertStatus(401)
            ->assertJson(['error' => 'user_not_found']);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['sam_account_name' => 'jdoe']);
    }

    public function test_inactive_directory_is_not_used(): void
    {
        $this->emulateWithUser($this->makeDirectory(['is_active' => false]));

        $this->get(route('auth.kerberos'), $this->negotiate())->assertStatus(401);
        $this->assertGuest();
    }

    public function test_unknown_user_is_rejected(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        $this->get(route('auth.kerberos'), $this->negotiate([], 'nobody'))
            ->assertStatus(401)->assertJson(['error' => 'user_not_found']);

        $this->assertGuest();
    }

    public function test_computer_accounts_are_rejected(): void
    {
        $this->emulateWithUser($this->makeDirectory(), 'PC01$');

        $this->get(route('auth.kerberos'), $this->negotiate([], 'PC01$'))->assertStatus(401);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['sam_account_name' => 'PC01$']);
    }

    public function test_forged_ticket_is_rejected(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        $this->get(route('auth.kerberos'), $this->negotiate(['serviceKey' => random_bytes(32)]))
            ->assertStatus(401)->assertJson(['error' => 'kerberos_failed']);

        $this->assertGuest();
    }

    public function test_garbage_token_is_rejected(): void
    {
        $this->get(route('auth.kerberos'), ['Authorization' => 'Negotiate '.base64_encode('kein kerberos')])
            ->assertStatus(401)->assertJson(['error' => 'kerberos_failed']);

        $this->get(route('auth.kerberos'), ['Authorization' => 'Negotiate !!!nicht-base64!!!'])
            ->assertStatus(401)->assertJson(['error' => 'not_supported']);

        $this->get(route('auth.kerberos'), ['Authorization' => 'Basic '.base64_encode('a:b')])
            ->assertStatus(401)->assertJson(['error' => 'not_supported']);

        $this->assertGuest();
    }

    public function test_browser_that_only_offers_ntlm_is_not_logged_in(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        $token = SpnegoToken::negTokenInit([SpnegoToken::OID_NTLM], "NTLMSSP\x00\x01\x00\x00\x00");

        $this->get(route('auth.kerberos'), ['Authorization' => 'Negotiate '.base64_encode($token)])
            ->assertStatus(401)->assertJson(['error' => 'kerberos_failed']);

        $this->assertGuest();
    }

    public function test_browser_that_starts_with_ntlm_but_supports_kerberos_is_asked_to_retry(): void
    {
        $token = SpnegoToken::negTokenInit([SpnegoToken::OID_NTLM, SpnegoToken::OID_KRB5], "NTLMSSP\x00\x01\x00\x00\x00");

        $response = $this->get(route('auth.kerberos'), ['Authorization' => 'Negotiate '.base64_encode($token)]);

        $response->assertStatus(401);
        $header = $response->headers->get('WWW-Authenticate');
        $this->assertStringStartsWith('Negotiate ', $header);

        $resp = SpnegoToken::parse(base64_decode(substr($header, 10)));
        $this->assertSame([SpnegoToken::OID_KRB5], $resp->mechanisms);
    }

    public function test_a_captured_token_cannot_be_replayed(): void
    {
        $header = $this->factory->header();
        $service = app(KerberosService::class);
        $token = base64_decode(substr($header, 10));

        $this->assertTrue($service->authenticate($token)->isAuthenticated());

        try {
            $service->authenticate($token);
            $this->fail('Replay wurde akzeptiert');
        } catch (KerberosException $e) {
            $this->assertSame(KerberosException::REPLAY, $e->reason);
        }
    }

    public function test_repeated_failures_are_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->get(route('auth.kerberos'), ['Authorization' => 'Negotiate '.base64_encode('x')])->assertStatus(401);
        }

        $this->get(route('auth.kerberos'), ['Authorization' => 'Negotiate '.base64_encode('x')])->assertStatus(429);
    }

    // ---------------------------------------------------------------
    // Schalter
    // ---------------------------------------------------------------

    public function test_endpoint_is_off_when_windows_sso_is_turned_off(): void
    {
        $this->emulateWithUser($this->makeDirectory());
        SystemSetting::set('windows_sso_enabled', '0');

        $this->get(route('auth.kerberos'), $this->negotiate())->assertStatus(403);
        $this->assertGuest();
    }

    public function test_endpoint_reports_a_missing_keytab(): void
    {
        app(KerberosService::class)->removeUploaded();

        $this->get(route('auth.kerberos'))->assertStatus(503)->assertJson(['error' => 'not_configured']);
    }

    public function test_manual_logout_cookie_blocks_auto_login(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        $this->withCookie('auth_manual', '1')->get(route('auth.kerberos'), $this->negotiate())
            ->assertStatus(401)->assertJson(['error' => 'manual_logout']);

        $this->assertGuest();
    }

    // ---------------------------------------------------------------
    // Anmeldeseite
    // ---------------------------------------------------------------

    public function test_login_page_tries_kerberos_first_then_the_legacy_endpoint(): void
    {
        $html = $this->get(route('login'))->getContent();

        $this->assertStringContainsString('auth/kerberos', $html);
        $this->assertLessThan(strpos($html, 'auth/negotiate'), strpos($html, 'auth/kerberos'));
    }

    public function test_login_page_skips_kerberos_without_keytab(): void
    {
        app(KerberosService::class)->removeUploaded();

        $html = $this->get(route('login'))->getContent();

        $this->assertStringNotContainsString('auth/kerberos', $html);
        $this->assertStringContainsString('auth/negotiate', $html);
    }

    public function test_login_page_has_no_auto_login_when_both_ways_are_off(): void
    {
        app(KerberosService::class)->removeUploaded();
        SystemSetting::set('ntlm_legacy_enabled', '0');

        $html = $this->get(route('login'))->getContent();

        $this->assertStringNotContainsString('auth/kerberos', $html);
        $this->assertStringNotContainsString('auth/negotiate', $html);
    }

    // ---------------------------------------------------------------
    // Button "Mit Windows anmelden"
    // ---------------------------------------------------------------

    public function test_login_page_offers_a_windows_button(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Mit Windows anmelden')->assertSee('windowsLoginWrap', false);
    }

    public function test_windows_button_is_also_there_in_manual_mode_but_without_the_silent_attempt(): void
    {
        $html = $this->get(route('login', ['manual' => 1]))->getContent();

        $this->assertStringContainsString('Mit Windows anmelden', $html);
        $this->assertStringNotContainsString('run(false', $html);
        $this->assertStringContainsString('showButton();', $html);
    }

    public function test_windows_button_is_hidden_when_windows_login_is_off(): void
    {
        SystemSetting::set('windows_sso_enabled', '0');

        $this->get(route('login'))->assertOk()->assertDontSee('Mit Windows anmelden');
    }

    public function test_windows_button_can_be_turned_off_separately(): void
    {
        SystemSetting::set('windows_login_button_enabled', '0');

        $this->get(route('login'))->assertOk()->assertDontSee('Mit Windows anmelden');
    }

    public function test_windows_button_is_hidden_when_no_way_is_set_up(): void
    {
        app(KerberosService::class)->removeUploaded();
        SystemSetting::set('ntlm_legacy_enabled', '0');

        $this->get(route('login'))->assertOk()->assertDontSee('Mit Windows anmelden');
    }

    public function test_explicit_click_works_despite_the_manual_logout_lock(): void
    {
        $this->emulateWithUser($this->makeDirectory());

        // Ohne "explicit" bleibt die Sperre bestehen ...
        $this->withCookie('auth_manual', '1')->get(route('auth.kerberos'), $this->negotiate())
            ->assertStatus(401)->assertJson(['error' => 'manual_logout']);
        $this->assertGuest();

        // ... mit dem Klick auf den Button nicht.
        $this->withCookie('auth_manual', '1')->get(route('auth.kerberos', ['explicit' => 1]), $this->negotiate())
            ->assertOk()->assertJson(['success' => true]);
        $this->assertAuthenticated();
    }

    public function test_explicit_click_still_respects_the_switch_for_windows_login(): void
    {
        SystemSetting::set('windows_sso_enabled', '0');

        $this->withCookie('auth_manual', '1')->get(route('auth.kerberos', ['explicit' => 1]), $this->negotiate())
            ->assertStatus(403);
        $this->assertGuest();
    }

    // ---------------------------------------------------------------
    // Windows-Anmeldung nur aus bestimmten Netzen
    // ---------------------------------------------------------------

    private function fromAddress(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_without_networks_windows_login_is_offered_from_everywhere(): void
    {
        $this->fromAddress('203.0.113.9')->get(route('login'))->assertOk()->assertSee('Mit Windows anmelden');
    }

    public function test_login_page_offers_windows_login_inside_the_networks(): void
    {
        SystemSetting::set('windows_sso_networks', "10.0.0.0/8\n192.168.1.0/24");

        $this->fromAddress('192.168.1.55')->get(route('login'))
            ->assertOk()->assertSee('Mit Windows anmelden')->assertSee('auth/kerberos', false);
    }

    public function test_login_page_goes_straight_to_password_outside_the_networks(): void
    {
        SystemSetting::set('windows_sso_networks', '10.0.0.0/8');

        $this->fromAddress('203.0.113.9')->get(route('login'))
            ->assertOk()
            ->assertDontSee('Mit Windows anmelden')
            ->assertDontSee('auth/kerberos', false)
            ->assertDontSee('auth/negotiate', false)
            ->assertSee('Passwort');
    }

    public function test_endpoints_refuse_clients_outside_the_networks(): void
    {
        $this->emulateWithUser($this->makeDirectory());
        SystemSetting::set('windows_sso_networks', '10.0.0.0/8');

        $this->fromAddress('203.0.113.9')->get(route('auth.kerberos'), $this->negotiate())
            ->assertStatus(403)->assertJson(['error' => 'network_not_allowed']);
        $this->assertGuest();

        // Auch der Klick auf den Button (explicit) umgeht das nicht.
        $this->fromAddress('203.0.113.9')->get(route('auth.kerberos', ['explicit' => 1]), $this->negotiate())
            ->assertStatus(403);
        $this->assertGuest();

        $this->fromAddress('203.0.113.9')->get(route('auth.negotiate'))
            ->assertStatus(403)->assertJson(['error' => 'network_not_allowed']);
    }

    public function test_endpoints_work_inside_the_networks(): void
    {
        $this->emulateWithUser($this->makeDirectory());
        SystemSetting::set('windows_sso_networks', '10.0.0.0/8');

        $this->fromAddress('10.20.30.40')->get(route('auth.kerberos'), $this->negotiate())
            ->assertOk()->assertJson(['success' => true]);
        $this->assertAuthenticated();
    }

    public function test_ipv6_networks_and_single_addresses_work(): void
    {
        SystemSetting::set('windows_sso_networks', 'fd00::/8, 203.0.113.9');

        $this->fromAddress('fd12::5')->get(route('login'))->assertSee('Mit Windows anmelden');
        $this->fromAddress('203.0.113.9')->get(route('login'))->assertSee('Mit Windows anmelden');
        $this->fromAddress('203.0.113.10')->get(route('login'))->assertDontSee('Mit Windows anmelden');
    }

    public function test_webserver_login_is_ignored_outside_the_networks(): void
    {
        $this->emulateWithUser($this->makeDirectory());
        SystemSetting::set('windows_sso_networks', '10.0.0.0/8');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'REMOTE_USER' => 'RL\\jdoe'])->get(route('login'))->assertOk();
        $this->assertGuest();
    }

    public function test_webserver_login_works_inside_the_networks(): void
    {
        $this->emulateWithUser($this->makeDirectory());
        SystemSetting::set('windows_sso_networks', '10.0.0.0/8');

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1', 'REMOTE_USER' => 'RL\\jdoe'])->get(route('login'));
        $this->assertAuthenticated();
    }

    // ---------------------------------------------------------------
    // Veralteter NTLM-Endpunkt
    // ---------------------------------------------------------------

    public function test_legacy_endpoint_is_marked_deprecated(): void
    {
        $this->get(route('auth.negotiate'))->assertStatus(401)->assertHeader('Deprecation', 'true');
    }

    public function test_legacy_endpoint_can_be_switched_off(): void
    {
        SystemSetting::set('ntlm_legacy_enabled', '0');

        $this->get(route('auth.negotiate'))->assertStatus(403)->assertJson(['error' => 'disabled']);
    }
}
