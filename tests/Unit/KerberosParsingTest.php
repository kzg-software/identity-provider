<?php

namespace Tests\Unit;

use App\Auth\Kerberos\Asn1;
use App\Auth\Kerberos\KerberosCrypto;
use App\Auth\Kerberos\KerberosException;
use App\Auth\Kerberos\Keytab;
use App\Auth\Kerberos\KeytabEntry;
use App\Auth\Kerberos\SpnegoToken;
use PHPUnit\Framework\TestCase;

/** ASN.1, Keytab-Format und SPNEGO-Rahmen. */
class KerberosParsingTest extends TestCase
{
    // ---------------------------------------------------------------
    // ASN.1
    // ---------------------------------------------------------------

    public function test_lengths_round_trip_across_the_short_and_long_forms(): void
    {
        foreach ([0, 1, 127, 128, 255, 256, 65535, 65536, 300000] as $length) {
            $node = Asn1::parse(Asn1::octetString(str_repeat('x', $length)));

            $this->assertSame($length, strlen($node->value), "Länge {$length}");
        }
    }

    public function test_integers_round_trip_including_values_that_need_a_sign_byte(): void
    {
        foreach ([0, 1, 5, 127, 128, 255, 256, 65535, 2147483647] as $value) {
            $this->assertSame($value, Asn1::parse(Asn1::integer($value))->asInt());
        }

        $this->assertSame(-1, Asn1::parse("\x02\x01\xFF")->asInt());
        $this->assertSame(-128, Asn1::parse("\x02\x01\x80")->asInt());
    }

    public function test_oids_round_trip(): void
    {
        foreach ([SpnegoToken::OID_KRB5, SpnegoToken::OID_KRB5_MS, SpnegoToken::OID_SPNEGO, SpnegoToken::OID_NTLM] as $oid) {
            $this->assertSame($oid, Asn1::parse(Asn1::oid($oid))->asOid());
        }

        // Bekannte Kodierung der Kerberos-OID
        $this->assertSame('2a864886f712010202', bin2hex(Asn1::oidContent(SpnegoToken::OID_KRB5)));
    }

    public function test_generalized_time_round_trips(): void
    {
        $this->assertSame(1_780_000_000, Asn1::parse(Asn1::generalizedTime(1_780_000_000))->asTime());
    }

