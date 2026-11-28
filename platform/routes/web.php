<?php

use App\Http\Controllers\AccessRequestController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CodeCheckController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyRegistrationController;
use App\Http\Controllers\CsvImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailSettingsController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\IntegrationSettingsController;
use App\Http\Controllers\OneClickLoginController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SecurityAuditController;
use App\Http\Controllers\ShopifyAppController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\SystemSettingsController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WorkspaceMembershipController;
use App\Http\Controllers\WpPluginController;
use Illuminate\Support\Facades\Route;

// Built-in cPanel-friendly Web Installer (locked automatically once installed)
Route::prefix('install')->name('install.')->middleware('not_installed')->group(function (): void {
    Route::get('/', [InstallController::class, 'index'])->name('index');
    Route::get('/environment', [InstallController::class, 'environment'])->name('environment');
    Route::post('/environment', [InstallController::class, 'saveEnvironment'])->name('environment.save');
    Route::get('/migrate', [InstallController::class, 'showMigrate'])->name('migrate');
    Route::post('/migrate', [InstallController::class, 'runMigrate'])->name('migrate.run');
    Route::get('/admin', [InstallController::class, 'showAdmin'])->name('admin');
    Route::post('/admin', [InstallController::class, 'createAdmin'])->name('admin.create');
});

// Public Landing Home Page & Self-Service Company Registration (reviewed by Super Admin / Server Admin)
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/brand/asset/{slot}', [SystemSettingsController::class, 'serveBrandAsset'])
    ->where('slot', 'icon|logo_light|logo_dark')
    ->name('brand.asset');
Route::get('/brand/shieldpass-{asset}', fn (string $asset) => redirect('/brand/shieldpax-'.match ($asset) {
    'icon-64.png', 'icon-192.png' => 'icon-256.png',
    default => $asset,
}, 301))->where('asset', 'icon\.svg|icon-(64|192|256|512)\.png|logo-(light|dark)\.(svg|png)');
Route::get('/maintenance-access/{token}', [SystemSettingsController::class, 'bypassMaintenance'])
    ->where('token', '[A-Za-z0-9_-]+')
    ->name('maintenance.bypass');
Route::post('/register-company', [CompanyRegistrationController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('company-registrations.store');

// Installable Shopify App OAuth 2.0 Flow & Embedded Admin View
Route::prefix('shopify')->name('shopify.')->group(function (): void {
    Route::get('/install', [ShopifyAppController::class, 'install'])->middleware('throttle:30,1')->name('install');
    Route::get('/callback', [ShopifyAppController::class, 'callback'])->middleware('throttle:30,1')->name('callback');
    Route::get('/app', [ShopifyAppController::class, 'embedded'])->name('app');
});

// Guest Authentication Routes
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [CompanyRegistrationController::class, 'create'])->name('register');
    Route::get('/register-company', [CompanyRegistrationController::class, 'create'])->name('company-registrations.create');
    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'send'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
});

// Authenticated Routes (before 2FA challenge completion)
Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/two-factor-challenge', [TwoFactorController::class, 'show'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorController::class, 'verify'])->name('two-factor.verify');
    Route::post('/two-factor-challenge/email', [TwoFactorController::class, 'sendEmailCode'])
        ->middleware('throttle:10,1')
        ->name('two-factor.email.send');
});

