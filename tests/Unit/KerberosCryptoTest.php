<?php

namespace Tests\Unit;

use App\Auth\Kerberos\KerberosCrypto;
use App\Auth\Kerberos\KerberosException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die Kryptografie gegen die Referenzwerte aus den RFCs. Die
 * Hilfsfunktionen n-fold, Schlüsselableitung und CTS sind die fehleranfälligen
 * Teile; stimmen sie mit den veröffentlichten Werten überein, ist die
 * Verschlüsselung kompatibel zu MIT Kerberos, Heimdal und Active Directory.
 */
class KerberosCryptoTest extends TestCase
{
    /** RFC 3961, Anhang A.1 */
    public static function nFoldVectors(): array
    {
        return [
            '64-fold("012345")' => ['012345', 8, 'be072631276b1955'],
            '56-fold("password")' => ['password', 7, '78a07b6caf85fa'],
            '64-fold("Rough Consensus, and Running Code")' => ['Rough Consensus, and Running Code', 8, 'bb6ed30870b7f0e0'],
            '168-fold("password")' => ['password', 21, '59e4a8ca7c0385c3c37b3f6d2000247cb6e6bd5b3e'],
            '64-fold("kerberos")' => ['kerberos', 8, '6b65726265726f73'],
            '128-fold("kerberos")' => ['kerberos', 16, '6b65726265726f737b9b5b2b93132b93'],
            '192-fold("kerberos")' => ['kerberos', 24, '6b65726265726f737b9b5b2b93132b935c9bdcdad95c9899'],
            '256-fold("kerberos")' => ['kerberos', 32, '6b65726265726f737b9b5b2b93132b935c9bdcdad95c9899c4cae4dee6d6cae4'],
        ];
    }

    #[DataProvider('nFoldVectors')]
    public function test_n_fold_matches_rfc_3961(string $input, int $bytes, string $expectedHex): void
    {
        $this->assertSame($expectedHex, bin2hex(KerberosCrypto::nFold($input, $bytes)));
    }

    /** RFC 3962, Anhang B: String-to-Key (1 Iteration) prüft n-fold, DK und AES zusammen. */
    public function test_aes_string_to_key_matches_rfc_3962(): void
    {
        $salt = 'ATHENA.MIT.EDUraeburn';

        $aes128 = KerberosCrypto::deriveKey(hash_pbkdf2('sha1', 'password', $salt, 1, 16, true), 'kerberos');
        $this->assertSame('42263c6e89f4fc28b8df68ee09799f15', bin2hex($aes128));

        $aes256 = KerberosCrypto::deriveKey(hash_pbkdf2('sha1', 'password', $salt, 1, 32, true), 'kerberos');
        $this->assertSame('fe697b52bc0d3ce14432ba036a92e65bbb52280990a2fa27883998d72af30161', bin2hex($aes256));
    }

    public function test_aes_string_to_key_with_more_iterations(): void
    {
        $salt = 'ATHENA.MIT.EDUraeburn';

        $aes128 = KerberosCrypto::deriveKey(hash_pbkdf2('sha1', 'password', $salt, 2, 16, true), 'kerberos');
        $this->assertSame('c651bf29e2300ac27fa469d693bdda13', bin2hex($aes128));

        $aes256 = KerberosCrypto::deriveKey(hash_pbkdf2('sha1', 'password', $salt, 2, 32, true), 'kerberos');
        $this->assertSame('a2e16d16b36069c135d5e9d2e25f896102685618b95914b467c67622225824ff', bin2hex($aes256));
    }

    /** RFC 3962, Anhang B: CBC-CTS mit IV 0, Schlüssel "chicken teriyaki". */
    public static function ctsVectors(): array
    {
        $text = "I would like the General Gau's Chicken, please, and wonton soup.";

        return [
            '17 Byte' => [substr($text, 0, 17), 'c6353568f2bf8cb4d8a580362da7ff7f97'],
            '31 Byte' => [substr($text, 0, 31), 'fc00783e0efdb2c1d445d4c8eff7ed2297687268d6ecccc0c07b25e25ecfe5'],
            '32 Byte' => [substr($text, 0, 32), '39312523a78662d5be7fcbcc98ebf5a897687268d6ecccc0c07b25e25ecfe584'],
        ];
    }

    #[DataProvider('ctsVectors')]
    public function test_cts_matches_rfc_3962(string $plain, string $expectedHex): void
    {
        $key = 'chicken teriyaki';

        $this->assertSame($expectedHex, bin2hex(KerberosCrypto::ctsEncrypt($key, $plain)));
        $this->assertSame($plain, KerberosCrypto::ctsDecrypt($key, hex2bin($expectedHex)));
    }

    public function test_rc4_primitive_matches_known_vector(): void
    {
        $this->assertSame('bbf316e8d940af0ad3', bin2hex(KerberosCrypto::rc4('Key', 'Plaintext')));
    }

    public static function allTypes(): array
    {
        return [
            'AES256' => [KerberosCrypto::AES256],
            'AES128' => [KerberosCrypto::AES128],
            'RC4' => [KerberosCrypto::RC4],
        ];
    }

    #[DataProvider('allTypes')]
    public function test_round_trip_for_many_lengths(int $etype): void
    {
        $key = random_bytes(KerberosCrypto::keyLength($etype));

        foreach ([0, 1, 15, 16, 17, 31, 32, 33, 100, 1000, 5000] as $length) {
            $plain = $length === 0 ? '' : random_bytes($length);
            $cipher = KerberosCrypto::encrypt($etype, $key, KerberosCrypto::USAGE_TICKET, $plain);

            $this->assertSame($plain, KerberosCrypto::decrypt($etype, $key, KerberosCrypto::USAGE_TICKET, $cipher), "Länge {$length}");
        }
    }

    #[DataProvider('allTypes')]
    public function test_wrong_key_usage_or_tampering_is_detected(int $etype): void
    {
        $key = random_bytes(KerberosCrypto::keyLength($etype));
        $cipher = KerberosCrypto::encrypt($etype, $key, KerberosCrypto::USAGE_TICKET, 'geheime Daten');

        $this->assertIntegrityFailure(fn () => KerberosCrypto::decrypt($etype, random_bytes(strlen($key)), KerberosCrypto::USAGE_TICKET, $cipher));
        $this->assertIntegrityFailure(fn () => KerberosCrypto::decrypt($etype, $key, KerberosCrypto::USAGE_AP_REQ_AUTHENTICATOR, $cipher));

        $tampered = $cipher;
        $tampered[20] = chr(ord($tampered[20]) ^ 0x01);
        $this->assertIntegrityFailure(fn () => KerberosCrypto::decrypt($etype, $key, KerberosCrypto::USAGE_TICKET, $tampered));
    }

    public function test_unsupported_types_are_rejected(): void
    {
        $this->assertFalse(KerberosCrypto::supports(3));
        $this->assertFalse(KerberosCrypto::supports(19));

        $this->expectException(KerberosException::class);
        KerberosCrypto::keyLength(3);
    }

    private function assertIntegrityFailure(callable $call): void
    {
        try {
            $call();
            $this->fail('Eine Manipulation wurde nicht erkannt.');
        } catch (KerberosException $e) {
            $this->assertSame(KerberosException::INTEGRITY, $e->reason);
        }
    }
}
