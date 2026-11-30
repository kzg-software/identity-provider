<?php

namespace App\Auth\Kerberos;

/**
 * Ein gelesenes ASN.1-Element (Tag + Inhalt). Kinder werden erst bei Bedarf
 * gelesen, dadurch gibt es keine Rekursion über die Eingabetiefe.
 */
final class Asn1Node
{
    public function __construct(
        public readonly int $tag,
        public readonly string $value,
    ) {}

    /**
     * @return list<Asn1Node>
     */
    public function children(): array
    {
        $children = [];
        $offset = 0;
        $length = strlen($this->value);

        while ($offset < $length) {
            $children[] = Asn1::read($this->value, $offset);
        }

        return $children;
    }

    /**
     * Das Element hinter einem kontextspezifischen Feld [n] (EXPLICIT) einer
     * SEQUENCE, oder null, wenn das Feld fehlt.
     */
    public function field(int $number): ?self
    {
        foreach ($this->children() as $child) {
            if ($child->tag === (0xA0 | $number)) {
                return Asn1::parse($child->value);
            }
        }

        return null;
    }

    public function requireField(int $number, string $what): self
    {
        return $this->field($number) ?? throw new KerberosException("Pflichtfeld fehlt: {$what}.");
    }

    /** Der Inhalt einer Anwendungs- oder SEQUENCE-Hülle als SEQUENCE. */
    public function unwrapSequence(): self
    {
        if ($this->tag === Asn1::SEQUENCE) {
            return $this;
        }

        $inner = Asn1::parse($this->value);

        if ($inner->tag !== Asn1::SEQUENCE) {
            throw new KerberosException('ASN.1: SEQUENCE erwartet.');
        }

        return $inner;
    }

    public function asInt(): int
    {
        if ($this->tag !== Asn1::INTEGER && $this->tag !== Asn1::ENUMERATED) {
            throw new KerberosException('ASN.1: Ganzzahl erwartet.');
        }

        $length = strlen($this->value);

        if ($length === 0 || $length > 8) {
            throw new KerberosException('ASN.1: Ganzzahl hat eine ungültige Länge.');
        }

        $result = ord($this->value[0]) & 0x80 ? -1 : 0;

        for ($i = 0; $i < $length; $i++) {
            $result = ($result << 8) | ord($this->value[$i]);
        }

        return $result;
    }

    public function asString(): string
    {
        return $this->value;
    }

    public function asOid(): string
    {
        if ($this->tag !== Asn1::OID) {
            throw new KerberosException('ASN.1: OID erwartet.');
        }

        return Asn1::decodeOid($this->value);
    }

    public function asTime(): int
    {
        if ($this->tag !== Asn1::GENERALIZED_TIME) {
            throw new KerberosException('ASN.1: GeneralizedTime erwartet.');
        }

        return Asn1::parseGeneralizedTime($this->value);
    }

    /** Bytes eines BIT STRING ohne das Byte mit den unbenutzten Bits. */
    public function bitStringBytes(): string
    {
        if ($this->tag !== Asn1::BIT_STRING || $this->value === '') {
            throw new KerberosException('ASN.1: BIT STRING erwartet.');
        }

        return substr($this->value, 1);
    }
}
