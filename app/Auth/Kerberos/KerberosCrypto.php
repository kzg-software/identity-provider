<?php

namespace App\Auth\Kerberos;

/**
 * Kerberos-Verschlüsselungstypen, wie Active Directory sie ausstellt:
 *
 *  - 18  aes256-cts-hmac-sha1-96 (RFC 3962), Standard und empfohlen
 *  - 17  aes128-cts-hmac-sha1-96 (RFC 3962)
 *  - 23  rc4-hmac (RFC 4757), veraltet, nur zur Kompatibilität
 *
 * DES und die AES-SHA2-Typen aus RFC 8009 werden bewusst nicht unterstützt.
 * Nur auf openssl, hash und reinem PHP aufgebaut.
 */
final class KerberosCrypto
{
    public const AES128 = 17;

    public const AES256 = 18;

    public const RC4 = 23;

    /** Schlüsselverwendungen (RFC 4120, Abschnitt 7.5.1). */
    public const USAGE_TICKET = 2;

    public const USAGE_AP_REQ_AUTHENTICATOR = 11;

    public const USAGE_AP_REP = 12;

    public static function supports(int $etype): bool
    {
        return in_array($etype, [self::AES128, self::AES256, self::RC4], true);
    }

    public static function name(int $etype): string
    {
        return match ($etype) {
            self::AES128 => 'AES128-CTS-HMAC-SHA1-96',
            self::AES256 => 'AES256-CTS-HMAC-SHA1-96',
            self::RC4 => 'RC4-HMAC (veraltet)',
            1, 2, 3 => 'DES (nicht unterstützt)',
            19 => 'AES128-CTS-HMAC-SHA256-128 (nicht unterstützt)',
            20 => 'AES256-CTS-HMAC-SHA384-192 (nicht unterstützt)',
            default => "Typ {$etype}",
        };
    }

    public static function keyLength(int $etype): int
    {
        return match ($etype) {
            self::AES128, self::RC4 => 16,
            self::AES256 => 32,
            default => throw new KerberosException("Verschlüsselungstyp {$etype} wird nicht unterstützt.", KerberosException::UNSUPPORTED),
        };
    }

    /**
     * Entschlüsselt und prüft die Integrität. Gibt den Klartext ohne
     * Confounder zurück.
     */
    public static function decrypt(int $etype, string $key, int $usage, string $cipher): string
    {
        if (strlen($key) !== self::keyLength($etype)) {
            throw new KerberosException('Schlüssel hat die falsche Länge für den Verschlüsselungstyp.', KerberosException::INTEGRITY);
        }

        return match ($etype) {
            self::AES128, self::AES256 => self::decryptAes($key, $usage, $cipher),
            self::RC4 => self::decryptRc4($key, $usage, $cipher),
        };
    }

    public static function encrypt(int $etype, string $key, int $usage, string $plain, ?string $confounder = null): string
    {
        if (strlen($key) !== self::keyLength($etype)) {
            throw new \InvalidArgumentException('Schlüssel hat die falsche Länge.');
        }

        return match ($etype) {
            self::AES128, self::AES256 => self::encryptAes($key, $usage, $plain, $confounder ?? random_bytes(16)),
            self::RC4 => self::encryptRc4($key, $usage, $plain, $confounder ?? random_bytes(8)),
        };
    }

    // ---------------------------------------------------------------
    // AES-CTS-HMAC-SHA1-96 (RFC 3961 / RFC 3962)
    // ---------------------------------------------------------------

    private static function decryptAes(string $key, int $usage, string $cipher): string
    {
        // Confounder (16) + mindestens 0 Byte Daten + HMAC (12)
        if (strlen($cipher) < 16 + 12) {
            throw new KerberosException('Verschlüsselte Daten sind zu kurz.', KerberosException::MALFORMED);
        }

        $ke = self::deriveKey($key, pack('N', $usage)."\xAA");
        $ki = self::deriveKey($key, pack('N', $usage)."\x55");

        $mac = substr($cipher, -12);
        $plain = self::ctsDecrypt($ke, substr($cipher, 0, -12));

        $expected = substr(hash_hmac('sha1', $plain, $ki, true), 0, 12);

        if (! hash_equals($expected, $mac)) {
            throw new KerberosException('Prüfsumme stimmt nicht (falscher Schlüssel?).', KerberosException::INTEGRITY);
        }

        return substr($plain, 16);
    }

