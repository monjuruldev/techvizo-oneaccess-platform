<?php

return [
    'platform_name' => in_array(trim((string) env('APP_NAME', '')), ['', 'Laravel', 'OneAccess', 'Techvizo/RMB OneAccess'], true)
        ? 'ShieldPass'
        : env('APP_NAME', 'ShieldPass'),
    'plugin_version' => '1.2.6',
    'plugin_zip_path' => storage_path('app/plugins/techvizo-rmb-connect.zip'),
    'bundled_plugin_zip_path' => resource_path('plugins/techvizo-rmb-connect.zip'),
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
        'super_admin' => 'Server Super Admin',
        'admin' => 'Server Admin',
        'master_admin' => 'Master Admin',
        'branch_admin' => 'Branch Admin',
        'team_lead' => 'Team Lead',
        'employee' => 'Employee',
    ],

    'role_scopes' => [
        'server' => 'Server (All Companies & Server Controls)',
        'all_branches' => 'Company (All Branches within Company)',
        'branch' => 'Specific Branch Only',
    ],

    'permissions_catalog' => [
        'companies.view' => ['group' => 'Companies', 'label' => 'View Companies', 'description' => 'Browse tenant companies and resource counts across the server.'],
        'companies.manage' => ['group' => 'Companies', 'label' => 'Manage Companies', 'description' => 'Create, edit, suspend/activate, delete companies and rotate company WP API keys.'],
        'branches.view' => ['group' => 'Branches', 'label' => 'View Branches', 'description' => 'View the branches directory and per-branch counts within scope.'],
        'branches.manage' => ['group' => 'Branches', 'label' => 'Manage Branches', 'description' => 'Create, edit, activate/deactivate branches and rotate branch WP API keys.'],
        'employees.view' => ['group' => 'Employees', 'label' => 'View Employees', 'description' => 'Browse employee directory and profiles within assigned scope.'],
        'employees.manage' => ['group' => 'Employees', 'label' => 'Manage Employees', 'description' => 'Create, edit, activate/offboard employees and reset 2FA within scope.'],
        'projects.view' => ['group' => 'Projects', 'label' => 'View Projects', 'description' => 'View projects within scope (or assigned projects for team leads).'],
        'projects.manage' => ['group' => 'Projects', 'label' => 'Manage Projects', 'description' => 'Create, update, and delete client projects and assign teams.'],
        'websites.view_all' => ['group' => 'Websites', 'label' => 'View All Scope Websites', 'description' => 'See all client websites in scope instead of only explicitly assigned sites.'],
        'websites.manage' => ['group' => 'Websites', 'label' => 'Manage Websites', 'description' => 'Register, edit, delete, verify, disconnect, rotate secrets, and set default WP user.'],
        'websites.health_check' => ['group' => 'Websites', 'label' => 'Run Health Checks', 'description' => 'Trigger live WordPress health, inventory, and user sync checks.'],
        'websites.direct_login' => ['group' => 'Websites', 'label' => 'Direct One-Click Login', 'description' => 'Launch one-click WP Admin login on any connected website in scope using its default WP user.'],
        'permissions.manage' => ['group' => 'Access Control', 'label' => 'Manage Website Permissions', 'description' => 'Grant and revoke employee website login permissions.'],
        'access_requests.review' => ['group' => 'Access Control', 'label' => 'Review Access Requests', 'description' => 'Approve or reject employee website access requests in scope.'],
        'activity_logs.view_all' => ['group' => 'Audit & Security', 'label' => 'View Scope Activity Logs', 'description' => 'View all platform & WordPress activity logs within scope.'],
        'activity_logs.export' => ['group' => 'Audit & Security', 'label' => 'Export Activity Logs', 'description' => 'Export filtered audit timelines to CSV.'],
        'activity_logs.delete' => ['group' => 'Audit & Security', 'label' => 'Delete Activity Logs', 'description' => 'Bulk delete activity log entries.'],
        'security_audit.view' => ['group' => 'Audit & Security', 'label' => 'Security & Audit Dashboard', 'description' => 'Inspect security metrics, retry remote revocations, and terminate sessions.'],
        'integrations.manage' => ['group' => 'Server', 'label' => 'Integrations & Plugin Releases', 'description' => 'Manage global Agency API key, security thresholds, and WP plugin releases.'],
        'settings.manage' => ['group' => 'Server', 'label' => 'System Settings', 'description' => 'Configure server-wide 2FA, user locks, SMTP mail, and GitHub updater (Super Admin).'],
        'roles.manage' => ['group' => 'Server', 'label' => 'Role Manager', 'description' => 'Create and edit roles & permission policies (Super Admin).'],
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
