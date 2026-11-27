<?php

return [
    'version' => '1.0.0',

    'platform_url' => env('SHIELDPASS_PLATFORM_URL', ''),
    'site_key' => env('SHIELDPASS_SITE_KEY', ''),
    'site_secret' => env('SHIELDPASS_SITE_SECRET', ''),

    /*
     * Authentication guard & User model used when establishing 1-click SSO sessions.
     * Works with default Laravel auth, Filament, Nova, Jetstream, Breeze, and custom guards.
     */
    'guard' => env('SHIELDPASS_AUTH_GUARD', 'web'),
    'user_model' => env('SHIELDPASS_USER_MODEL', 'App\\Models\\User'),
    'role_column' => env('SHIELDPASS_ROLE_COLUMN', 'role'),
    'active_column' => env('SHIELDPASS_ACTIVE_COLUMN', 'is_active'),
    'admin_redirect' => env('SHIELDPASS_ADMIN_REDIRECT', '/admin'),

    /*
     * Security enforcement defaults.
     */
    'require_https' => (bool) env('SHIELDPASS_REQUIRE_HTTPS', true),
    'clock_skew' => (int) env('SHIELDPASS_CLOCK_SKEW', 30),
    'auto_provision' => (bool) env('SHIELDPASS_AUTO_PROVISION', true),
    'route_prefix' => env('SHIELDPASS_ROUTE_PREFIX', 'shieldpass'),

    /*
     * Map ShieldPass canonical role keys to your Laravel application's role values.
     */
    'role_map' => [
        'administrator' => env('SHIELDPASS_ROLE_ADMIN', 'admin'),
        'shop_manager' => env('SHIELDPASS_ROLE_MANAGER', 'manager'),
        'editor' => env('SHIELDPASS_ROLE_EDITOR', 'editor'),
        'author' => env('SHIELDPASS_ROLE_AUTHOR', 'author'),
        'contributor' => env('SHIELDPASS_ROLE_CONTRIBUTOR', 'staff'),
        'subscriber' => env('SHIELDPASS_ROLE_VIEWER', 'viewer'),
    ],
];