    private static function encryptAes(string $key, int $usage, string $plain, string $confounder): string
    {
        $ke = self::deriveKey($key, pack('N', $usage)."\xAA");
        $ki = self::deriveKey($key, pack('N', $usage)."\x55");

        $block = $confounder.$plain;

        return self::ctsEncrypt($ke, $block)
            .substr(hash_hmac('sha1', $block, $ki, true), 0, 12);
    }

    /** DK(Basisschlüssel, Konstante) nach RFC 3961, Abschnitt 5.1. */
    public static function deriveKey(string $baseKey, string $constant): string
    {
        $length = strlen($baseKey);
        $block = self::nFold($constant, 16);
        $key = '';

        while (strlen($key) < $length) {
            $block = self::aesEcbEncrypt($baseKey, $block);
            $key .= $block;
        }

        return substr($key, 0, $length);
    }

    /** n-fold nach RFC 3961, Abschnitt 5.1. $bytes ist die Zielgröße in Byte. */
    public static function nFold(string $input, int $bytes): string
    {
        $inLength = strlen($input);
        $lcm = intdiv($inLength * $bytes, self::gcd($inLength, $bytes));

        $buffer = '';
        for ($i = 0; $i < intdiv($lcm, $inLength); $i++) {
            $buffer .= self::rotateRight($input, 13 * $i);
        }

        // Alle Teile zu je $bytes Byte als große Zahlen mit Übertrag zurück
        // an die niederwertigste Stelle (Einerkomplement-Addition) aufsummieren.
        $sums = array_fill(0, $bytes, 0);
        for ($offset = 0; $offset < $lcm; $offset += $bytes) {
            for ($j = 0; $j < $bytes; $j++) {
                $sums[$j] += ord($buffer[$offset + $j]);
            }
        }

        do {
            $carry = 0;
            for ($j = $bytes - 1; $j >= 0; $j--) {
                $value = $sums[$j] + $carry;
                $sums[$j] = $value & 0xFF;
                $carry = $value >> 8;
            }
            $sums[$bytes - 1] += $carry;
        } while ($carry > 0);

        return implode('', array_map('chr', $sums));
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }

    private static function rotateRight(string $input, int $bits): string
    {
        $length = strlen($input);
        $bits %= $length * 8;

        $byteShift = intdiv($bits, 8);
        $bitShift = $bits % 8;

        if ($byteShift > 0) {
            $input = substr($input, -$byteShift).substr($input, 0, $length - $byteShift);
        }

        if ($bitShift === 0) {
            return $input;
        }

        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $previous = ord($input[($i + $length - 1) % $length]);
            $current = ord($input[$i]);
            $out .= chr((($previous << (8 - $bitShift)) | ($current >> $bitShift)) & 0xFF);
        }

