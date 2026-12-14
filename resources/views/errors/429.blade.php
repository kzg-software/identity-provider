@include('errors.layout', [
    'code' => 429,
    'title' => 'Zu viele Anfragen',
    'text' => 'Es kamen in kurzer Zeit zu viele Anfragen. Warten Sie einen Moment und versuchen Sie es dann erneut.',
    'icon' => 'clock',
    'hint' => null,
])
