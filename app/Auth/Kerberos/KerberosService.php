<?php

namespace App\Auth\Kerberos;

use App\Models\SystemSetting;
use App\Support\Secret;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Bindeglied zwischen Konfiguration (Keytab-Datei oder Upload) und der
 * Prüfung von Anmelde-Tokens.
 */
class KerberosService
{
    public const SETTING_KEYTAB = 'kerberos_keytab';

    /** @var array{keytab: ?Keytab, source: ?string, path: ?string, error: ?string}|null */
    private ?array $loaded = null;

    /**
     * Das Keytab laden. Gibt auch den Grund aus, wenn es nicht klappt.
     *
     * @return array{keytab: ?Keytab, source: ?string, path: ?string, error: ?string}
     */
    public function load(): array
    {
        return $this->loaded ??= $this->read();
    }

    public function keytab(): ?Keytab
    {
        return $this->load()['keytab'];
    }

    /** Ist ein Keytab mit mindestens einem verwendbaren Schlüssel vorhanden? */
    public function isConfigured(): bool
    {
        $keytab = $this->keytab();

        return $keytab !== null && $keytab->usableEntries() !== [];
    }

    public function forget(): void
    {
        $this->loaded = null;
    }

    /**
     * Prüft ein hochgeladenes Keytab und legt es verschlüsselt in der
     * Datenbank ab.
     */
    public function storeUploaded(string $binary): Keytab
    {
        $keytab = Keytab::parse($binary);

        if ($keytab->usableEntries() === []) {
            $types = implode(', ', array_unique(array_map(fn (KeytabEntry $e) => KerberosCrypto::name($e->etype), $keytab->entries)));

            throw new KerberosException(
                'Das Keytab enthält keinen verwendbaren Schlüssel ('.($types ?: 'Datei ist leer').'). '
                .'Unterstützt werden AES256, AES128 und RC4. Keytab mit ktpass /crypto AES256-SHA1 neu erzeugen.',
                KerberosException::UNSUPPORTED,
            );
        }

        SystemSetting::set(self::SETTING_KEYTAB, Secret::encrypt(base64_encode($binary)));
        $this->forget();

        return $keytab;
    }

    public function removeUploaded(): void
    {
        SystemSetting::set(self::SETTING_KEYTAB, '');
        $this->forget();
    }

    /**
     * Verarbeitet den Wert des Authorization-Headers (ohne "Negotiate ").
     *
     * @throws KerberosException
     */
    public function authenticate(string $token): KerberosOutcome
    {
        $keytab = $this->keytab();

        if ($keytab === null) {
            throw new KerberosException(
                $this->load()['error'] ?? 'Es ist kein Keytab eingerichtet.',
                KerberosException::NOT_CONFIGURED,
            );
        }

        $spnego = SpnegoToken::parse($token);
        $mechanism = SpnegoToken::OID_KRB5;

        if ($spnego->kind === 'init') {
            $first = $spnego->mechanisms[0] ?? null;

            if ($first === null) {
                throw new KerberosException('SPNEGO-Token ohne Mechanismenliste.');
            }

            if (! SpnegoToken::isKerberosOid($first)) {
                $offered = collect($spnego->mechanisms)->first(fn (string $oid) => SpnegoToken::isKerberosOid($oid));

                if ($offered === null) {
                    throw new KerberosException(
                        'Der Browser bietet kein Kerberos an'.($first === SpnegoToken::OID_NTLM ? ' (nur NTLM): kein Ticket für den SPN erhalten. SPN, DNS-Name und Browser-Einstellungen prüfen.' : " (Mechanismus {$first})."),
                        $first === SpnegoToken::OID_NTLM ? KerberosException::NTLM_ONLY : KerberosException::UNSUPPORTED,
                    );
                }

                // Der Browser hat optimistisch mit einem anderen Verfahren
                // begonnen. Kerberos auswählen und ein neues Token anfordern.
                return KerberosOutcome::continueWith(
                    SpnegoToken::negTokenResp(SpnegoToken::ACCEPT_INCOMPLETE, $offered),
                );
            }

            $mechanism = $first;
        } elseif ($spnego->kind === 'resp') {
            $mechanism = $spnego->mechanisms[0] ?? $mechanism;
        }

        if ($spnego->mechToken === null) {
            if ($spnego->kind === 'init') {
                return KerberosOutcome::continueWith(
                    SpnegoToken::negTokenResp(SpnegoToken::ACCEPT_INCOMPLETE, $mechanism),
                );
            }

            throw new KerberosException('Das Token enthält keine Kerberos-Daten.');
        }

        if (str_starts_with($spnego->mechToken, "NTLMSSP\x00")) {
            throw new KerberosException('Der Browser hat NTLM statt Kerberos geschickt: kein Ticket für den SPN erhalten. SPN, DNS-Name und Browser-Einstellungen prüfen.', KerberosException::NTLM_ONLY);
        }

        $identity = $this->validator($keytab)->validate(SpnegoToken::apRequestFrom($spnego->mechToken));

        $response = null;

        if ($identity->apRep !== null) {
            $response = $spnego->kind === 'krb5'
                ? $identity->apRep
                : SpnegoToken::negTokenResp(SpnegoToken::ACCEPT_COMPLETED, $mechanism, $identity->apRep);
        }

        return KerberosOutcome::authenticated($identity, $response);
    }

    private function validator(Keytab $keytab): KerberosValidator
    {
        return new KerberosValidator(
            $keytab,
            max(1, (int) config('kerberos.clock_skew', 300)),
            (string) config('kerberos.service_class', 'HTTP'),
            config('kerberos.replay_protection', true)
                ? fn (string $key, int $ttl): bool => Cache::add($key, 1, $ttl)
                : null,
        );
    }

    /**
     * @return array{keytab: ?Keytab, source: ?string, path: ?string, error: ?string}
     */
    private function read(): array
    {
        $path = (string) config('kerberos.keytab_path');

        if ($path !== '') {
            if (! is_file($path) || ! is_readable($path)) {
                return ['keytab' => null, 'source' => 'file', 'path' => $path, 'error' => "Die Keytab-Datei {$path} (KERBEROS_KEYTAB) existiert nicht oder ist nicht lesbar."];
            }

            return $this->parse((string) file_get_contents($path), 'file', $path);
        }

        try {
            $stored = Secret::decrypt((string) SystemSetting::get(self::SETTING_KEYTAB));
        } catch (Throwable) {
            return ['keytab' => null, 'source' => 'upload', 'path' => null, 'error' => 'Das hochgeladene Keytab lässt sich nicht entschlüsseln (APP_KEY geändert?). Bitte neu hochladen.'];
        }

        if ($stored === '') {
            return ['keytab' => null, 'source' => null, 'path' => null, 'error' => 'Es ist noch kein Keytab eingerichtet.'];
        }

        return $this->parse((string) base64_decode($stored, true), 'upload', null);
    }

    /**
     * @return array{keytab: ?Keytab, source: ?string, path: ?string, error: ?string}
     */
    private function parse(string $binary, string $source, ?string $path): array
    {
        try {
            return ['keytab' => Keytab::parse($binary), 'source' => $source, 'path' => $path, 'error' => null];
        } catch (KerberosException $e) {
            return ['keytab' => null, 'source' => $source, 'path' => $path, 'error' => $e->getMessage()];
        }
    }
}
