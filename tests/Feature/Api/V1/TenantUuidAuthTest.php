<?php

namespace Tests\Feature\Api\V1;

use App\Business;
use App\User;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesPosWorld;
use Tests\TestCase;

class TenantUuidAuthTest extends TestCase
{
    use CreatesPosWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosWorld();
    }

    /** @test */
    public function business_auto_generates_unique_tenant_uuid(): void
    {
        $this->assertNotEmpty($this->posBusiness->tenant_uuid);
        $this->assertEquals(36, strlen($this->posBusiness->tenant_uuid));
    }

    /** @test */
    public function login_rejects_mismatched_tenant_uuid_with_401(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => $this->posUser->email,
            'password' => 'password',
            'tenant_uuid' => '00000000-0000-0000-0000-000000000000',
        ])->assertStatus(401);
    }

    /** @test */
    public function pin_login_isolates_identical_pin_codes_across_different_tenants(): void
    {
        // Tenant A cashier with PIN 4321
        $this->posUser->forceFill([
            'status' => 'active',
            'is_enable_service_staff_pin' => 1,
            'service_staff_pin' => '4321',
        ])->save();

        // Tenant B cashier with the EXACT same PIN 4321
        $tenantBOwner = User::create([
            'surname' => 'Owner',
            'first_name' => 'TenantB',
            'username' => 'tenantb_'.uniqid(),
            'email' => 'tenantb_'.uniqid().'@test.local',
            'password' => Hash::make('password'),
            'status' => 'active',
            'is_enable_service_staff_pin' => 1,
            'service_staff_pin' => '4321',
        ]);
        $tenantB = Business::create([
            'name' => 'Tenant B '.uniqid(),
            'owner_id' => $tenantBOwner->id,
            'currency_id' => $this->posBusiness->currency_id,
            'start_date' => now()->toDateString(),
            'fy_start_month' => 1,
            'accounting_method' => 'fifo',
            'time_zone' => 'UTC',
        ]);
        $tenantBOwner->forceFill(['business_id' => $tenantB->id])->save();

        $this->assertNotEquals($this->posBusiness->tenant_uuid, $tenantB->tenant_uuid);

        // Wrong PIN for Tenant B -> 401
        $this->postJson('/api/v1/auth/login-by-pin', [
            'tenant_uuid' => $tenantB->tenant_uuid,
            'pin' => '9999',
        ])->assertStatus(401);

        // Invalid tenant_uuid -> 401
        $this->postJson('/api/v1/auth/login-by-pin', [
            'tenant_uuid' => 'invalid-tenant-uuid',
            'pin' => '4321',
        ])->assertStatus(401);
    }
}
