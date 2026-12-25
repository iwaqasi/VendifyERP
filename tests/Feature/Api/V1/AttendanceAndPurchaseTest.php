<?php

namespace Tests\Feature\Api\V1;

use App\Contact;
use App\VariationLocationDetails;
use Tests\Concerns\CreatesPosWorld;
use Tests\TestCase;

class AttendanceAndPurchaseTest extends TestCase
{
    use CreatesPosWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosWorld();
        $this->licensed();
    }

    /** @test */
    public function staff_can_clock_in_list_attendance_and_clock_out_via_api(): void
    {
        $clockIn = $this->actingAs($this->posUser, 'api')
            ->postJson('/api/v1/attendance/clock-in', [
                'clock_in_note' => 'Morning shift',
                'clock_in_location' => 'Main Branch',
            ])
            ->assertStatus(201);

        $attId = $clockIn->json('data.id');
        $this->assertNotNull($attId);

        $this->actingAs($this->posUser, 'api')
            ->getJson('/api/v1/attendance')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['records']]);

        $this->actingAs($this->posUser, 'api')
            ->postJson('/api/v1/attendance/clock-out', [
                'attendance_id' => $attId,
                'clock_out_note' => 'Shift complete',
            ])
            ->assertStatus(200);
    }

    /** @test */
    public function grn_purchase_receiving_creates_purchase_and_increments_stock(): void
    {
        $supplier = Contact::create([
            'business_id' => $this->posBusiness->id,
            'type' => 'supplier',
            'name' => 'Kuwait Wholesale Co',
            'created_by' => $this->posUser->id,
        ]);

        $variationId = $this->posData['product']['variation']->id;
        $locationId = $this->posLocation->id;

        $before = (float) VariationLocationDetails::where('variation_id', $variationId)
            ->where('location_id', $locationId)
            ->value('qty_available');

        $res = $this->actingAs($this->posUser, 'api')
            ->postJson('/api/v1/purchases', [
                'location_id' => $locationId,
                'contact_id' => $supplier->id,
                'ref_no' => 'GRN-TEST-001',
                'items' => [[
                    'variation_id' => $variationId,
                    'quantity' => 10,
                    'unit_cost' => 4.250,
                ]],
            ])
            ->assertStatus(201);

        $this->assertEqualsWithDelta(42.500, (float) $res->json('data.final_total'), 0.0001);

        $after = (float) VariationLocationDetails::where('variation_id', $variationId)
            ->where('location_id', $locationId)
            ->value('qty_available');

        $this->assertEqualsWithDelta($before + 10.0, $after, 0.0001);
    }
}
