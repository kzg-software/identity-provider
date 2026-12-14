@include('errors.layout', [
    'code' => 500,
    'title' => 'Es ist ein Fehler aufgetreten',
    'text' => 'Auf dem Server ist etwas schiefgegangen. Versuchen Sie es in einem Moment erneut. Besteht das Problem weiter, informieren Sie einen Administrator.',
    'icon' => 'bolt',
    'hint' => null,
])
