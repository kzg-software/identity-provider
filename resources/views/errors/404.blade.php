@include('errors.layout', [
    'code' => 404,
    'title' => 'Seite nicht gefunden',
    'text' => 'Die Adresse gibt es nicht oder der Inhalt wurde entfernt. Prüfen Sie die Adresse oder gehen Sie zurück zur Startseite.',
    'icon' => 'search',
    'hint' => \App\Support\ErrorPage::hint($exception ?? null),
])