// Full Authenticated Platform Routes (2FA verified)
Route::middleware(['auth', 'active', 'two_factor'])->group(function (): void {
    // 1. Centralised Dashboard & Active Workspace Switcher / Invitations
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/workspace/switch', [WorkspaceMembershipController::class, 'switchWorkspace'])->name('workspace.switch');
    Route::post('/workspace-invitations/{invitation}/accept', [WorkspaceMembershipController::class, 'acceptInvitation'])->name('workspace-invitations.accept');
    Route::post('/workspace-invitations/{invitation}/decline', [WorkspaceMembershipController::class, 'declineInvitation'])->name('workspace-invitations.decline');

    // 1-alt. Universal CSV Import & Demo Template Downloads + Live Unique Code Validation
    Route::get('/codes/check', [CodeCheckController::class, 'check'])
        ->middleware('permission:companies.manage,branches.manage')
        ->name('codes.check');
    Route::get('/csv-import/{resource}/demo', [CsvImportController::class, 'downloadDemo'])->name('csv.demo');
    Route::post('/csv-import/{resource}/preflight', [CsvImportController::class, 'preflight'])->name('csv.preflight');
    Route::post('/csv-import/{resource}', [CsvImportController::class, 'import'])->name('csv.import');

    // 1a. Multi-Company Tenant Management (Server Super Admin & Server Admin)
    Route::middleware('permission:companies.view,companies.manage')->group(function (): void {
        Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
    });
    Route::middleware('permission:companies.manage')->group(function (): void {
        Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::put('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
        Route::put('/companies/{company}/wp-security', [CompanyController::class, 'updateWpSecurity'])->name('companies.wp-security.update');
        Route::post('/companies/{company}/suspend', [CompanyController::class, 'suspend'])->name('companies.suspend');
        Route::post('/companies/{company}/activate', [CompanyController::class, 'activate'])->name('companies.activate');
        Route::post('/companies/{company}/rotate-key', [CompanyController::class, 'rotateApiKey'])->name('companies.rotate-key');
        Route::delete('/companies/bulk', [CompanyController::class, 'bulkDestroy'])->name('companies.bulk-destroy');
        Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
    });

    // 1a-reg. Company Self-Registration Approval / Rejection (Super Admin & Server Admin)
    Route::post('/company-registrations/{registration}/approve', [CompanyRegistrationController::class, 'approve'])
        ->name('company-registrations.approve');
    Route::post('/company-registrations/{registration}/reject', [CompanyRegistrationController::class, 'reject'])
        ->name('company-registrations.reject');

    // 1a-ii. Company Settings (for Company Master Admins managing their own company's WP security policy)
    Route::get('/company-settings', [CompanyController::class, 'companySettings'])->name('company-settings.index');
    Route::put('/company-settings', [CompanyController::class, 'updateOwnWpSecurity'])->name('company-settings.update');

    // 1b. Multi-Branch Management (Server Super Admin, Server Admin, Company Master Admin)
    Route::middleware('permission:branches.view,branches.manage')->group(function (): void {
        Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
        Route::get('/branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
    });
    Route::middleware('permission:branches.manage')->group(function (): void {
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::post('/branches/{branch}/rotate-key', [BranchController::class, 'rotateApiKey'])->name('branches.rotate-key');
        Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');
    });

    // 2. Client Websites & One-Click Login
    Route::get('/websites', [WebsiteController::class, 'index'])->name('websites.index');
    Route::post('/websites', [WebsiteController::class, 'store'])->middleware('permission:websites.manage')->name('websites.store');
    Route::get('/websites/sync-targets', [WebsiteController::class, 'syncTargets'])->middleware('permission:websites.health_check,websites.manage')->name('websites.sync-targets');
    Route::get('/websites/{website}', [WebsiteController::class, 'show'])->name('websites.show');
    Route::put('/websites/{website}', [WebsiteController::class, 'update'])->middleware('permission:websites.manage')->name('websites.update');
    Route::put('/websites/{website}/default-wp-user', [WebsiteController::class, 'updateDefaultWpUser'])->middleware('permission:websites.manage')->name('websites.default-wp-user');
    Route::put('/websites/{website}/cpanel', [WebsiteController::class, 'updateCpanel'])->middleware('permission:websites.manage')->name('websites.cpanel.update');
    Route::put('/websites/{website}/platform-config', [WebsiteController::class, 'updatePlatformConfig'])->middleware('permission:websites.manage')->name('websites.platform-config.update');
    Route::delete('/websites/{website}', [WebsiteController::class, 'destroy'])->middleware('permission:websites.manage')->name('websites.destroy');
    Route::post('/websites/{website}/verify', [WebsiteController::class, 'verify'])->middleware('permission:websites.manage')->name('websites.verify');
    Route::post('/websites/{website}/health-check', [WebsiteController::class, 'healthCheck'])->middleware('permission:websites.health_check,websites.manage')->name('websites.health');
    Route::post('/websites/{website}/sync', [WebsiteController::class, 'sync'])->middleware('permission:websites.health_check,websites.manage')->name('websites.sync');
    Route::post('/websites/{website}/disconnect', [WebsiteController::class, 'disconnect'])->middleware('permission:websites.manage')->name('websites.disconnect');
    Route::post('/websites/{website}/regenerate-credentials', [WebsiteController::class, 'regenerateCredentials'])->middleware('permission:websites.manage')->name('websites.regenerate');
    Route::post('/websites/{website}/wp-passwords/reveal', [WebsiteController::class, 'revealWpPasswords'])->middleware('throttle:12,1')->name('websites.wp-passwords.reveal');
    Route::post('/websites/{website}/wp-passwords/rotate', [WebsiteController::class, 'rotateWpPassword'])->middleware('throttle:12,1')->name('websites.wp-passwords.rotate');

    // One-Click WordPress Admin & cPanel Hosting Login Handoff (POST to prevent CSRF / link prefetching)
    Route::post('/websites/{website}/login', [OneClickLoginController::class, 'launch'])
        ->middleware('throttle:sso-launch')
        ->name('websites.one-click-login');
    Route::post('/websites/{website}/cpanel-login', [OneClickLoginController::class, 'launchCpanel'])
        ->middleware('throttle:sso-launch')
        ->name('websites.cpanel-login');

    // 3. Employees (employee-only) & Users (all roles) Management (Scoped by Company, Branch & Role Hierarchy)
    Route::middleware('permission:employees.view,employees.manage')->group(function (): void {
        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/users', [EmployeeController::class, 'usersIndex'])->name('users.index');
        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
        Route::get('/users/{employee}', [EmployeeController::class, 'show'])->name('users.show');
    });
    Route::middleware('permission:employees.manage')->group(function (): void {
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::put('/users/{employee}', [EmployeeController::class, 'update'])->name('users.update');
        Route::post('/employees/{employee}/workspaces', [WorkspaceMembershipController::class, 'storeMembership'])->name('employees.workspaces.store');
        Route::delete('/employees/{employee}/workspaces/{membership}', [WorkspaceMembershipController::class, 'destroyMembership'])->name('employees.workspaces.destroy');
        Route::post('/workspace-invitations', [WorkspaceMembershipController::class, 'sendInvitation'])->name('workspace-invitations.store');
        Route::delete('/workspace-invitations/{invitation}', [WorkspaceMembershipController::class, 'revokeInvitation'])->name('workspace-invitations.destroy');
        Route::post('/employees/{employee}/suspend', [EmployeeController::class, 'suspend'])->name('employees.suspend');
        Route::post('/employees/{employee}/deactivate', [EmployeeController::class, 'deactivate'])->name('employees.deactivate');
        Route::post('/employees/{employee}/activate', [EmployeeController::class, 'activate'])->name('employees.activate');
        Route::post('/employees/{employee}/reset-2fa', [EmployeeController::class, 'resetTwoFactor'])->name('employees.reset-2fa');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
        Route::delete('/users/{employee}', [EmployeeController::class, 'destroy'])->name('users.destroy');
    });

    // 4. Project Management (Scoped by Branch / Assigned Team Lead)
    Route::middleware('permission:projects.view,projects.manage')->group(function (): void {
        Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
        Route::post('/projects/{project}/members', [ProjectController::class, 'syncMember'])->name('projects.members.sync');
        Route::delete('/projects/{project}/members/{employee}', [ProjectController::class, 'removeMember'])->name('projects.members.remove');
    });
    Route::middleware('permission:projects.manage')->group(function (): void {
        Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    });

    // 5. Website Access Permissions
    Route::middleware('permission:permissions.manage')->group(function (): void {
        Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
        Route::post('/permissions', [PermissionController::class, 'store'])->name('permissions.store');
        Route::post('/permissions/{permission}/revoke', [PermissionController::class, 'revoke'])->name('permissions.revoke');
    });

    // 5b. Website Access Requests (Employees request within own branch; Reviewers approve/reject within scope)
    Route::get('/access-requests', [AccessRequestController::class, 'index'])->name('access-requests.index');
    Route::post('/access-requests', [AccessRequestController::class, 'store'])->name('access-requests.store');
    Route::post('/access-requests/{accessRequest}/cancel', [AccessRequestController::class, 'cancel'])->name('access-requests.cancel');
    Route::middleware('permission:access_requests.review')->group(function (): void {
        Route::post('/access-requests/{accessRequest}/approve', [AccessRequestController::class, 'approve'])->name('access-requests.approve');
        Route::post('/access-requests/{accessRequest}/reject', [AccessRequestController::class, 'reject'])->name('access-requests.reject');
    });

    // 6. Activity Logs (Scoped by Branch / Role)
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('/activity-logs/export', [ActivityLogController::class, 'export'])
        ->middleware('permission:activity_logs.export')
        ->name('activity-logs.export');
    Route::delete('/activity-logs/bulk', [ActivityLogController::class, 'bulkDestroy'])
        ->middleware('permission:activity_logs.delete')
        ->name('activity-logs.bulk-destroy');

    // 7. Security & Audit (Scoped by Branch)
    Route::middleware('permission:security_audit.view')->group(function (): void {
        Route::get('/security-audit', [SecurityAuditController::class, 'index'])->name('security-audit.index');
        Route::post('/security-audit/revocations/{task}/retry', [SecurityAuditController::class, 'retryRevocation'])->name('security-audit.revocations.retry');
        Route::post('/security-audit/sessions/{sessionId}/terminate', [SecurityAuditController::class, 'terminateSession'])->name('security-audit.sessions.terminate');
        Route::delete('/security-audit/sessions/{sessionId}', [SecurityAuditController::class, 'terminateSession'])->name('security-audit.sessions.destroy');
    });

    // 8. Integration Settings & Plugin Update Releases (Server Admin / Super Admin)
    Route::middleware('permission:integrations.manage')->group(function (): void {
        Route::get('/integrations', [IntegrationSettingsController::class, 'index'])->name('integrations.index');
        Route::put('/integrations', [IntegrationSettingsController::class, 'update'])->name('integrations.update');
        Route::put('/integrations/shopify-app', [IntegrationSettingsController::class, 'updateShopifyApp'])->name('integrations.shopify-app.update');
        Route::get('/integrations/plugin/download', [IntegrationSettingsController::class, 'downloadPlugin'])->name('integrations.plugin.download');
        Route::post('/integrations/releases', [IntegrationSettingsController::class, 'storeRelease'])->name('integrations.releases.store');
        Route::post('/integrations/releases/{release}/activate', [IntegrationSettingsController::class, 'activateRelease'])->name('integrations.releases.activate');
        Route::get('/integrations/releases/{release}/download', [IntegrationSettingsController::class, 'downloadRelease'])->name('integrations.releases.download');
        Route::delete('/integrations/releases/{release}', [IntegrationSettingsController::class, 'destroyRelease'])->name('integrations.releases.destroy');
        Route::post('/integrations/registration-key/rotate', [IntegrationSettingsController::class, 'rotateRegistrationKey'])->name('integrations.registration-key.rotate');
    });

    // 8b. Platform Connectors & Plugin Downloads (WordPress, Laravel, Magento, Shopify — Accessible to ALL Authenticated Users)
    Route::get('/wp-plugin', [WpPluginController::class, 'index'])->name('wp-plugin.index');
    Route::get('/wp-plugin/download', [WpPluginController::class, 'downloadLatest'])->name('wp-plugin.download');
    Route::get('/wp-plugin/releases/{release}/download', [WpPluginController::class, 'downloadRelease'])->name('wp-plugin.releases.download');
    Route::get('/connectors/{platform}/download', [WpPluginController::class, 'downloadConnector'])
        ->whereIn('platform', ['wordpress', 'woocommerce', 'laravel', 'magento', 'shopify'])
        ->name('connectors.download');

    // 8c. Support & Feedback (Accessible to ALL Authenticated Users)
    Route::get('/support', [SupportController::class, 'index'])->name('support.index');
    Route::post('/support', [SupportController::class, 'store'])->name('support.store');
    Route::put('/support/{supportTicket}', [SupportController::class, 'update'])->name('support.update');
    Route::post('/support/{supportTicket}/close', [SupportController::class, 'close'])->name('support.close');

    // 9. My Profile, Avatar Upload & Personal 2FA
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::get('/media/avatar/{user}', [ProfileController::class, 'serveAvatar'])->name('media.avatar');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/2fa/init', [ProfileController::class, 'initTwoFactor'])->name('profile.2fa.init');
    Route::post('/profile/2fa/cancel', [ProfileController::class, 'cancelTwoFactor'])->name('profile.2fa.cancel');
    Route::post('/profile/2fa/confirm', [ProfileController::class, 'confirmTwoFactor'])->name('profile.2fa.confirm');
    Route::post('/profile/2fa/disable', [ProfileController::class, 'disableTwoFactor'])->name('profile.2fa.disable');
    Route::post('/profile/2fa/email/init', [ProfileController::class, 'initEmailTwoFactor'])->name('profile.2fa.email.init');
    Route::post('/profile/2fa/email/cancel', [ProfileController::class, 'cancelEmailTwoFactor'])->name('profile.2fa.email.cancel');
    Route::post('/profile/2fa/email/confirm', [ProfileController::class, 'confirmEmailTwoFactor'])->name('profile.2fa.email.confirm');
    Route::post('/profile/2fa/email/disable', [ProfileController::class, 'disableEmailTwoFactor'])->name('profile.2fa.email.disable');
    Route::post('/profile/2fa/recovery-codes', [ProfileController::class, 'regenerateRecoveryCodes'])->name('profile.2fa.recovery');

    // 10. Role Manager & System Settings (Server Super Administrator Only)
    Route::middleware('role:super_admin')->group(function (): void {
        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::post('/roles/{role}/reset', [RoleController::class, 'resetDefaults'])->name('roles.reset');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

        Route::get('/email-settings', [EmailSettingsController::class, 'index'])->name('email-settings.index');
        Route::put('/email-settings', [EmailSettingsController::class, 'updateSettings'])->name('email-settings.update');
        Route::post('/email-settings/test', [EmailSettingsController::class, 'sendTest'])->name('email-settings.test');
        Route::post('/email-settings/smtp-profiles', [EmailSettingsController::class, 'storeSmtpProfile'])->name('email-settings.smtp-profiles.store');
        Route::put('/email-settings/smtp-profiles/{profileId}', [EmailSettingsController::class, 'updateSmtpProfile'])->name('email-settings.smtp-profiles.update');
        Route::post('/email-settings/smtp-profiles/{profileId}/default', [EmailSettingsController::class, 'setDefaultSmtpProfile'])->name('email-settings.smtp-profiles.default');
        Route::post('/email-settings/smtp-profiles/{profileId}/test', [EmailSettingsController::class, 'testSmtpProfile'])->name('email-settings.smtp-profiles.test');
        Route::delete('/email-settings/smtp-profiles/{profileId}', [EmailSettingsController::class, 'destroySmtpProfile'])->name('email-settings.smtp-profiles.destroy');
        Route::post('/email-settings/templates', [EmailSettingsController::class, 'storeTemplate'])->name('email-templates.store');
        Route::put('/email-settings/templates/{emailTemplate}', [EmailSettingsController::class, 'updateTemplate'])->name('email-templates.update');
        Route::post('/email-settings/templates/{emailTemplate}/reset', [EmailSettingsController::class, 'resetTemplate'])->name('email-templates.reset');
        Route::post('/email-settings/templates/{emailTemplate}/test', [EmailSettingsController::class, 'sendTemplateTest'])->name('email-templates.test');
        Route::delete('/email-settings/templates/{emailTemplate}', [EmailSettingsController::class, 'destroyTemplate'])->name('email-templates.destroy');

        Route::get('/settings', [SystemSettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SystemSettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/brand-asset', [SystemSettingsController::class, 'uploadBrandAsset'])->name('settings.brand-asset.upload');
        Route::delete('/settings/brand-asset/{slot}', [SystemSettingsController::class, 'deleteBrandAsset'])
            ->where('slot', 'icon|logo_light|logo_dark')
            ->name('settings.brand-asset.delete');
        Route::put('/settings/maintenance', [SystemSettingsController::class, 'updateMaintenance'])->name('settings.maintenance.update');
        Route::post('/settings/maintenance/rotate-bypass', [SystemSettingsController::class, 'rotateMaintenanceBypass'])->name('settings.maintenance.rotate-bypass');
        Route::get('/settings/maintenance/preview', [SystemSettingsController::class, 'previewMaintenance'])->name('settings.maintenance.preview');
        Route::post('/settings/mail/test', [SystemSettingsController::class, 'sendTestEmail'])->name('settings.mail.test');
        Route::post('/settings/prune-logs', [SystemSettingsController::class, 'pruneLogs'])->name('settings.prune-logs');
        Route::put('/settings/github', [SystemSettingsController::class, 'saveGitHubConfig'])->name('settings.github.save');
        Route::post('/settings/github/check', [SystemSettingsController::class, 'checkGitHubUpdate'])->name('settings.github.check');
        Route::post('/settings/github/update', [SystemSettingsController::class, 'runGitHubUpdate'])->name('settings.github.update');
        Route::post('/settings/github/rotate-webhook', [SystemSettingsController::class, 'rotateGitHubWebhookSecret'])->name('settings.github.rotate-webhook');
    });
});
