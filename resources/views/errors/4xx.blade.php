@include('errors.layout', [
    'code' => method_exists($exception ?? null, 'getStatusCode') ? $exception->getStatusCode() : 400,
    'title' => 'Anfrage nicht möglich',
    'text' => 'Die Anfrage konnte nicht verarbeitet werden.',
    'icon' => 'bolt',
    'hint' => \App\Support\ErrorPage::hint($exception ?? null),
])
