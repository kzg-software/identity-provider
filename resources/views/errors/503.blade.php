@include('errors.layout', [
    'code' => 503,
    'title' => 'Wartungsarbeiten',
    'text' => 'Das System ist gerade nicht erreichbar, weil es gewartet oder aktualisiert wird. Bitte versuchen Sie es in einigen Minuten erneut.',
    'icon' => 'wrench',
    'hint' => null,
])
