<?php

namespace App\Auth\Kerberos;

use Closure;

/**
 * Prüft einen Kerberos AP-REQ (RFC 4120, Abschnitt 3.2) gegen die Schlüssel
 * aus einem Keytab, ohne Kerberos-Bibliothek und ohne PHP-Erweiterung:
 *
 *  1. Ticket mit dem Dienstschlüssel entschlüsseln. Das kann nur der KDC
 *     erzeugt haben, das beweist die Echtheit des Tickets.
 *  2. Authenticator mit dem darin liegenden Sitzungsschlüssel entschlüsseln.
 *     Das beweist, dass der Client das Ticket auch wirklich besitzt.
 *  3. Namen, Gültigkeit, Uhrzeit und Wiederverwendung prüfen.
 *
 * Die PAC (Gruppen-SIDs im Ticket) wird nicht ausgewertet. Gruppen und
 * Rechte kommen wie bei jeder anderen Anmeldung aus dem Verzeichnis.
 */
final class KerberosValidator
{
    /**
     * @param  ?Closure(string, int): bool  $replayGuard  merkt sich den Schlüssel für $ttl Sekunden; false, wenn er schon bekannt war
     */
    public function __construct(
        private readonly Keytab $keytab,
        private readonly int $clockSkew = 300,
        private readonly string $serviceClass = 'HTTP',
        private readonly ?Closure $replayGuard = null,
    ) {}

