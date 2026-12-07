<?php

namespace Tests\Feature\Phase1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class PlatformSuperAdminTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_platform_super_admin_lifecycle_licensing_and_secret_masking(): void
    {
        $this->makeUser(null, 'platform_admin', 'super@hms-platform.test');
        $hospitalTenant = $this->makeTenant('HOSP1');
        $this->makeUser($hospitalTenant, 'hospital_admin', 'admin@hosp1.test');

        $platformToken = $this->loginToken('super@hms-platform.test', null);
        $hospitalToken = $this->loginToken('admin@hosp1.test', 'HOSP1');

        // Hospital Admin cannot access Platform Super Admin routes
        $this->asToken($hospitalToken)->getJson('/api/v1/platform/tenants')->assertForbidden();

        // Platform Admin cannot access hospital operational routes (no hospital.* permissions)
        $this->asToken($platformToken)->getJson('/api/v1/hospital/dashboard')->assertForbidden();
        $this->asToken($platformToken)->getJson('/api/v1/branches')->assertForbidden();

        // Create plan
        $planId = $this->asToken($platformToken)->postJson('/api/v1/platform/plans', [
            'code' => 'pro_test',
            'name' => 'Pro Test Plan',
            'monthly_price' => '499.00',
            'annual_price' => '4990.00',
            'currency' => 'USD',
            'max_branches' => 5,
            'max_users' => 100,
            'storage_quota_mb' => 50000,
            'included_modules' => ['hospital_admin', 'patients', 'audit'],
        ])->assertCreated()->json('data.id');

        // Onboard hospital -> pending -> approve -> suspend -> reactivate
        $newTenantId = $this->asToken($platformToken)->postJson('/api/v1/platform/tenants', [
            'code' => 'NEWMED',
            'name' => 'NewMed Clinic',
            'contact_email' => 'contact@newmed.test',
            'timezone' => 'UTC',
            'currency' => 'USD',
            'subscription_plan_id' => $planId,
            'admin_name' => 'Alice Admin',
            'admin_email' => 'alice@newmed.test',
            'admin_password' => 'StrongPass#2026!',
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        // Pending tenant cannot log in yet
        $this->postJson('/api/v1/auth/login', [
            'tenant_code' => 'NEWMED',
            'email' => 'alice@newmed.test',
            'password' => 'StrongPass#2026!',
        ])->assertUnprocessable();

        $this->asToken($platformToken)->postJson("/api/v1/platform/tenants/{$newTenantId}/approve", ['status' => 'active'])
            ->assertOk()->assertJsonPath('data.status', 'active');

        $aliceToken = $this->postJson('/api/v1/auth/login', [
            'tenant_code' => 'NEWMED',
            'email' => 'alice@newmed.test',
            'password' => 'StrongPass#2026!',
        ])->assertOk()->json('data.token');

        // Suspending tenant revokes active tokens
        $this->asToken($platformToken)->postJson("/api/v1/platform/tenants/{$newTenantId}/suspend", [
            'reason' => 'Compliance verification pause',
        ])->assertOk()->assertJsonPath('data.status', 'suspended');

        $this->asToken($aliceToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->asToken($platformToken)->postJson("/api/v1/platform/tenants/{$newTenantId}/reactivate")
            ->assertOk()->assertJsonPath('data.status', 'active');

        // Module licensing
        $this->asToken($platformToken)->putJson("/api/v1/platform/tenants/{$newTenantId}/modules", [
            'modules' => [['module_code' => 'pharmacy', 'is_enabled' => true]],
        ])->assertOk();

        // Provider config encrypts secret & masks response
        $provRes = $this->asToken($platformToken)->postJson('/api/v1/platform/providers', [
            'category' => 'email',
            'driver' => 'postmark',
            'name' => 'Postmark Prod',
            'secret' => 'pm-secret-99887766',
        ])->assertCreated();

        $provRes->assertJsonPath('data.has_credentials', true);
        $provRes->assertJsonPath('data.masked_hint', '••••7766');
        $this->assertStringNotContainsString('pm-secret-99887766', $provRes->getContent());
        $rawEncrypted = DB::table('provider_configs')->where('id', $provRes->json('data.id'))->value('credentials_encrypted');
        $this->assertNotSame('pm-secret-99887766', $rawEncrypted);

        // Announcements & Maintenance mode
        $this->asToken($platformToken)->postJson('/api/v1/platform/announcements', [
            'title' => 'Maintenance Notice',
            'body' => 'Scheduled patch window',
            'severity' => 'info',
        ])->assertCreated();

        $this->asToken($platformToken)->patchJson('/api/v1/platform/settings/maintenance', [
            'enabled' => true,
            'message' => 'Planned maintenance',
        ])->assertOk()->assertJsonPath('data.enabled', true);

        // Platform dashboard
        $this->asToken($platformToken)->getJson('/api/v1/platform/dashboard')
            ->assertOk()
            ->assertJsonPath('data.health.maintenance_mode', true);
    }
}
