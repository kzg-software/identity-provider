<?php

namespace Tests\Support;

use App\Auth\Kerberos\Asn1;
use App\Auth\Kerberos\KerberosCrypto;
use App\Auth\Kerberos\Keytab;
use App\Auth\Kerberos\KeytabEntry;
use App\Auth\Kerberos\SpnegoToken;

/**
 * Baut echte Kerberos-Tickets und Authenticator, so wie ein KDC und ein
 * Browser sie erzeugen würden, damit der Validator ohne Domain Controller
 * getestet werden kann. Die Aufbauten folgen RFC 4120.
 */
final class KerberosTicketFactory
{
    public string $serviceKey;

    public function __construct(
        public string $realm = 'TEST.LOCAL',
        public string $host = 'auth.test.local',
        public int $etype = KerberosCrypto::AES256,
        public int $kvno = 3,
        ?string $serviceKey = null,
    ) {
        $this->serviceKey = $serviceKey ?? random_bytes(KerberosCrypto::keyLength($etype));
    }

    /** Keytab-Datei mit dem Dienstschlüssel (und optional weiteren Einträgen). */
    public function keytab(array $extraEntries = []): string
    {
        return Keytab::build([
            new KeytabEntry($this->realm, ['HTTP', $this->host], 1, $this->kvno, $this->etype, $this->serviceKey, 1_700_000_000),
            ...$extraEntries,
        ]);
    }

    /**
     * Baut einen AP-REQ.
     *
     * @param  array{
     *     user?: string, clientRealm?: string, now?: int, ctimeOffset?: int, startOffset?: int, endOffset?: int,
     *     mutual?: bool, service?: list<string>, cusec?: int, sessionEtype?: int, sessionKey?: string,
     *     flags?: string, authenticatorUser?: string, ticketKvno?: ?int, ticketEtype?: int, serviceKey?: string
     * }  $o
     */
    public function apReq(array $o = []): string
    {
        $now = $o['now'] ?? time();
        $user = $o['user'] ?? 'jdoe';
        $clientRealm = $o['clientRealm'] ?? $this->realm;
        $sessionEtype = $o['sessionEtype'] ?? $this->etype;
        $session = $o['sessionKey'] ?? random_bytes(KerberosCrypto::keyLength($sessionEtype));
        $ticketEtype = $o['ticketEtype'] ?? $this->etype;
        $serviceKey = $o['serviceKey'] ?? $this->serviceKey;

        $encTicketPart = Asn1::application(3, Asn1::sequence(
            Asn1::context(0, Asn1::bitString($o['flags'] ?? "\x40\xA0\x00\x00")),
            Asn1::context(1, Asn1::sequence(
                Asn1::context(0, Asn1::integer($sessionEtype)),
                Asn1::context(1, Asn1::octetString($session)),
            )),
            Asn1::context(2, Asn1::generalString($clientRealm)),
            Asn1::context(3, self::principal(1, [$user])),
            Asn1::context(4, Asn1::sequence(
                Asn1::context(0, Asn1::integer(0)),
                Asn1::context(1, Asn1::octetString('')),
            )),
            Asn1::context(5, Asn1::generalizedTime($now - 60)),
            Asn1::context(6, Asn1::generalizedTime($now + ($o['startOffset'] ?? -60))),
            Asn1::context(7, Asn1::generalizedTime($now + ($o['endOffset'] ?? 36000))),
        ));

        $ticket = Asn1::application(1, Asn1::sequence(
            Asn1::context(0, Asn1::integer(5)),
            Asn1::context(1, Asn1::generalString($this->realm)),
            Asn1::context(2, self::principal(2, $o['service'] ?? ['HTTP', $this->host])),
            Asn1::context(3, self::encryptedData(
                $ticketEtype,
                array_key_exists('ticketKvno', $o) ? $o['ticketKvno'] : $this->kvno,
                KerberosCrypto::encrypt($ticketEtype, $serviceKey, KerberosCrypto::USAGE_TICKET, $encTicketPart),
            )),
        ));

        $authenticator = Asn1::application(2, Asn1::sequence(
            Asn1::context(0, Asn1::integer(5)),
            Asn1::context(1, Asn1::generalString($clientRealm)),
            Asn1::context(2, self::principal(1, [$o['authenticatorUser'] ?? $user])),
            Asn1::context(4, Asn1::integer($o['cusec'] ?? random_int(0, 999999))),
            Asn1::context(5, Asn1::generalizedTime($now + ($o['ctimeOffset'] ?? 0))),
        ));

        return Asn1::application(14, Asn1::sequence(
            Asn1::context(0, Asn1::integer(5)),
            Asn1::context(1, Asn1::integer(14)),
            Asn1::context(2, Asn1::bitString(($o['mutual'] ?? false) ? "\x20\x00\x00\x00" : "\x00\x00\x00\x00")),
            Asn1::context(3, $ticket),
            Asn1::context(4, self::encryptedData(
                $sessionEtype,
                null,
                KerberosCrypto::encrypt($sessionEtype, $session, KerberosCrypto::USAGE_AP_REQ_AUTHENTICATOR, $authenticator),
            )),
        ));
    }

    /** Das Token für "Authorization: Negotiate", wie es ein Windows-Browser schickt (SPNEGO). */
    public function spnego(array $o = []): string
    {
        return SpnegoToken::negTokenInit(
            [SpnegoToken::OID_KRB5_MS, SpnegoToken::OID_KRB5, SpnegoToken::OID_NTLM],
            SpnegoToken::gssWrap("\x01\x00", $this->apReq($o)),
        );
    }

    /** Ein rohes Kerberos-Token ohne SPNEGO. */
    public function raw(array $o = []): string
    {
        return SpnegoToken::gssWrap("\x01\x00", $this->apReq($o));
    }

    /** Fertiger Authorization-Header. */
    public function header(array $o = []): string
    {
        return 'Negotiate '.base64_encode($this->spnego($o));
    }

    /**
     * Wie apReq(), aber den Sitzungsschlüssel zurückgeben (für AP-REP-Tests).
     *
     * @return array{0: string, 1: string} [AP-REQ, Sitzungsschlüssel]
     */
    public function apReqWithSession(array $o = []): array
    {
        $sessionEtype = $o['sessionEtype'] ?? $this->etype;
        $o['sessionKey'] = random_bytes(KerberosCrypto::keyLength($sessionEtype));

        return [$this->apReq($o), $o['sessionKey']];
    }

    /** @param list<string> $parts */
    public static function principal(int $type, array $parts): string
    {
        return Asn1::sequence(
            Asn1::context(0, Asn1::integer($type)),
            Asn1::context(1, Asn1::sequence(...array_map(fn (string $p) => Asn1::generalString($p), $parts))),
        );
    }

    public static function encryptedData(int $etype, ?int $kvno, string $cipher): string
    {
        return Asn1::sequence(
            Asn1::context(0, Asn1::integer($etype)),
            $kvno === null ? '' : Asn1::context(1, Asn1::integer($kvno)),
            Asn1::context(2, Asn1::octetString($cipher)),
        );
    }
}
