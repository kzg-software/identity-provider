<?php

namespace App\Support;

use Throwable;

/** Hilfen für die eigenen Fehlerseiten unter resources/views/errors. */
class ErrorPage
{
    /** Englische Standardtexte des Frameworks, die nichts Brauchbares sagen. */
    private const GENERIC = [
        'This action is unauthorized.',
        'Forbidden',
        'Unauthorized',
        'Unauthenticated.',
        'Not Found',
        'Bad Request',
    ];

    /**
     * Die Meldung, die die Anwendung selbst mit abort(403, '…') mitgegeben hat.
     * Frameworktexte und Meldungen anderer Fehlerarten bleiben unsichtbar.
     */
    public static function hint(?Throwable $exception): ?string
    {
        if ($exception === null || ! method_exists($exception, 'getStatusCode')) {
            return null;
        }

        $message = trim($exception->getMessage());

        if ($message === '' || in_array($message, self::GENERIC, true) || preg_match('/^(No query results|The .*(route|method))/i', $message)) {
            return null;
        }

        return $message;
    }
}
