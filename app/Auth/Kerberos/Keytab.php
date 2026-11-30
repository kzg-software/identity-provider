<?php

namespace App\Auth\Kerberos;

/**
 * Ein MIT-Keytab (Dateiformat 0x0502), wie ihn ktpass, msktutil, ktutil und
 * `net ads keytab` erzeugen. Enthält die Langzeitschlüssel des Dienstkontos,
 * mit denen Kerberos-Tickets für diesen Dienst entschlüsselt werden.
 */
final class Keytab
{
    private const MAX_SIZE = 262144;

    /**
     * @param  list<KeytabEntry>  $entries
     */
    public function __construct(public readonly array $entries) {}

    public static function parse(string $binary): self
    {
        $length = strlen($binary);

        if ($length > self::MAX_SIZE) {
            throw new KerberosException('Die Keytab-Datei ist ungewöhnlich groß.', KerberosException::MALFORMED);
        }

        if ($length < 2 || $binary[0] !== "\x05") {
            throw new KerberosException('Das ist keine Keytab-Datei.', KerberosException::MALFORMED);
        }

        if ($binary[1] !== "\x02") {
            throw new KerberosException('Nur das Keytab-Format 0x0502 wird unterstützt (Version '.bin2hex($binary[1]).' gefunden).', KerberosException::UNSUPPORTED);
        }

        $entries = [];
        $offset = 2;

        while ($offset + 4 <= $length) {
            $size = unpack('N', substr($binary, $offset, 4))[1];
            $size = $size >= 0x80000000 ? $size - 0x100000000 : $size;
            $offset += 4;

            if ($size < 0) {
                // Gelöschter Eintrag (Lücke)
                $offset += -$size;

                continue;
            }

            if ($size === 0) {
                continue;
            }

            if ($offset + $size > $length) {
                throw new KerberosException('Die Keytab-Datei ist abgeschnitten.', KerberosException::MALFORMED);
            }

            $entries[] = self::parseEntry(substr($binary, $offset, $size));
            $offset += $size;
        }

        return new self($entries);
    }

    private static function parseEntry(string $data): KeytabEntry
    {
        $offset = 0;

        $read = function (int $bytes) use ($data, &$offset): string {
            if ($offset + $bytes > strlen($data)) {
                throw new KerberosException('Ein Keytab-Eintrag ist beschädigt.', KerberosException::MALFORMED);
            }

            $chunk = substr($data, $offset, $bytes);
            $offset += $bytes;

            return $chunk;
        };

        $componentCount = unpack('n', $read(2))[1];
        $realm = $read(unpack('n', $read(2))[1]);

        $components = [];
        for ($i = 0; $i < $componentCount; $i++) {
            $components[] = $read(unpack('n', $read(2))[1]);
        }

        $nameType = unpack('N', $read(4))[1];
        $timestamp = unpack('N', $read(4))[1];
        $kvno = ord($read(1));
        $etype = unpack('n', $read(2))[1];
        $key = $read(unpack('n', $read(2))[1]);

        // Neuere Keytabs hängen die 32-Bit-Schlüsselversion an.
        if (strlen($data) - $offset >= 4) {
            $kvno = unpack('N', $read(4))[1];
        }

        return new KeytabEntry($realm, $components, $nameType, $kvno, $etype, $key, $timestamp);
    }

    /**
     * Schlüssel eines Verschlüsselungstyps, neueste Schlüsselversion zuerst.
     *
     * @return list<KeytabEntry>
     */
    public function entriesFor(int $etype): array
    {
        $matches = array_values(array_filter($this->entries, fn (KeytabEntry $e) => $e->etype === $etype));

        usort($matches, fn (KeytabEntry $a, KeytabEntry $b) => $b->kvno <=> $a->kvno);

        return $matches;
    }

    /**
     * Einträge, die dieses System verwenden kann (unterstützte Typen,
     * passende Schlüssellänge).
     *
     * @return list<KeytabEntry>
     */
    public function usableEntries(): array
    {
        return array_values(array_filter($this->entries, function (KeytabEntry $e) {
            return KerberosCrypto::supports($e->etype) && strlen($e->key) === KerberosCrypto::keyLength($e->etype);
        }));
    }

    /**
     * Eindeutige Principals, z. B. ["HTTP/auth.firma.local@FIRMA.LOCAL"].
     *
     * @return list<string>
     */
    public function principals(): array
    {
        return array_values(array_unique(array_map(fn (KeytabEntry $e) => $e->principal(), $this->entries)));
    }

    /**
     * Kurzfassung für die Anzeige: pro Principal die Verschlüsselungstypen
     * und Schlüsselversionen.
     *
     * @return list<array{principal: string, realm: string, etypes: list<string>, kvnos: list<int>, usable: bool}>
     */
    public function summary(): array
    {
        $rows = [];

        foreach ($this->entries as $entry) {
            $key = $entry->principal();
            $rows[$key] ??= ['principal' => $key, 'realm' => $entry->realm, 'etypes' => [], 'kvnos' => [], 'usable' => false];
            $rows[$key]['etypes'][] = KerberosCrypto::name($entry->etype);
            $rows[$key]['kvnos'][] = $entry->kvno;
            $rows[$key]['usable'] = $rows[$key]['usable']
                || (KerberosCrypto::supports($entry->etype) && strlen($entry->key) === KerberosCrypto::keyLength($entry->etype));
        }

        return array_values(array_map(function (array $row) {
            $row['etypes'] = array_values(array_unique($row['etypes']));
            $row['kvnos'] = array_values(array_unique($row['kvnos']));
            sort($row['kvnos']);

            return $row;
        }, $rows));
    }

    /** Liegt kein AES-Schlüssel vor (nur das veraltete RC4)? */
    public function onlyLegacyKeys(): bool
    {
        $usable = $this->usableEntries();

        if ($usable === []) {
            return false;
        }

        foreach ($usable as $entry) {
            if ($entry->etype !== KerberosCrypto::RC4) {
                return false;
            }
        }

        return true;
    }

    /**
     * Baut eine Keytab-Datei (für Tests und Beispiele).
     *
     * @param  list<KeytabEntry>  $entries
     */
    public static function build(array $entries): string
    {
        $out = "\x05\x02";

        foreach ($entries as $entry) {
            $body = pack('n', count($entry->components))
                .pack('n', strlen($entry->realm)).$entry->realm;

            foreach ($entry->components as $component) {
                $body .= pack('n', strlen($component)).$component;
            }

            $body .= pack('N', $entry->nameType)
                .pack('N', $entry->timestamp)
                .chr($entry->kvno & 0xFF)
                .pack('n', $entry->etype)
                .pack('n', strlen($entry->key)).$entry->key
                .pack('N', $entry->kvno);

            $out .= pack('N', strlen($body)).$body;
        }

        return $out;
    }
}