    public function test_malformed_input_is_rejected_without_reading_out_of_bounds(): void
    {
        $bad = [
            '',
            "\x30",
            "\x30\x05\x01",                     // Länge größer als Inhalt
            "\x30\x80\x00\x00",                 // unbestimmte Länge
            "\x30\x85\x01\x00\x00\x00\x00",     // 5 Längenbytes
            "\x1F\x01\x00",                     // hohe Tag-Nummer
            "\x30\x03\x02\x01\x05\xFF",         // Rest hinter dem Element
        ];

        foreach ($bad as $input) {
            try {
                Asn1::parse($input);
                $this->fail('Akzeptiert: '.bin2hex($input));
            } catch (KerberosException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ---------------------------------------------------------------
    // Keytab
    // ---------------------------------------------------------------

    private function entry(int $kvno = 3, int $etype = KerberosCrypto::AES256, string $realm = 'FIRMA.LOCAL'): KeytabEntry
    {
        return new KeytabEntry($realm, ['HTTP', 'auth.firma.local'], 1, $kvno, $etype, random_bytes(KerberosCrypto::keyLength($etype)), 1_700_000_000);
    }

    public function test_keytab_round_trips(): void
    {
        $entries = [$this->entry(3), $this->entry(3, KerberosCrypto::AES128), $this->entry(3, KerberosCrypto::RC4)];

        $keytab = Keytab::parse(Keytab::build($entries));

        $this->assertCount(3, $keytab->entries);
        $this->assertSame('HTTP/auth.firma.local@FIRMA.LOCAL', $keytab->entries[0]->principal());
        $this->assertSame($entries[0]->key, $keytab->entries[0]->key);
        $this->assertSame([KerberosCrypto::AES256, KerberosCrypto::AES128, KerberosCrypto::RC4], array_map(fn ($e) => $e->etype, $keytab->entries));
        $this->assertSame(['HTTP/auth.firma.local@FIRMA.LOCAL'], $keytab->principals());
        $this->assertFalse($keytab->onlyLegacyKeys());
    }

    public function test_keytab_reads_32_bit_key_versions(): void
    {
        $keytab = Keytab::parse(Keytab::build([$this->entry(300)]));

        $this->assertSame(300, $keytab->entries[0]->kvno);
    }

    public function test_entries_are_returned_newest_key_version_first(): void
    {
        $keytab = Keytab::parse(Keytab::build([$this->entry(2), $this->entry(5), $this->entry(4)]));

        $this->assertSame([5, 4, 2], array_map(fn ($e) => $e->kvno, $keytab->entriesFor(KerberosCrypto::AES256)));
    }

    public function test_keytab_with_only_rc4_is_flagged_as_legacy(): void
    {
        $keytab = Keytab::parse(Keytab::build([$this->entry(1, KerberosCrypto::RC4)]));

        $this->assertTrue($keytab->onlyLegacyKeys());
        $this->assertCount(1, $keytab->usableEntries());
    }

    public function test_deleted_entries_are_skipped(): void
    {
        $binary = Keytab::build([$this->entry(1)]);
        // Lücke (negative Länge) vor dem Eintrag einfügen
        $hole = pack('N', 0xFFFFFFFC).str_repeat("\x00", 4);
        $binary = substr($binary, 0, 2).$hole.substr($binary, 2);

        $this->assertCount(1, Keytab::parse($binary)->entries);
    }

    public function test_summary_groups_by_principal(): void
    {
        $summary = Keytab::parse(Keytab::build([$this->entry(3), $this->entry(3, KerberosCrypto::RC4)]))->summary();

        $this->assertCount(1, $summary);
        $this->assertSame('FIRMA.LOCAL', $summary[0]['realm']);
        $this->assertSame([3], $summary[0]['kvnos']);
        $this->assertTrue($summary[0]['usable']);
    }

    public function test_invalid_keytabs_are_rejected(): void
    {
        $valid = Keytab::build([$this->entry()]);

        foreach (['', 'hallo', "\x05", "\x05\x01".str_repeat("\x00", 20), substr($valid, 0, -5), str_repeat('A', 300000)] as $input) {
            try {
                Keytab::parse($input);
                $this->fail('Akzeptiert: '.substr(bin2hex($input), 0, 20));
            } catch (KerberosException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ---------------------------------------------------------------
    // SPNEGO
    // ---------------------------------------------------------------

    public function test_negotiate_token_from_windows_browser_is_parsed(): void
    {
        $gss = SpnegoToken::gssWrap("\x01\x00", 'APREQ');
        $token = SpnegoToken::negTokenInit([SpnegoToken::OID_KRB5_MS, SpnegoToken::OID_KRB5, SpnegoToken::OID_NTLM], $gss);

        $parsed = SpnegoToken::parse($token);

        $this->assertSame('init', $parsed->kind);
        $this->assertSame([SpnegoToken::OID_KRB5_MS, SpnegoToken::OID_KRB5, SpnegoToken::OID_NTLM], $parsed->mechanisms);
        $this->assertSame($gss, $parsed->mechToken);
        $this->assertSame('APREQ', SpnegoToken::apRequestFrom($parsed->mechToken));
    }

    public function test_raw_kerberos_token_without_spnego_is_parsed(): void
    {
        $parsed = SpnegoToken::parse(SpnegoToken::gssWrap("\x01\x00", 'APREQ'));

        $this->assertSame('krb5', $parsed->kind);
        $this->assertSame('APREQ', SpnegoToken::apRequestFrom($parsed->mechToken));
    }

    public function test_follow_up_token_is_parsed(): void
    {
        $parsed = SpnegoToken::parse(SpnegoToken::negTokenResp(SpnegoToken::ACCEPT_INCOMPLETE, SpnegoToken::OID_KRB5, 'TOKEN'));

        $this->assertSame('resp', $parsed->kind);
        $this->assertSame([SpnegoToken::OID_KRB5], $parsed->mechanisms);
        $this->assertSame('TOKEN', $parsed->mechToken);
    }

    public function test_raw_ntlm_token_is_reported_as_ntlm_only(): void
    {
        try {
            SpnegoToken::parse("NTLMSSP\x00\x01\x00\x00\x00");
            $this->fail('Ablehnung erwartet');
        } catch (KerberosException $e) {
            $this->assertSame(KerberosException::NTLM_ONLY, $e->reason);
        }
    }

    public function test_kerberos_error_token_is_not_mistaken_for_an_ap_req(): void
    {
        $this->expectException(KerberosException::class);

        SpnegoToken::apRequestFrom(SpnegoToken::gssWrap("\x03\x00", 'KRB-ERROR'));
    }
}
