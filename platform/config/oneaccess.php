<?php

return [
    'platform_name' => env('APP_NAME', 'Techvizo/RMB OneAccess'),
    'plugin_version' => '1.1.9',
    'plugin_zip_path' => storage_path('app/plugins/techvizo-rmb-connect.zip'),
    'installer_lock_path' => storage_path('app/installed.lock'),

    'security' => [
        'require_https' => (bool) env('ONEACCESS_REQUIRE_HTTPS', true),
        'token_ttl_seconds' => (int) env('ONEACCESS_TOKEN_TTL', 60),
        'clock_skew_seconds' => (int) env('ONEACCESS_CLOCK_SKEW', 30),
        'pairing_ttl_minutes' => (int) env('ONEACCESS_PAIRING_TTL', 30),
        'http_timeout_seconds' => (int) env('ONEACCESS_HTTP_TIMEOUT', 15),
        'rate_limit_login_per_min' => (int) env('ONEACCESS_RATE_LIMIT_LOGIN', 10),
        'rate_limit_api_per_min' => (int) env('ONEACCESS_RATE_LIMIT_API', 60),
    ],

    'roles' => [
        'super_admin' => 'Super Administrator',
        'admin' => 'Administrator',
        'project_manager' => 'Project Manager',
        'developer' => 'Developer / Support Executive',
    ],

    'wp_roles' => [
        'administrator' => 'Administrator',
        'shop_manager' => 'Shop Manager (WooCommerce)',
        'editor' => 'Editor',
        'author' => 'Author',
        'contributor' => 'Contributor',
        'subscriber' => 'Subscriber',
    ],

    'platforms' => [
        'wordpress' => 'WordPress',
        'woocommerce' => 'WooCommerce',
    ],

    'project_tiers' => [
        'tier_1' => 'Tier 1 (Critical)',
        'tier_2' => 'Tier 2 (High)',
        'tier_3' => 'Tier 3 (Standard)',
        'tier_4' => 'Tier 4 (Low)',
    ],
];
