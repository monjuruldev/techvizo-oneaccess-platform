<?php

use App\Http\Controllers\AccessRequestController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\IntegrationSettingsController;
use App\Http\Controllers\OneClickLoginController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SecurityAuditController;
use App\Http\Controllers\SystemSettingsController;
use App\Http\Controllers\WebsiteController;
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

// Guest Authentication Routes
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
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
    Route::redirect('/', '/dashboard');

    // 1. Centralised Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // 2. Client Websites & One-Click Login
    Route::get('/websites', [WebsiteController::class, 'index'])->name('websites.index');
    Route::post('/websites', [WebsiteController::class, 'store'])->middleware('role:super_admin,admin')->name('websites.store');
    Route::get('/websites/{website}', [WebsiteController::class, 'show'])->name('websites.show');
    Route::put('/websites/{website}', [WebsiteController::class, 'update'])->middleware('role:super_admin,admin')->name('websites.update');
    Route::put('/websites/{website}/default-wp-user', [WebsiteController::class, 'updateDefaultWpUser'])->middleware('role:super_admin,admin')->name('websites.default-wp-user');
    Route::delete('/websites/{website}', [WebsiteController::class, 'destroy'])->middleware('role:super_admin,admin')->name('websites.destroy');
    Route::post('/websites/{website}/verify', [WebsiteController::class, 'verify'])->middleware('role:super_admin,admin')->name('websites.verify');
    Route::post('/websites/{website}/health-check', [WebsiteController::class, 'healthCheck'])->middleware('role:super_admin,admin,project_manager')->name('websites.health');
    Route::post('/websites/{website}/disconnect', [WebsiteController::class, 'disconnect'])->middleware('role:super_admin,admin')->name('websites.disconnect');
    Route::post('/websites/{website}/regenerate-credentials', [WebsiteController::class, 'regenerateCredentials'])->middleware('role:super_admin,admin')->name('websites.regenerate');

    // One-Click WordPress Admin Login Handoff (POST to prevent CSRF / link prefetching)
    Route::post('/websites/{website}/login', [OneClickLoginController::class, 'launch'])
        ->middleware('throttle:sso-launch')
        ->name('websites.one-click-login');

    // 3. Employee Management (Admin / Super Admin)
    Route::middleware('role:super_admin,admin')->group(function (): void {
        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::post('/employees/{employee}/deactivate', [EmployeeController::class, 'deactivate'])->name('employees.deactivate');
        Route::post('/employees/{employee}/activate', [EmployeeController::class, 'activate'])->name('employees.activate');
        Route::post('/employees/{employee}/reset-2fa', [EmployeeController::class, 'resetTwoFactor'])->name('employees.reset-2fa');
    });

    // 4. Project Management (Super Admin, Admin, Project Manager)
    Route::middleware('role:super_admin,admin,project_manager')->group(function (): void {
        Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::post('/projects', [ProjectController::class, 'store'])->middleware('role:super_admin,admin')->name('projects.store');
        Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
        Route::put('/projects/{project}', [ProjectController::class, 'update'])->middleware('role:super_admin,admin')->name('projects.update');
        Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->middleware('role:super_admin,admin')->name('projects.destroy');
        Route::post('/projects/{project}/members', [ProjectController::class, 'syncMember'])->name('projects.members.sync');
        Route::delete('/projects/{project}/members/{employee}', [ProjectController::class, 'removeMember'])->name('projects.members.remove');
    });

    // 5. Website Access Permissions (Super Admin, Admin, Project Manager)
    Route::middleware('role:super_admin,admin,project_manager')->group(function (): void {
        Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
        Route::post('/permissions', [PermissionController::class, 'store'])->name('permissions.store');
        Route::post('/permissions/{permission}/revoke', [PermissionController::class, 'revoke'])->name('permissions.revoke');
    });

    // 5b. Website Access Requests (Non-access users request access; Admins & PMs approve/reject)
    Route::get('/access-requests', [AccessRequestController::class, 'index'])->name('access-requests.index');
    Route::post('/access-requests', [AccessRequestController::class, 'store'])->name('access-requests.store');
    Route::post('/access-requests/{accessRequest}/cancel', [AccessRequestController::class, 'cancel'])->name('access-requests.cancel');
    Route::middleware('role:super_admin,admin,project_manager')->group(function (): void {
        Route::post('/access-requests/{accessRequest}/approve', [AccessRequestController::class, 'approve'])->name('access-requests.approve');
        Route::post('/access-requests/{accessRequest}/reject', [AccessRequestController::class, 'reject'])->name('access-requests.reject');
    });

    // 6. Activity Logs (with Sorting, WordPress Logs Filter, CSV Export & Admin Bulk Delete)
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('/activity-logs/export', [ActivityLogController::class, 'export'])
        ->middleware('role:super_admin,admin,project_manager')
        ->name('activity-logs.export');
    Route::delete('/activity-logs/bulk', [ActivityLogController::class, 'bulkDestroy'])
        ->middleware('role:super_admin,admin')
        ->name('activity-logs.bulk-destroy');

    // 7. Security & Audit (Admin / Super Admin)
    Route::middleware('role:super_admin,admin')->group(function (): void {
        Route::get('/security-audit', [SecurityAuditController::class, 'index'])->name('security-audit.index');
        Route::post('/security-audit/revocations/{task}/retry', [SecurityAuditController::class, 'retryRevocation'])->name('security-audit.revocations.retry');
        Route::delete('/security-audit/sessions/{sessionId}', [SecurityAuditController::class, 'terminateSession'])->name('security-audit.sessions.terminate');
    });

    // 8. Integration Settings & Plugin Update Releases (Admin / Super Admin)
    Route::middleware('role:super_admin,admin')->group(function (): void {
        Route::get('/integrations', [IntegrationSettingsController::class, 'index'])->name('integrations.index');
        Route::put('/integrations', [IntegrationSettingsController::class, 'update'])->name('integrations.update');
        Route::get('/integrations/plugin/download', [IntegrationSettingsController::class, 'downloadPlugin'])->name('integrations.plugin.download');
        Route::post('/integrations/releases', [IntegrationSettingsController::class, 'storeRelease'])->name('integrations.releases.store');
        Route::post('/integrations/releases/{release}/activate', [IntegrationSettingsController::class, 'activateRelease'])->name('integrations.releases.activate');
        Route::get('/integrations/releases/{release}/download', [IntegrationSettingsController::class, 'downloadRelease'])->name('integrations.releases.download');
        Route::delete('/integrations/releases/{release}', [IntegrationSettingsController::class, 'destroyRelease'])->name('integrations.releases.destroy');
        Route::post('/integrations/registration-key/rotate', [IntegrationSettingsController::class, 'rotateRegistrationKey'])->name('integrations.registration-key.rotate');
    });

    // 9. My Profile & Personal 2FA
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');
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

    // 10. System Settings & Platform GitHub Updates (Super Administrator Only)
    Route::middleware('role:super_admin')->group(function (): void {
        Route::get('/settings', [SystemSettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SystemSettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/mail/test', [SystemSettingsController::class, 'sendTestEmail'])->name('settings.mail.test');
        Route::post('/settings/prune-logs', [SystemSettingsController::class, 'pruneLogs'])->name('settings.prune-logs');
        Route::put('/settings/github', [SystemSettingsController::class, 'saveGitHubConfig'])->name('settings.github.save');
        Route::post('/settings/github/check', [SystemSettingsController::class, 'checkGitHubUpdate'])->name('settings.github.check');
        Route::post('/settings/github/update', [SystemSettingsController::class, 'runGitHubUpdate'])->name('settings.github.update');
        Route::post('/settings/github/unlock', [SystemSettingsController::class, 'unlockGitHubUpdater'])->name('settings.github.unlock');
        Route::post('/settings/github/rotate-webhook', [SystemSettingsController::class, 'rotateGitHubWebhookSecret'])->name('settings.github.rotate-webhook');
    });
});
