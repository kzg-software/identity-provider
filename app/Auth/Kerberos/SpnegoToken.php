<?php

namespace App\Auth\Kerberos;

/**
 * SPNEGO (RFC 4178) und der GSS-API-Rahmen für Kerberos (RFC 4121), so wie
 * ein Browser sie im Header "Authorization: Negotiate <base64>" schickt.
 */
final class SpnegoToken
{
    public const OID_SPNEGO = '1.3.6.1.5.5.2';

    public const OID_KRB5 = '1.2.840.113554.1.2.2';

    /** Microsofts alternative Kennung für denselben Kerberos-Mechanismus. */
    public const OID_KRB5_MS = '1.2.840.48018.1.2.2';

    public const OID_NTLM = '1.3.6.1.4.1.311.2.2.10';

    public const ACCEPT_COMPLETED = 0;

    public const ACCEPT_INCOMPLETE = 1;

    /**
     * @param  'init'|'resp'|'krb5'  $kind  erstes SPNEGO-Token, Folge-Token oder rohes Kerberos-Token
     * @param  list<string>  $mechanisms  angebotene Mechanismen (OIDs), bevorzugter zuerst
     * @param  ?string  $mechToken  das Token des Mechanismus (bei krb5: das ganze GSS-Token)
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $mechanisms,
        public readonly ?string $mechToken,
    ) {}

    public static function isKerberosOid(string $oid): bool
    {
        return $oid === self::OID_KRB5 || $oid === self::OID_KRB5_MS;
    }

    public static function parse(string $token): self
    {
        // Ein rohes NTLM-Token (ohne SPNEGO-Hülle) ist kein ASN.1.
        if (str_starts_with($token, "NTLMSSP\x00")) {
            throw new KerberosException('Der Browser hat nur NTLM geschickt.', KerberosException::NTLM_ONLY);
        }

        $outer = Asn1::parse($token);

        if ($outer->tag === 0x60) {
            $offset = 0;
            $oid = Asn1::read($outer->value, $offset)->asOid();
            $rest = substr($outer->value, $offset);

            if ($oid === self::OID_SPNEGO) {
                $init = Asn1::parse($rest);

                if ($init->tag !== 0xA0) {
                    throw new KerberosException('SPNEGO: NegTokenInit erwartet.');
                }

                $sequence = $init->unwrapSequence();

                $mechanisms = [];
                foreach (($sequence->field(0)?->children() ?? []) as $mechanism) {
                    $mechanisms[] = $mechanism->asOid();
                }

                return new self('init', $mechanisms, $sequence->field(2)?->asString());
            }

            if (self::isKerberosOid($oid)) {
                return new self('krb5', [$oid], $token);
            }

            throw new KerberosException("Mechanismus {$oid} wird nicht unterstützt.", KerberosException::UNSUPPORTED);
        }

        if ($outer->tag === 0xA1) {
            $sequence = $outer->unwrapSequence();
            $mechanism = $sequence->field(1)?->asOid();

            return new self('resp', $mechanism === null ? [] : [$mechanism], $sequence->field(2)?->asString());
        }

        throw new KerberosException('Kein SPNEGO- oder Kerberos-Token.');
    }

    /**
     * Holt den AP-REQ aus einem GSS-Kerberos-Token (0x60, OID, 0x0100, AP-REQ).
     */
    public static function apRequestFrom(string $gssToken): string
    {
        $outer = Asn1::parse($gssToken);

        if ($outer->tag !== 0x60) {
            throw new KerberosException('Kerberos-Token ohne GSS-Rahmen.');
        }

        $offset = 0;
        $oid = Asn1::read($outer->value, $offset)->asOid();

        if (! self::isKerberosOid($oid)) {
            throw new KerberosException("Kein Kerberos-Token (Mechanismus {$oid}).", KerberosException::UNSUPPORTED);
        }

        $rest = substr($outer->value, $offset);

        if (! str_starts_with($rest, "\x01\x00")) {
            throw new KerberosException('Das Kerberos-Token ist kein AP-REQ (Fehlermeldung oder Antwort).', KerberosException::UNSUPPORTED);
        }

        return substr($rest, 2);
    }

    /** GSS-Rahmen um ein Kerberos-Token. */
    public static function gssWrap(string $tokenId, string $inner, string $oid = self::OID_KRB5): string
    {
        return Asn1::tlv(0x60, Asn1::oid($oid).$tokenId.$inner);
    }

    /** SPNEGO NegTokenResp. */
    public static function negTokenResp(int $state, ?string $mechanism = null, ?string $responseToken = null): string
    {
        $fields = Asn1::context(0, Asn1::enumerated($state));

        if ($mechanism !== null) {
            $fields .= Asn1::context(1, Asn1::oid($mechanism));
        }

        if ($responseToken !== null) {
            $fields .= Asn1::context(2, Asn1::octetString($responseToken));
        }

        return Asn1::tlv(0xA1, Asn1::sequence($fields));
    }

    /**
     * Erstes SPNEGO-Token (NegTokenInit), vor allem für Tests.
     *
     * @param  list<string>  $mechanisms
     */
    public static function negTokenInit(array $mechanisms, ?string $mechToken): string
    {
        $list = Asn1::sequence(...array_map(fn (string $oid) => Asn1::oid($oid), $mechanisms));
        $fields = Asn1::context(0, $list);

        if ($mechToken !== null) {
            $fields .= Asn1::context(2, Asn1::octetString($mechToken));
        }

        return Asn1::tlv(0x60, Asn1::oid(self::OID_SPNEGO).Asn1::tlv(0xA0, Asn1::sequence($fields)));
    }
}