    public function validate(string $apRequest, ?int $now = null): KerberosIdentity
    {
        $now ??= time();

        $message = Asn1::parse($apRequest);

        if ($message->tag !== 0x6E) {
            throw new KerberosException('Das Token enthält keinen AP-REQ.');
        }

        $request = $message->unwrapSequence();

        if ($request->requireField(0, 'pvno')->asInt() !== 5 || $request->requireField(1, 'msg-type')->asInt() !== 14) {
            throw new KerberosException('Kein Kerberos-5-AP-REQ.');
        }

        $options = $request->requireField(2, 'ap-options')->bitStringBytes();
        $optionBits = $options === '' ? 0 : ord($options[0]);

        if ($optionBits & 0x40) {
            throw new KerberosException('Ticket-Verschlüsselung mit Sitzungsschlüssel (User-to-User) wird nicht unterstützt.', KerberosException::UNSUPPORTED);
        }

        $mutualRequired = (bool) ($optionBits & 0x20);

        // --- Ticket ---------------------------------------------------
        $ticketNode = $request->requireField(3, 'ticket');

        if ($ticketNode->tag !== 0x61) {
            throw new KerberosException('Ticket hat die falsche Form.');
        }

        $ticket = $ticketNode->unwrapSequence();
        $ticketRealm = $ticket->requireField(1, 'realm')->asString();
        [, $serviceName] = self::principal($ticket->requireField(2, 'sname'));
        [$ticketEtype, $ticketKvno, $ticketCipher] = self::encryptedData($ticket->requireField(3, 'enc-part'));

        if ($serviceName === [] || strcasecmp($serviceName[0], $this->serviceClass) !== 0) {
            throw new KerberosException(
                'Das Ticket gilt für den Dienst "'.implode('/', $serviceName).'", erwartet wird '.$this->serviceClass.'/<Hostname>. SPN prüfen.',
                KerberosException::WRONG_SERVICE,
            );
        }

        $service = implode('/', $serviceName);

        $plain = $this->decryptTicket($ticketEtype, $ticketKvno, $ticketCipher, $service, $ticketRealm);

        $encTicket = Asn1::parse($plain, allowTrailing: true)->unwrapSequence();

        $flags = $encTicket->requireField(0, 'flags')->bitStringBytes();
        $sessionKeyNode = $encTicket->requireField(1, 'key');
        $sessionEtype = $sessionKeyNode->requireField(0, 'keytype')->asInt();
        $sessionKey = $sessionKeyNode->requireField(1, 'keyvalue')->asString();
        $clientRealm = $encTicket->requireField(2, 'crealm')->asString();
        [, $clientName] = self::principal($encTicket->requireField(3, 'cname'));
        $authTime = $encTicket->requireField(5, 'authtime')->asTime();
        $startTime = $encTicket->field(6)?->asTime() ?? $authTime;
        $endTime = $encTicket->requireField(7, 'endtime')->asTime();

        if ($flags !== '' && (ord($flags[0]) & 0x01)) {
            throw new KerberosException('Das Ticket ist als ungültig markiert.', KerberosException::TICKET_TIME);
        }

        if ($startTime - $this->clockSkew > $now) {
            throw new KerberosException('Das Ticket ist noch nicht gültig (Uhrzeit von Server und Domain Controller prüfen).', KerberosException::TICKET_TIME);
        }

        if ($endTime + $this->clockSkew < $now) {
            throw new KerberosException('Das Ticket ist abgelaufen ('.gmdate('Y-m-d H:i:s', $endTime).' UTC).', KerberosException::TICKET_TIME);
        }

        if ($clientName === []) {
            throw new KerberosException('Das Ticket enthält keinen Benutzernamen.');
        }

        // --- Authenticator --------------------------------------------
        if (! KerberosCrypto::supports($sessionEtype)) {
            throw new KerberosException('Sitzungsschlüssel-Typ '.KerberosCrypto::name($sessionEtype).' wird nicht unterstützt.', KerberosException::UNSUPPORTED);
        }

        [$authEtype, , $authCipher] = self::encryptedData($request->requireField(4, 'authenticator'));

        if ($authEtype !== $sessionEtype) {
            throw new KerberosException('Authenticator und Sitzungsschlüssel haben unterschiedliche Typen.');
        }

        $authenticatorPlain = KerberosCrypto::decrypt($sessionEtype, $sessionKey, KerberosCrypto::USAGE_AP_REQ_AUTHENTICATOR, $authCipher);
        $authenticatorNode = Asn1::parse($authenticatorPlain, allowTrailing: true);

        if ($authenticatorNode->tag !== 0x62) {
            throw new KerberosException('Authenticator hat die falsche Form.');
        }

        $authenticator = $authenticatorNode->unwrapSequence();
        $authRealm = $authenticator->requireField(1, 'crealm')->asString();
        [, $authName] = self::principal($authenticator->requireField(2, 'cname'));
        $cusec = $authenticator->requireField(4, 'cusec')->asInt();
        $ctime = $authenticator->requireField(5, 'ctime')->asTime();

        if ($authRealm !== $clientRealm || $authName !== $clientName) {
            throw new KerberosException('Authenticator und Ticket nennen verschiedene Benutzer.', KerberosException::INTEGRITY);
        }

        if (abs($ctime - $now) > $this->clockSkew) {
            throw new KerberosException(
                'Die Uhrzeit des Clients weicht um '.abs($ctime - $now).' Sekunden ab (erlaubt: '.$this->clockSkew.'). Zeit auf Client, Server und Domain Controller abgleichen.',
                KerberosException::CLOCK_SKEW,
            );
        }

        if ($this->replayGuard !== null) {
            $replayKey = 'krb5-replay:'.hash('sha256', implode("\x00", [$clientRealm, implode('/', $clientName), $ctime, $cusec, hash('sha256', $ticketCipher)]));

            if (! ($this->replayGuard)($replayKey, $this->clockSkew * 2)) {
                throw new KerberosException('Dasselbe Token wurde schon einmal verwendet (Replay).', KerberosException::REPLAY);
            }
        }

        $apRep = $mutualRequired ? $this->buildApRep($sessionEtype, $sessionKey, $ctime, $cusec) : null;

        return new KerberosIdentity(
            components: $clientName,
            realm: $clientRealm,
            service: $service,
            ticketEtype: $ticketEtype,
            keyVersion: $ticketKvno ?? 0,
            sessionEtype: $sessionEtype,
            mutualRequired: $mutualRequired,
            apRep: $apRep,
        );
    }

