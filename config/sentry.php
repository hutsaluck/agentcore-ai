<?php

use App\Observability\SentryPrivacyFilter;

return [
    'dsn' => env('SENTRY_LARAVEL_DSN'),
    'release' => env('SENTRY_RELEASE'),
    'environment' => env('APP_ENV'),
    'before_send' => [SentryPrivacyFilter::class, 'strip'],
    'send_default_pii' => false,
    'enable_metrics' => false,
    'enable_logs' => false,
    'traces_sample_rate' => null,
    'breadcrumbs' => [
        'logs' => false,
        'cache' => false,
        'queue_info' => false,
        'sql_queries' => false,
        'http_client_requests' => false,
        'command_info' => false,
        'notifications' => false,
    ],
];
