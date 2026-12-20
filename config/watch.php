<?php

return [
    // Turn the reporter off without removing the package.
    'enabled' => env('WATCH_ENABLED', true),

    // Where Watch lives, and the token it gave this app.
    'url' => env('WATCH_URL', 'https://twentyseven.eduardocruz.com'),
    'token' => env('WATCH_TOKEN'),

    // Share of successful requests to report, 0 to 1. Failures are always reported.
    'request_sample_rate' => (float) env('WATCH_REQUEST_SAMPLE_RATE', 1.0),

    // Requests whose path matches are never reported.
    'ignore_paths' => ['up', 'livewire/*', 'pulse*', 'horizon*', 'telescope*', '_debugbar/*', 'nightwatch*'],

    // Artisan commands that are noise: the scheduler and queue loops report their own work.
    'ignore_commands' => ['schedule:run', 'schedule:work', 'schedule:finish', 'queue:work', 'queue:listen', 'queue:restart', 'package:discover', 'vendor:publish', 'optimize', 'optimize:clear', 'config:cache', 'route:cache', 'view:cache', 'event:cache', 'list', 'help'],

    // Send as soon as this many events are waiting, and after every job in a worker.
    'batch_size' => 100,

    // Seconds the app will wait on Watch. Reporting must never slow the app down.
    'timeout' => 1.0,

    // Strip emails, IPs, long numbers, tokens and duplicate-key values from exception messages
    // before they leave the app, and cap their length.
    'redact' => env('WATCH_REDACT', true),
    'message_limit' => 500,
];
