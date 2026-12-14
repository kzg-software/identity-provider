@include('errors.layout', [
    'code' => 401,
    'title' => 'Anmeldung erforderlich',
    'text' => 'Bitte melden Sie sich an, um diese Seite zu sehen.',
    'icon' => 'lock',
    'hint' => \App\Support\ErrorPage::hint($exception ?? null),
])