        return $out;
    }

    private static function aesEcbEncrypt(string $key, string $block): string
    {
        return self::openssl(openssl_encrypt($block, 'aes-'.(strlen($key) * 8).'-ecb', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING));
    }

    private static function aesEcbDecrypt(string $key, string $block): string
    {
        return self::openssl(openssl_decrypt($block, 'aes-'.(strlen($key) * 8).'-ecb', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING));
    }

    private static function aesCbc(string $key, string $data, bool $encrypt): string
    {
        $cipher = 'aes-'.(strlen($key) * 8).'-cbc';
        $iv = str_repeat("\x00", 16);
        $flags = OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING;

        return self::openssl($encrypt
            ? openssl_encrypt($data, $cipher, $key, $flags, $iv)
            : openssl_decrypt($data, $cipher, $key, $flags, $iv));
    }

    private static function openssl(string|false $result): string
    {
        if ($result === false) {
            throw new KerberosException('OpenSSL konnte die Daten nicht verarbeiten.', KerberosException::UNSUPPORTED);
        }

        return $result;
    }

    /** AES-CBC mit Ciphertext Stealing, Variante CS3 wie in Kerberos (IV = 0). */
    public static function ctsEncrypt(string $key, string $plain): string
    {
        $length = strlen($plain);

        if ($length < 16) {
            throw new KerberosException('Zu wenig Daten für AES-CTS.', KerberosException::MALFORMED);
        }

        if ($length === 16) {
            return self::aesCbc($key, $plain, true);
        }

        $blocks = intdiv($length + 15, 16);
        $encrypted = self::aesCbc($key, str_pad($plain, $blocks * 16, "\x00"), true);
        $tail = $length - 16 * ($blocks - 1);

        return substr($encrypted, 0, 16 * ($blocks - 2))
            .substr($encrypted, 16 * ($blocks - 1), 16)
            .substr($encrypted, 16 * ($blocks - 2), $tail);
    }

    public static function ctsDecrypt(string $key, string $data): string
    {
        $length = strlen($data);

        if ($length < 16) {
            throw new KerberosException('Zu wenig Daten für AES-CTS.', KerberosException::MALFORMED);
        }

        if ($length === 16) {
            return self::aesCbc($key, $data, false);
        }

        $blocks = intdiv($length + 15, 16);
        $tail = $length - 16 * ($blocks - 1);

        $head = substr($data, 0, 16 * ($blocks - 2));
        $last = substr($data, 16 * ($blocks - 2), 16);
        $partial = substr($data, 16 * ($blocks - 1));

        $decrypted = self::aesEcbDecrypt($key, $last);
        $previous = $partial.substr($decrypted, $tail);

        $lastPlain = substr($decrypted ^ str_pad($partial, 16, "\x00"), 0, $tail);

        $beforePrevious = $blocks > 2 ? substr($head, -16) : str_repeat("\x00", 16);
        $previousPlain = self::aesEcbDecrypt($key, $previous) ^ $beforePrevious;

        $headPlain = $blocks > 2 ? self::aesCbc($key, $head, false) : '';

        return $headPlain.$previousPlain.$lastPlain;
    }

    // ---------------------------------------------------------------
    // RC4-HMAC (RFC 4757)
    // ---------------------------------------------------------------

    private static function decryptRc4(string $key, int $usage, string $cipher): string
    {
        // Prüfsumme (16) + Confounder (8)
        if (strlen($cipher) < 16 + 8) {
            throw new KerberosException('Verschlüsselte Daten sind zu kurz.', KerberosException::MALFORMED);
        }

        $k1 = hash_hmac('md5', pack('V', self::rc4Usage($usage)), $key, true);
        $checksum = substr($cipher, 0, 16);
        $k3 = hash_hmac('md5', $checksum, $k1, true);
        $plain = self::rc4($k3, substr($cipher, 16));

        if (! hash_equals(hash_hmac('md5', $plain, $k1, true), $checksum)) {
            throw new KerberosException('Prüfsumme stimmt nicht (falscher Schlüssel?).', KerberosException::INTEGRITY);
        }

        return substr($plain, 8);
    }

    private static function encryptRc4(string $key, int $usage, string $plain, string $confounder): string
    {
        $k1 = hash_hmac('md5', pack('V', self::rc4Usage($usage)), $key, true);
        $block = $confounder.$plain;
        $checksum = hash_hmac('md5', $block, $k1, true);
        $k3 = hash_hmac('md5', $checksum, $k1, true);

        return $checksum.self::rc4($k3, $block);
    }

    private static function rc4Usage(int $usage): int
    {
        return match ($usage) {
            3, 9 => 8,
            23 => 13,
            default => $usage,
        };
    }

    public static function rc4(string $key, string $data): string
    {
        $state = range(0, 255);
        $j = 0;
        $keyLength = strlen($key);

        for ($i = 0; $i < 256; $i++) {
            $j = ($j + $state[$i] + ord($key[$i % $keyLength])) & 0xFF;
            [$state[$i], $state[$j]] = [$state[$j], $state[$i]];
        }

        $out = '';
        $i = $j = 0;

        for ($n = 0, $length = strlen($data); $n < $length; $n++) {
            $i = ($i + 1) & 0xFF;
            $j = ($j + $state[$i]) & 0xFF;
            [$state[$i], $state[$j]] = [$state[$j], $state[$i]];
            $out .= chr(ord($data[$n]) ^ $state[($state[$i] + $state[$j]) & 0xFF]);
        }

        return $out;
    }
}
