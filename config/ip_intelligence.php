<?php

return [
    /*
    |--------------------------------------------------------------------------
    | IP Intelligence Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for IP intelligence data sources and processors
    |
    */

    'db_ip' => [
        'enabled' => env('DB_IP_ENABLED', true),
        'url_template' => env('DB_IP_URL_TEMPLATE', 'https://download.db-ip.com/free/dbip-city-lite-{year}-{month}.mmdb.gz'),
        'storage_path' => env('DB_IP_STORAGE_PATH', storage_path('app/db-ip')),
        'rate_limit' => env('DB_IP_RATE_LIMIT', 100), // requests per minute
    ],

    'ip_api' => [
        'enabled' => env('IP_API_ENABLED', true),
        'base_url' => env('IP_API_BASE_URL', 'http://ip-api.com/json'),
        'api_key' => env('IP_API_KEY'), // Optional for pro version
        'rate_limit' => env('IP_API_RATE_LIMIT', 45), // requests per minute for free tier
        'batch_size' => env('IP_API_BATCH_SIZE', 100), // IPs per batch request
        'timeout' => env('IP_API_TIMEOUT', 30), // seconds
        'fields' => [
            'status', 'message', 'continent', 'continentCode', 'country', 'countryCode',
            'region', 'regionName', 'city', 'district', 'zip', 'lat', 'lon', 'timezone',
            'offset', 'currency', 'isp', 'org', 'as', 'asname', 'reverse', 'mobile',
            'proxy', 'hosting', 'query'
        ],
    ],

    'dnsbl' => [
        'enabled' => env('DNSBL_ENABLED', true),
        'services' => [
            'zen.spamhaus.org',
            'sbl.spamhaus.org',
            'css.spamhaus.org',
            'pbl.spamhaus.org',
            'bl.spamcop.net',
            'dnsbl.sorbs.net',
            'http.dnsbl.sorbs.net',
            'misc.dnsbl.sorbs.net',
            'smtp.dnsbl.sorbs.net',
            'socks.dnsbl.sorbs.net',
            'spam.dnsbl.sorbs.net',
            'web.dnsbl.sorbs.net',
            'zombie.dnsbl.sorbs.net',
            'b.barracudacentral.org',
            'dnsbl.dronebl.org',
            'rbl.efnetrbl.org',
            'blacklist.woody.ch',
            'bogons.cymru.com',
            'v4.fullbogons.cymru.com',
            'torexit.dan.me.uk',
        ],
        'rate_limit' => env('DNSBL_RATE_LIMIT', 10), // requests per second
        'timeout' => env('DNSBL_TIMEOUT', 5), // seconds
        'concurrent_checks' => env('DNSBL_CONCURRENT_CHECKS', 5),
    ],

    'general' => [
        'chunk_size' => env('IP_PROCESSOR_CHUNK_SIZE', 100), // IPs processed per chunk
        'max_execution_time' => env('IP_PROCESSOR_MAX_TIME', 3600), // seconds
        'log_level' => env('IP_PROCESSOR_LOG_LEVEL', 'info'),
        'retry_attempts' => env('IP_PROCESSOR_RETRY_ATTEMPTS', 3),
        'retry_delay' => env('IP_PROCESSOR_RETRY_DELAY', 5), // seconds
    ],

    'storage' => [
        'keep_history_days' => env('IP_HISTORY_KEEP_DAYS', 365),
        'cleanup_enabled' => env('IP_CLEANUP_ENABLED', true),
    ],
];