    private function decryptTicket(int $etype, ?int $kvno, string $cipher, string $service, string $realm): string
    {
        if (! KerberosCrypto::supports($etype)) {
            throw new KerberosException(
                'Das Ticket ist mit '.KerberosCrypto::name($etype).' verschlüsselt, das wird nicht unterstützt. '
                .'Am Dienstkonto AES256 aktivieren und das Keytab neu erzeugen.',
                KerberosException::UNSUPPORTED,
            );
        }

        $candidates = $this->keytab->entriesFor($etype);

        if ($candidates === []) {
            $available = implode(', ', array_unique(array_map(fn (KeytabEntry $e) => KerberosCrypto::name($e->etype), $this->keytab->entries))) ?: 'keine';

            throw new KerberosException(
                'Das Ticket für '.$service.'@'.$realm.' ist mit '.KerberosCrypto::name($etype).' verschlüsselt, '
                ."aber das Keytab enthält keinen Schlüssel dieses Typs (vorhanden: {$available}). Keytab mit passendem Typ neu erzeugen.",
                KerberosException::NO_KEY,
            );
        }

        // Passende Schlüsselversion zuerst, dann die übrigen: So überlebt ein
        // Keytab mit altem und neuem Schlüssel einen Kennwortwechsel ohne Ausfall.
        if ($kvno !== null) {
            usort($candidates, fn (KeytabEntry $a, KeytabEntry $b) => (int) (($b->kvno & 0xFF) === ($kvno & 0xFF)) <=> (int) (($a->kvno & 0xFF) === ($kvno & 0xFF)));
        }

        foreach ($candidates as $entry) {
            try {
                return KerberosCrypto::decrypt($etype, $entry->key, KerberosCrypto::USAGE_TICKET, $cipher);
            } catch (KerberosException $e) {
                if ($e->reason !== KerberosException::INTEGRITY) {
                    throw $e;
                }
            }
        }

        throw new KerberosException(
            'Kein Schlüssel im Keytab passt zum Ticket für '.$service.'@'.$realm.' ('.KerberosCrypto::name($etype)
            .($kvno !== null ? ", Schlüsselversion {$kvno}" : '').'). '
            .'Das Keytab ist veraltet (Kennwort des Dienstkontos geändert?) oder der SPN hängt an einem anderen Konto.',
            KerberosException::NO_KEY,
        );
    }

    private function buildApRep(int $etype, string $sessionKey, int $ctime, int $cusec): string
    {
        $encrypted = Asn1::application(27, Asn1::sequence(
            Asn1::context(0, Asn1::generalizedTime($ctime)),
            Asn1::context(1, Asn1::integer($cusec)),
            Asn1::context(3, Asn1::integer(random_int(1, 0x7FFFFFFF))),
        ));

        $cipher = KerberosCrypto::encrypt($etype, $sessionKey, KerberosCrypto::USAGE_AP_REP, $encrypted);

        $apRep = Asn1::application(15, Asn1::sequence(
            Asn1::context(0, Asn1::integer(5)),
            Asn1::context(1, Asn1::integer(15)),
            Asn1::context(2, Asn1::sequence(
                Asn1::context(0, Asn1::integer($etype)),
                Asn1::context(2, Asn1::octetString($cipher)),
            )),
        ));

        return SpnegoToken::gssWrap("\x02\x00", $apRep);
    }

    /**
     * @return array{0: int, 1: list<string>} [Namenstyp, Namensteile]
     */
    private static function principal(Asn1Node $node): array
    {
        $sequence = $node->unwrapSequence();
        $parts = [];

        foreach ($sequence->requireField(1, 'name-string')->children() as $part) {
            $parts[] = $part->asString();
        }

        return [$sequence->requireField(0, 'name-type')->asInt(), $parts];
    }

    /**
     * @return array{0: int, 1: ?int, 2: string} [Verschlüsselungstyp, Schlüsselversion, Chiffretext]
     */
    private static function encryptedData(Asn1Node $node): array
    {
        $sequence = $node->unwrapSequence();

        return [
            $sequence->requireField(0, 'etype')->asInt(),
            $sequence->field(1)?->asInt(),
            $sequence->requireField(2, 'cipher')->asString(),
        ];
    }
}
