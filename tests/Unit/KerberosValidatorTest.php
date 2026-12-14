<?php

namespace Tests\Unit;

use App\Auth\Kerberos\Asn1;
use App\Auth\Kerberos\Asn1Node;
use App\Auth\Kerberos\KerberosCrypto;
use App\Auth\Kerberos\KerberosException;
use App\Auth\Kerberos\KerberosValidator;
use App\Auth\Kerberos\Keytab;
use App\Auth\Kerberos\KeytabEntry;
use App\Auth\Kerberos\SpnegoToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\KerberosTicketFactory;

class KerberosValidatorTest extends TestCase
{
    private const NOW = 1_780_000_000;

    private function validator(KerberosTicketFactory $factory, ?callable $replay = null, int $skew = 300): KerberosValidator
    {
        return new KerberosValidator(Keytab::parse($factory->keytab()), $skew, 'HTTP', $replay);
    }

    private function assertRejected(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail("Erwartet: Ablehnung mit Grund {$reason}.");
        } catch (KerberosException $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());
        }
    }

    /** Ersetzt ein Feld [n] im AP-REQ und baut ihn neu. */
    private function replaceField(Asn1Node $apReq, int $number, string $encodedField): string
    {
        $fields = array_map(
            fn ($child) => $child->tag === (0xA0 | $number) ? $encodedField : Asn1::tlv($child->tag, $child->value),
            $apReq->unwrapSequence()->children(),
        );

        return Asn1::application(14, Asn1::sequence(...$fields));
    }

    public static function types(): array
    {
        return [
            'AES256' => [KerberosCrypto::AES256],
            'AES128' => [KerberosCrypto::AES128],
            'RC4' => [KerberosCrypto::RC4],
        ];
    }

    #[DataProvider('types')]
    public function test_valid_ticket_identifies_the_user(int $etype): void
    {
        $factory = new KerberosTicketFactory(etype: $etype);

        $identity = $this->validator($factory)->validate($factory->apReq(['now' => self::NOW, 'user' => 'jdoe']), self::NOW);

        $this->assertSame('jdoe', $identity->username());
        $this->assertSame('TEST.LOCAL', $identity->realm);
        $this->assertSame('jdoe@TEST.LOCAL', $identity->principal());
        $this->assertSame('HTTP/auth.test.local', $identity->service);
        $this->assertSame($etype, $identity->ticketEtype);
        $this->assertFalse($identity->mutualRequired);
        $this->assertNull($identity->apRep);
    }

    public function test_session_key_type_may_differ_from_service_key_type(): void
    {
        $factory = new KerberosTicketFactory(etype: KerberosCrypto::RC4);

        $identity = $this->validator($factory)->validate(
            $factory->apReq(['now' => self::NOW, 'sessionEtype' => KerberosCrypto::AES256]),
            self::NOW,
        );

        $this->assertSame(KerberosCrypto::AES256, $identity->sessionEtype);
        $this->assertSame(KerberosCrypto::RC4, $identity->ticketEtype);
    }

    public function test_ticket_encrypted_with_another_key_is_rejected(): void
    {
        $factory = new KerberosTicketFactory;
        $forged = $factory->apReq(['now' => self::NOW, 'serviceKey' => random_bytes(32)]);

        $this->assertRejected(KerberosException::NO_KEY, fn () => $this->validator($factory)->validate($forged, self::NOW));
    }

    public function test_keytab_without_matching_encryption_type_is_explained(): void
    {
        $factory = new KerberosTicketFactory(etype: KerberosCrypto::AES256);
        $rc4Only = new KerberosTicketFactory(etype: KerberosCrypto::RC4);

        try {
            $this->validator($rc4Only)->validate($factory->apReq(['now' => self::NOW]), self::NOW);
            $this->fail('Ablehnung erwartet');
        } catch (KerberosException $e) {
            $this->assertSame(KerberosException::NO_KEY, $e->reason);
            $this->assertStringContainsString('AES256', $e->getMessage());
            $this->assertStringContainsString('RC4', $e->getMessage());
        }
    }

    public function test_old_and_new_key_versions_both_work_during_password_rotation(): void
    {
        $old = new KerberosTicketFactory(kvno: 3);
        $new = new KerberosTicketFactory(kvno: 4);

        $keytab = Keytab::parse(Keytab::build([
            new KeytabEntry('TEST.LOCAL', ['HTTP', 'auth.test.local'], 1, 3, KerberosCrypto::AES256, $old->serviceKey),
            new KeytabEntry('TEST.LOCAL', ['HTTP', 'auth.test.local'], 1, 4, KerberosCrypto::AES256, $new->serviceKey),
        ]));

        $validator = new KerberosValidator($keytab);

        $this->assertSame('jdoe', $validator->validate($old->apReq(['now' => self::NOW]), self::NOW)->username());
        $this->assertSame('jdoe', $validator->validate($new->apReq(['now' => self::NOW]), self::NOW)->username());
    }

    public function test_ticket_without_key_version_is_still_decrypted(): void
    {
        $factory = new KerberosTicketFactory;

        $identity = $this->validator($factory)->validate($factory->apReq(['now' => self::NOW, 'ticketKvno' => null]), self::NOW);

        $this->assertSame('jdoe', $identity->username());
    }

    public function test_expired_ticket_is_rejected(): void
    {
        $factory = new KerberosTicketFactory;
        $apReq = $factory->apReq(['now' => self::NOW, 'endOffset' => -3600]);

        $this->assertRejected(KerberosException::TICKET_TIME, fn () => $this->validator($factory)->validate($apReq, self::NOW));
    }

    public function test_ticket_that_is_not_yet_valid_is_rejected(): void
    {
        $factory = new KerberosTicketFactory;
        $apReq = $factory->apReq(['now' => self::NOW, 'startOffset' => 3600]);

        $this->assertRejected(KerberosException::TICKET_TIME, fn () => $this->validator($factory)->validate($apReq, self::NOW));
    }

    public function test_ticket_marked_invalid_is_rejected(): void
    {
        $factory = new KerberosTicketFactory;
        // Bit 7 = invalid
        $apReq = $factory->apReq(['now' => self::NOW, 'flags' => "\x01\x00\x00\x00"]);

        $this->assertRejected(KerberosException::TICKET_TIME, fn () => $this->validator($factory)->validate($apReq, self::NOW));
    }

    public function test_client_clock_too_far_off_is_rejected_both_directions(): void
    {
        $factory = new KerberosTicketFactory;

        foreach ([-400, 400] as $offset) {
            $apReq = $factory->apReq(['now' => self::NOW, 'ctimeOffset' => $offset]);

            $this->assertRejected(KerberosException::CLOCK_SKEW, fn () => $this->validator($factory)->validate($apReq, self::NOW));
        }
    }

    public function test_small_clock_difference_is_tolerated(): void
    {
        $factory = new KerberosTicketFactory;
        $apReq = $factory->apReq(['now' => self::NOW, 'ctimeOffset' => 200]);

        $this->assertSame('jdoe', $this->validator($factory)->validate($apReq, self::NOW)->username());
    }

    public function test_the_same_token_cannot_be_used_twice(): void
    {
        $factory = new KerberosTicketFactory;
        $seen = [];
        $guard = function (string $key) use (&$seen): bool {
            if (isset($seen[$key])) {
                return false;
            }

            return $seen[$key] = true;
        };

        $apReq = $factory->apReq(['now' => self::NOW]);
        $validator = $this->validator($factory, $guard);

        $validator->validate($apReq, self::NOW);

        $this->assertRejected(KerberosException::REPLAY, fn () => $validator->validate($apReq, self::NOW));
    }

    public function test_ticket_for_another_service_class_is_rejected(): void
    {
        $factory = new KerberosTicketFactory;
        $apReq = $factory->apReq(['now' => self::NOW, 'service' => ['cifs', 'fileserver.test.local']]);

        $this->assertRejected(KerberosException::WRONG_SERVICE, fn () => $this->validator($factory)->validate($apReq, self::NOW));
    }

    public function test_service_class_is_compared_case_insensitively(): void
    {
        $factory = new KerberosTicketFactory;
        $apReq = $factory->apReq(['now' => self::NOW, 'service' => ['http', 'AUTH.test.local']]);

        $this->assertSame('jdoe', $this->validator($factory)->validate($apReq, self::NOW)->username());
    }

    public function test_authenticator_for_a_different_user_than_the_ticket_is_rejected(): void
    {
        $factory = new KerberosTicketFactory;
        $apReq = $factory->apReq(['now' => self::NOW, 'user' => 'jdoe', 'authenticatorUser' => 'admin']);

        $this->assertRejected(KerberosException::INTEGRITY, fn () => $this->validator($factory)->validate($apReq, self::NOW));
    }

    public function test_user_to_user_authentication_is_not_supported(): void
    {
        $factory = new KerberosTicketFactory;
        $message = Asn1::parse($factory->apReq(['now' => self::NOW]));
        // ap-options mit use-session-key
        $tampered = $this->replaceField($message, 2, Asn1::context(2, Asn1::bitString("\x40\x00\x00\x00")));

        $this->assertRejected(KerberosException::UNSUPPORTED, fn () => $this->validator($factory)->validate($tampered, self::NOW));
    }

    public function test_des_encrypted_ticket_is_rejected_with_a_helpful_message(): void
    {
        $factory = new KerberosTicketFactory;
        $apReq = Asn1::parse($factory->apReq(['now' => self::NOW]));

        $ticket = $apReq->unwrapSequence()->requireField(3, 'ticket')->unwrapSequence();
        $desTicket = Asn1::application(1, Asn1::sequence(
            Asn1::context(0, Asn1::integer(5)),
            Asn1::context(1, Asn1::generalString('TEST.LOCAL')),
            Asn1::context(2, KerberosTicketFactory::principal(2, ['HTTP', 'auth.test.local'])),
            Asn1::context(3, KerberosTicketFactory::encryptedData(3, 1, random_bytes(64))),
        ));

        $tampered = $this->replaceField($apReq, 3, Asn1::context(3, $desTicket));

        $this->assertNotNull($ticket);
        $this->assertRejected(KerberosException::UNSUPPORTED, fn () => $this->validator($factory)->validate($tampered, self::NOW));
    }

    public function test_garbage_is_rejected(): void
    {
        $factory = new KerberosTicketFactory;

        foreach (['', "\x00", 'hello', random_bytes(64), "\x6e\x05\x30\x03\x02\x01\x05"] as $garbage) {
            try {
                $this->validator($factory)->validate($garbage, self::NOW);
                $this->fail('Müll wurde akzeptiert');
            } catch (KerberosException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_mutual_authentication_returns_a_valid_ap_rep(): void
    {
        $factory = new KerberosTicketFactory;
        [$apReq, $sessionKey] = $factory->apReqWithSession(['now' => self::NOW, 'mutual' => true, 'cusec' => 123456]);

        $identity = $this->validator($factory)->validate($apReq, self::NOW);

        $this->assertTrue($identity->mutualRequired);
        $this->assertNotNull($identity->apRep);

        // GSS-Rahmen: 0x60, OID, 02 00, AP-REP
        $outer = Asn1::parse($identity->apRep);
        $this->assertSame(0x60, $outer->tag);

        $offset = 0;
        $this->assertSame(SpnegoToken::OID_KRB5, Asn1::read($outer->value, $offset)->asOid());
        $rest = substr($outer->value, $offset);
        $this->assertSame("\x02\x00", substr($rest, 0, 2));

        $apRep = Asn1::parse(substr($rest, 2));
        $this->assertSame(0x6F, $apRep->tag);
        $sequence = $apRep->unwrapSequence();
        $this->assertSame(15, $sequence->requireField(1, 'msg-type')->asInt());

        $encPart = $sequence->requireField(2, 'enc-part');
        $plain = KerberosCrypto::decrypt(
            $encPart->requireField(0, 'etype')->asInt(),
            $sessionKey,
            KerberosCrypto::USAGE_AP_REP,
            $encPart->requireField(2, 'cipher')->asString(),
        );

        $encApRepPart = Asn1::parse($plain);
        $this->assertSame(0x7B, $encApRepPart->tag);
        $fields = $encApRepPart->unwrapSequence();
        $this->assertSame(self::NOW, $fields->requireField(0, 'ctime')->asTime());
        $this->assertSame(123456, $fields->requireField(1, 'cusec')->asInt());
    }
}
