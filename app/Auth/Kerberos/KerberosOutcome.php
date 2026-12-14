<?php

namespace App\Auth\Kerberos;

/**
 * Ergebnis eines Verarbeitungsschritts: entweder ist der Benutzer geprüft
 * (mit optionaler Antwort für gegenseitige Prüfung), oder der Browser soll
 * mit einem neuen Token weitermachen (SPNEGO-Aushandlung).
 */
final class KerberosOutcome
{
    private function __construct(
        public readonly ?KerberosIdentity $identity,
        public readonly ?string $responseToken,
    ) {}

    public static function authenticated(KerberosIdentity $identity, ?string $responseToken): self
    {
        return new self($identity, $responseToken);
    }

    public static function continueWith(string $challengeToken): self
    {
        return new self(null, $challengeToken);
    }

    public function isAuthenticated(): bool
    {
        return $this->identity !== null;
    }
}
