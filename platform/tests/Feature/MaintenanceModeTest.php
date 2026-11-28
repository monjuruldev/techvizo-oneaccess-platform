<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MaintenanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin',
            'email' => 'superadmin@maintenance.test',
            'password' => 'SuperSecret#2026',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);
    }

    private function createRegularAdmin(): User
    {
        return User::query()->create([
            'name' => 'Regular Admin',
            'email' => 'admin@maintenance.test',
            'password' => 'SecretPass#2026',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_non_super_admin_cannot_manage_or_preview_maintenance_mode(): void
    {
        $admin = $this->createRegularAdmin();

        $this->actingAs($admin)
            ->put('/settings/maintenance', [
                'maintenance_mode' => 'always',
                'maintenance_timezone' => 'UTC',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->get('/settings/maintenance/preview')
            ->assertForbidden();

        $this->actingAs($admin)
            ->post('/settings/maintenance/rotate-bypass')
            ->assertForbidden();
    }

    public function test_specific_date_maintenance_serves_503_with_countdown_and_allows_super_admin_and_exempt_routes(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $nowUtc = CarbonImmutable::now('UTC');
        // Ensure start < end stays within the same UTC calendar day even near midnight
        if ($nowUtc->hour === 0 && $nowUtc->minute < 15) {
            CarbonImmutable::setTestNow($nowUtc->setTime(10, 0));
            $nowUtc = CarbonImmutable::now('UTC');
        } elseif ($nowUtc->hour === 23 && $nowUtc->minute > 40) {
            CarbonImmutable::setTestNow($nowUtc->setTime(10, 0));
            $nowUtc = CarbonImmutable::now('UTC');
        }

        $dateStr = $nowUtc->format('Y-m-d');
        $startTime = $nowUtc->subMinutes(10)->format('H:i');
        $endTime = $nowUtc->addMinutes(15)->format('H:i');

        $this->actingAs($superAdmin)
            ->put('/settings/maintenance', [
                'maintenance_mode' => MaintenanceService::MODE_SPECIFIC_DATE,
                'maintenance_timezone' => 'UTC',
                'maintenance_specific_date' => $dateStr,
                'maintenance_specific_start_time' => $startTime,
                'maintenance_specific_end_time' => $endTime,
                'maintenance_title' => 'Database Schema Upgrade',
                'maintenance_message' => 'Upgrading multi-tenant portal.',
                'maintenance_allow_super_admin' => true,
                'maintenance_show_countdown' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Super Admin can still access authenticated settings & dashboard
        $this->actingAs($superAdmin)
            ->get('/settings')
            ->assertOk();

        // Switch out of authenticated session to test normal public visitors
        $this->post('/logout')->assertRedirect();

        $guestResponse = $this->get('/login');
        $guestResponse->assertStatus(503)
            ->assertHeader('Retry-After')
            ->assertSee('Database Schema Upgrade')
            ->assertSee('Upgrading multi-tenant portal.')
            ->assertSee('id="countdown-widget"', false)
            ->assertSee('cd-days', false)
            ->assertSee('cd-seconds', false);

        // JSON API clients receive 503 JSON error payload
        $this->getJson('/login')
            ->assertStatus(503)
            ->assertJsonPath('maintenance.title', 'Database Schema Upgrade');

        // Inertia XHR requests receive 409 Location redirect so SPA transitions show full 503 page
        $this->get('/login', ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');

        // Laravel health route stays alive
        $this->get('/up')->assertOk();

        CarbonImmutable::setTestNow();
    }

    public function test_date_range_maintenance_validates_bounds_and_evaluates_before_during_and_after(): void
    {
        $superAdmin = $this->createSuperAdmin();

        // Invalid range (end <= start) must be rejected
        $this->actingAs($superAdmin)
            ->put('/settings/maintenance', [
                'maintenance_mode' => MaintenanceService::MODE_DATE_RANGE,
                'maintenance_timezone' => 'Asia/Dhaka',
                'maintenance_range_start' => '2026-12-10T03:00',
                'maintenance_range_end' => '2026-12-10T02:00',
            ])
            ->assertSessionHasErrors('maintenance_range_end');

        // Valid cross-day range in Asia/Dhaka (+06:00)
        $this->actingAs($superAdmin)
            ->put('/settings/maintenance', [
                'maintenance_mode' => MaintenanceService::MODE_DATE_RANGE,
                'maintenance_timezone' => 'Asia/Dhaka',
                'maintenance_range_start' => '2026-12-10T22:00',
                'maintenance_range_end' => '2026-12-11T02:30',
                'maintenance_title' => 'Overnight Release Window',
                'maintenance_message' => 'Deploying platform release.',
                'maintenance_allow_super_admin' => true,
                'maintenance_show_countdown' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $service = app(MaintenanceService::class);

        // Before start (21:00 Dhaka = 15:00 UTC on Dec 10)
        $before = $service->evaluate(CarbonImmutable::parse('2026-12-10 21:00:00', 'Asia/Dhaka'));
        $this->assertSame('scheduled', $before['status']);
        $this->assertFalse($before['is_active']);

        // Inside range (00:30 Dhaka on Dec 11 -> 2 hours remaining)
        $inside = $service->evaluate(CarbonImmutable::parse('2026-12-11 00:30:00', 'Asia/Dhaka'));
        $this->assertSame('active', $inside['status']);
        $this->assertTrue($inside['is_active']);
        $this->assertSame(7200, $inside['remaining_seconds']);

        // After end (03:00 Dhaka on Dec 11)
        $after = $service->evaluate(CarbonImmutable::parse('2026-12-11 03:00:00', 'Asia/Dhaka'));
        $this->assertSame('completed', $after['status']);
        $this->assertFalse($after['is_active']);
        $this->assertSame(0, $after['remaining_seconds']);
    }

    public function test_emergency_bypass_link_grants_access_and_rotation_invalidates_previous_token(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->put('/settings/maintenance', [
                'maintenance_mode' => MaintenanceService::MODE_ALWAYS,
                'maintenance_timezone' => 'UTC',
                'maintenance_manual_until' => CarbonImmutable::now('UTC')->addHours(3)->format('Y-m-d\TH:i'),
                'maintenance_title' => 'Emergency Maintenance',
                'maintenance_message' => 'Strict lockdown.',
                'maintenance_allow_super_admin' => false,
                'maintenance_show_countdown' => true,
            ])
            ->assertRedirect();

        $config = app(MaintenanceService::class)->configForUi();
        $bypassPath = parse_url($config['bypass_url'], PHP_URL_PATH);
        $this->assertNotEmpty($bypassPath);

        // Even Super Admin is blocked when allow_super_admin = false
        $this->actingAs($superAdmin)->get('/dashboard')->assertStatus(503);

        // Activating the emergency bypass URL restores portal access in that session
        $this->actingAs($superAdmin)
            ->get($bypassPath)
            ->assertRedirect(route('dashboard'));

        $this->actingAs($superAdmin)->get('/dashboard')->assertOk();

        // Visiting Settings preview returns 200 OK with countdown
        $this->actingAs($superAdmin)
            ->get('/settings/maintenance/preview')
            ->assertOk()
            ->assertSee('Preview Mode')
            ->assertSee('id="countdown-widget"', false);

        // Rotating the bypass token invalidates old link
        $this->actingAs($superAdmin)
            ->post('/settings/maintenance/rotate-bypass')
            ->assertRedirect();

        $this->get($bypassPath)->assertForbidden();
    }
}
