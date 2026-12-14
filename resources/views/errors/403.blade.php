@include('errors.layout', [
    'code' => 403,
    'title' => 'Kein Zugriff',
    'text' => 'Für diese Seite fehlt Ihrem Konto die Berechtigung. Wenden Sie sich an einen Administrator, wenn Sie Zugriff benötigen.',
    'icon' => 'lock',
    'hint' => \App\Support\ErrorPage::hint($exception ?? null),
])
