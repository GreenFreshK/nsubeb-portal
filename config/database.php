<?php

// Connection values come from the environment, with the dedicated development server as the default.
// Tests set DB_DATABASE=nsubebtest in phpunit.xml. When DB_USERNAME is not set, the runtime account
// (registry_app, DML only) is used if its credential file exists, otherwise the portal DDL account.
$runtime = dirname(__DIR__).'/storage/phase5b-runtime';
$explicitUser = env('DB_USERNAME');

return [
    'default' => 'mysql',
    'connections' => ['mysql' => [
        'driver' => 'mysql', 'host' => env('DB_HOST', '127.0.0.1'), 'port' => (int) env('DB_PORT', 3387), 'database' => env('DB_DATABASE', 'nsubebdev'),
        'username' => $explicitUser ?: (is_file($runtime) ? 'registry_app' : 'portal'),
        'password' => $explicitUser ? env('DB_PASSWORD') : (is_file($runtime) ? trim(file_get_contents($runtime)) : env('DB_PASSWORD')), 'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci', 'strict' => true, 'engine' => 'InnoDB', 'url' => null, 'unix_socket' => '',
    ]],
    'migrations' => ['table' => 'migrations', 'update_date_on_publish' => true],
];
