<?php

namespace App\Auth\Kerberos;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Minimaler ASN.1-DER-Kodierer und -Leser, gerade genug für Kerberos
 * (RFC 4120) und SPNEGO (RFC 4178). Keine Abhängigkeit von Erweiterungen.
 *
 * Der Leser ist bewusst streng und kappt Längen: Er arbeitet nie über das
 * Ende der Eingabe hinaus und kennt weder Indefinite-Längen noch hohe
 * Tag-Nummern (beides kommt in Kerberos nicht vor).
 */
final class Asn1
{
    public const INTEGER = 0x02;

    public const BIT_STRING = 0x03;

    public const OCTET_STRING = 0x04;

    public const OID = 0x06;

    public const ENUMERATED = 0x0A;

    public const GENERALIZED_TIME = 0x18;

    public const GENERAL_STRING = 0x1B;

    public const SEQUENCE = 0x30;

    // ---------------------------------------------------------------
    // Kodierer
    // ---------------------------------------------------------------

    public static function length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $bytes = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    public static function tlv(int $tag, string $content): string
    {
        return chr($tag).self::length(strlen($content)).$content;
    }

    public static function sequence(string ...$parts): string
    {
        return self::tlv(self::SEQUENCE, implode('', $parts));
    }

    /** [n] EXPLICIT: kontextspezifisch, konstruiert. */
    public static function context(int $number, string $inner): string
    {
        return self::tlv(0xA0 | $number, $inner);
    }

    /** [APPLICATION n] (konstruiert). */
    public static function application(int $number, string $inner): string
    {
        return self::tlv(0x60 | $number, $inner);
    }

    public static function integer(int $value): string
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('Negative Ganzzahlen werden nicht benötigt.');
        }

        $bytes = '';
        do {
            $bytes = chr($value & 0xFF).$bytes;
            $value >>= 8;
        } while ($value > 0);

        if (ord($bytes[0]) & 0x80) {
            $bytes = "\x00".$bytes;
        }

        return self::tlv(self::INTEGER, $bytes);
    }

    public static function enumerated(int $value): string
    {
        return self::tlv(self::ENUMERATED, chr($value));
    }

    public static function octetString(string $bytes): string
    {
        return self::tlv(self::OCTET_STRING, $bytes);
    }

    public static function generalString(string $text): string
    {
        return self::tlv(self::GENERAL_STRING, $text);
    }

    public static function generalizedTime(int $timestamp): string
    {
        return self::tlv(self::GENERALIZED_TIME, gmdate('YmdHis', $timestamp).'Z');
    }

    public static function bitString(string $bytes, int $unusedBits = 0): string
    {
        return self::tlv(self::BIT_STRING, chr($unusedBits).$bytes);
    }

    /** Objekt-ID aus Punktschreibweise, z. B. "1.2.840.113554.1.2.2". */
    public static function oid(string $dotted): string
    {
        return self::tlv(self::OID, self::oidContent($dotted));
    }

    public static function oidContent(string $dotted): string
    {
        $parts = array_map('intval', explode('.', $dotted));

        if (count($parts) < 2) {
            throw new \InvalidArgumentException('Ungültige OID.');
        }

        $out = chr($parts[0] * 40 + $parts[1]);

        foreach (array_slice($parts, 2) as $part) {
            $chunk = chr($part & 0x7F);
            $part >>= 7;

            while ($part > 0) {
                $chunk = chr(0x80 | ($part & 0x7F)).$chunk;
                $part >>= 7;
            }

            $out .= $chunk;
        }

        return $out;
    }

    // ---------------------------------------------------------------
    // Leser
    // ---------------------------------------------------------------

    /**
     * Liest genau ein Element. Hängt dahinter noch etwas an, ist das
     * ein Fehler, außer $allowTrailing ist gesetzt.
     */
    public static function parse(string $data, bool $allowTrailing = false): Asn1Node
    {
        $offset = 0;
        $node = self::read($data, $offset);

        if (! $allowTrailing && $offset !== strlen($data)) {
            throw new KerberosException('ASN.1: unerwartete Daten hinter dem Element.');
        }

        return $node;
    }

    /** Liest das Element ab $offset und schiebt $offset dahinter. */
    public static function read(string $data, int &$offset): Asn1Node
    {
        $total = strlen($data);

        if ($offset + 2 > $total) {
            throw new KerberosException('ASN.1: Element abgeschnitten.');
        }

        $tag = ord($data[$offset]);

        if (($tag & 0x1F) === 0x1F) {
            throw new KerberosException('ASN.1: hohe Tag-Nummern werden nicht unterstützt.');
        }

        $first = ord($data[$offset + 1]);
        $position = $offset + 2;

        if ($first < 0x80) {
            $length = $first;
        } else {
            $count = $first & 0x7F;

            if ($count === 0 || $count > 4 || $position + $count > $total) {
                throw new KerberosException('ASN.1: ungültige Längenangabe.');
            }

            $length = 0;
            for ($i = 0; $i < $count; $i++) {
                $length = ($length << 8) | ord($data[$position + $i]);
            }

            $position += $count;
        }

        if ($length > $total - $position) {
            throw new KerberosException('ASN.1: Länge überschreitet die Eingabe.');
        }

        $offset = $position + $length;

        return new Asn1Node($tag, substr($data, $position, $length));
    }

    /** Dekodiert den Inhalt eines OID-Elements in Punktschreibweise. */
    public static function decodeOid(string $content): string
    {
        if ($content === '') {
            throw new KerberosException('ASN.1: leere OID.');
        }

        $first = ord($content[0]);
        $parts = [intdiv($first, 40), $first % 40];
        $value = 0;

        for ($i = 1, $n = strlen($content); $i < $n; $i++) {
            $byte = ord($content[$i]);
            $value = ($value << 7) | ($byte & 0x7F);

            if (! ($byte & 0x80)) {
                $parts[] = $value;
                $value = 0;
            }
        }

        return implode('.', $parts);
    }

    public static function parseGeneralizedTime(string $text): int
    {
        $date = DateTimeImmutable::createFromFormat('YmdHis\Z', $text, new DateTimeZone('UTC'));

        if ($date === false) {
            throw new KerberosException('ASN.1: ungültige Zeitangabe.');
        }

        return $date->getTimestamp();
    }
}
