<?php

namespace App\Auth\Kerberos;

use RuntimeException;

/**
 * Fehler bei der Kerberos-/SPNEGO-Prüfung. Der Grund ($reason) ist ein
 * maschinenlesbarer Schlüssel; die Meldung ist für Administratoren gedacht
 * (Log, Diagnose-Seite) und nie für Endbenutzer.
 */
class KerberosException extends RuntimeException
{
    /** Das Token ist kaputt oder kein Kerberos. */
    public const MALFORMED = 'malformed';

    /** Verfahren oder Verschlüsselungstyp wird nicht unterstützt. */
    public const UNSUPPORTED = 'unsupported';

    /** Kein Keytab hinterlegt oder nicht lesbar. */
    public const NOT_CONFIGURED = 'not_configured';

    /** Kein Schlüssel im Keytab passt zum Ticket. */
    public const NO_KEY = 'no_key';

    /** Prüfsumme stimmt nicht (falscher Schlüssel oder manipuliert). */
    public const INTEGRITY = 'integrity';

    /** Ticket abgelaufen oder noch nicht gültig. */
    public const TICKET_TIME = 'ticket_time';

    /** Uhrzeit des Clients weicht zu stark ab. */
    public const CLOCK_SKEW = 'clock_skew';

    /** Dasselbe Token wurde schon einmal verwendet. */
    public const REPLAY = 'replay';

    /** Ticket gilt für einen anderen Dienst als HTTP. */
    public const WRONG_SERVICE = 'wrong_service';

    /** Der Browser bietet nur NTLM an (kein Kerberos möglich). */
    public const NTLM_ONLY = 'ntlm_only';

    public function __construct(string $message, public readonly string $reason = self::MALFORMED)
    {
        parent::__construct($message);
    }
}
