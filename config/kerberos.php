<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Keytab-Datei (optional)
    |--------------------------------------------------------------------------
    |
    | Pfad zu einer Keytab-Datei mit dem Schlüssel des Dienstkontos, z. B.
    | /etc/auth/auth.keytab. Gedacht für Docker (Secret/Volume) und
    | Konfigurationsmanagement. Ist der Wert gesetzt, hat die Datei Vorrang vor
    | einem in der Administration hochgeladenen Keytab.
    |
    | Ohne diesen Wert lädst du das Keytab unter Administration, Windows-Anmeldung hoch.
    | Es wird dann verschlüsselt (mit APP_KEY) in der Datenbank abgelegt.
    |
    */

    'keytab_path' => env('KERBEROS_KEYTAB'),

    /*
    |--------------------------------------------------------------------------
    | Zulässige Zeitabweichung in Sekunden
    |--------------------------------------------------------------------------
    |
    | Wie weit die Uhr des Clients von der des Servers abweichen darf. Kerberos
    | selbst verlangt höchstens 300 Sekunden (5 Minuten).
    |
    */

    'clock_skew' => (int) env('KERBEROS_CLOCK_SKEW', 300),

    /*
    |--------------------------------------------------------------------------
    | Dienstklasse
    |--------------------------------------------------------------------------
    |
    | Der Teil vor dem Schrägstrich im SPN. Browser verlangen für Webseiten
    | immer HTTP/<hostname>.
    |
    */

    'service_class' => env('KERBEROS_SERVICE_CLASS', 'HTTP'),

    /*
    |--------------------------------------------------------------------------
    | Schutz vor Wiederverwendung (Replay)
    |--------------------------------------------------------------------------
    |
    | Ein abgefangenes Anmelde-Token kann nur einmal benutzt werden. Nur für
    | Fehlersuche ausschalten.
    |
    */

    'replay_protection' => (bool) env('KERBEROS_REPLAY_PROTECTION', true),

];
