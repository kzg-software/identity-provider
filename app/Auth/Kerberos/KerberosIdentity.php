<?php

namespace App\Auth\Kerberos;

/**
 * Ergebnis einer erfolgreich geprüften Kerberos-Anmeldung. Der Benutzer ist
 * kryptografisch belegt: Das Ticket stammt vom KDC, der Authenticator beweist
 * den Besitz des Sitzungsschlüssels.
 */
final class KerberosIdentity
{
    /**
     * @param  list<string>  $components  Namensteile des Clients, bei Benutzern genau einer
     * @param  string  $service  Dienstname laut Ticket, z. B. HTTP/auth.firma.local
     * @param  ?string  $apRep  fertiges GSS-Token für die Antwort, wenn der Client gegenseitige Prüfung verlangt
     */
    public function __construct(
        public readonly array $components,
        public readonly string $realm,
        public readonly string $service,
        public readonly int $ticketEtype,
        public readonly int $keyVersion,
        public readonly int $sessionEtype,
        public readonly bool $mutualRequired,
        public readonly ?string $apRep = null,
    ) {}

    /** Benutzername ohne Realm, z. B. "jdoe". */
    public function username(): string
    {
        return implode('/', $this->components);
    }

    /** Vollständiger Principal, z. B. "jdoe@FIRMA.LOCAL". */
    public function principal(): string
    {
        return $this->username().'@'.$this->realm;
    }
}
