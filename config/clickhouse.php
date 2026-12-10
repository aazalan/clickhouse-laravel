<?php

return [
    'host' => env('CLICKHOUSE_HOST', '127.0.0.1'),
    'port' => (int) env('CLICKHOUSE_PORT', 8123),
    'database' => env('CLICKHOUSE_DATABASE', 'analytics_study'),
    'username' => env('CLICKHOUSE_USERNAME', 'study'),
    'password' => env('CLICKHOUSE_PASSWORD', ''),
    'seed_rows' => env('CLICKHOUSE_SEED_ROWS', 100_000),
];
