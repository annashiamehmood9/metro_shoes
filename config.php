<?php
/*
 * Metro Shoes settings.
 * XAMPP's MySQL (MariaDB) uses the user "root" with no password by default.
 * Change these if your MySQL is set up differently. Environment variables
 * with the same names override them (the test runner uses this).
 */
return [
    'db_host'   => getenv('METRO_DB_HOST') ?: '127.0.0.1',
    'db_port'   => getenv('METRO_DB_PORT') ?: '3306',
    'db_name'   => getenv('METRO_DB_NAME') ?: 'metro_shoes',
    'db_user'   => getenv('METRO_DB_USER') ?: 'root',
    'db_pass'   => getenv('METRO_DB_PASS') !== false ? getenv('METRO_DB_PASS') : '',
    'timezone'  => 'Asia/Karachi',
    // ExchangeRate-API open access endpoint (no key needed), refreshed at most once a day
    'fx_url'    => getenv('METRO_FX_URL') ?: 'https://open.er-api.com/v6/latest/GBP',
    'log_dir'   => getenv('METRO_LOG_DIR') ?: __DIR__ . '/logs',
    'cache_dir' => getenv('METRO_CACHE_DIR') ?: __DIR__ . '/cache',
    // set METRO_HTTPS=1 when the site is served over HTTPS so cookies are only sent securely
    'https'     => getenv('METRO_HTTPS') === '1',
];
