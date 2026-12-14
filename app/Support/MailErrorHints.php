<?php

namespace App\Support;

/**
 * Übersetzt technische SMTP-Fehlermeldungen in einen Satz, der sagt, was zu
 * tun ist. Die Originalmeldung bleibt dahinter stehen.
 */
class MailErrorHints
{
    /** @var array<string, string> Suchwort (klein geschrieben) => Hinweis */
    private const HINTS = [
        'certificate verify failed' => 'Das Zertifikat des Mailservers wird nicht akzeptiert (zum Beispiel selbst ausgestellt oder für einen anderen Namen). Ein gültiges Zertifikat einrichten, oder bei einem internen Server „Zertifikat des Servers prüfen“ ausschalten.',
        'ssl operation failed' => 'Die verschlüsselte Verbindung kam nicht zustande. Verschlüsselung und Port passen vermutlich nicht zusammen (STARTTLS meist Port 587, SSL/TLS Port 465).',
        'connection refused' => 'Der Server nimmt auf diesem Port keine Verbindung an. Servername, Port und Verschlüsselung prüfen.',
        'connection could not be established' => 'Der Server ist nicht erreichbar. Servername und Port prüfen, und ob eine Firewall den Weg sperrt.',
        'timed out' => 'Der Server antwortet nicht rechtzeitig. Servername und Port prüfen, und ob eine Firewall den Weg sperrt.',
        'getaddrinfo' => 'Der Servername lässt sich nicht auflösen. Schreibweise prüfen.',
        'name or service not known' => 'Der Servername lässt sich nicht auflösen. Schreibweise prüfen.',
        'authentication' => 'Die Anmeldung am Mailserver wurde abgelehnt. Benutzername und Passwort prüfen. Manche Anbieter verlangen ein App-Passwort.',
        'username and password not accepted' => 'Die Anmeldung am Mailserver wurde abgelehnt. Benutzername und Passwort prüfen. Manche Anbieter verlangen ein App-Passwort.',
        'relay access denied' => 'Der Server verschickt nicht für diese Adresse. Anmeldedaten eintragen oder die Absenderadresse des Servers verwenden.',
        'sender address rejected' => 'Der Server lehnt die Absenderadresse ab. Eine Adresse verwenden, die zum Konto gehört.',
        'starttls' => 'Der Server bietet STARTTLS nicht wie erwartet an. Verschlüsselung und Port prüfen.',
    ];

    public static function explain(string $error): string
    {
        $lower = strtolower($error);

        foreach (self::HINTS as $needle => $hint) {
            if (str_contains($lower, $needle)) {
                return $hint;
            }
        }

        return 'Der Versand ist fehlgeschlagen. Servername, Port, Verschlüsselung und Anmeldedaten prüfen.';
    }
}
