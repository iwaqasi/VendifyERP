<?php

namespace Tests\Feature\Api\V1;

use App\Transaction;
use App\TransactionPayment;
use App\TransactionSellLine;
use App\VariationLocationDetails;
use Tests\Concerns\CreatesPosWorld;
use Tests\TestCase;

class PosFinancialAndShiftTest extends TestCase
{
    use CreatesPosWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosWorld();
        $this->licensed();
    }

    /** @test */
    public function split_payment_sale_records_all_payment_lines_and_marks_paid(): void
    {
        $payload = $this->salePayload([
            'products' => [[
                'product_id' => $this->posData['product']['product']->id,
                'variation_id' => $this->posData['product']['variation']->id,
                'quantity' => 3,
                'unit_price' => 100,
            ]],
            'payments' => [
                ['amount' => 120, 'method' => 'cash'],
                ['amount' => 180, 'method' => 'card'],
            ],
        ]);

        $response = $this->postSale($payload)->assertStatus(201);
        $txId = $response->json('data.id');

        $tx = Transaction::findOrFail($txId);
        $this->assertEquals(300, (float) $tx->final_total);
        $this->assertEquals('paid', $tx->payment_status);

        $payments = TransactionPayment::where('transaction_id', $txId)->get();
        $this->assertCount(2, $payments);
        $this->assertEquals(300, (float) $payments->sum('amount'));
    }

    /** @test */
    public function partial_return_restores_stock_and_blocks_over_returning(): void
    {
        // Initial stock = 100. Sell 4 => stock = 96.
        $sale = $this->postSale($this->salePayload([
            'products' => [[
                'product_id' => $this->posData['product']['product']->id,
                'variation_id' => $this->posData['product']['variation']->id,
                'quantity' => 4,
            ]],
            'payments' => [['amount' => 400, 'method' => 'cash']],
        ]))->assertStatus(201);

        $txId = $sale->json('data.id');
        $sellLine = TransactionSellLine::where('transaction_id', $txId)->firstOrFail();

        // Return 2 items => stock becomes 98.
        $this->actingAsPosUser()
            ->postJson("/api/v1/sells/{$txId}/return", [
                'return_items' => [[
                    'sell_line_id' => $sellLine->id,
                    'quantity' => 2,
                    'return_reason' => 'Defective unit',
                ]],
                'refund_method' => 'cash',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEquals(2, (float) $sellLine->fresh()->quantity_returned);

        $stock = VariationLocationDetails::where('variation_id', $this->posData['product']['variation']->id)
            ->where('location_id', $this->posLocation->id)
            ->value('qty_available');
        $this->assertEquals(98, (float) $stock);

        // Attempting to return 3 more (only 2 remain) must be rejected.
        $this->actingAsPosUser()
            ->postJson("/api/v1/sells/{$txId}/return", [
                'return_items' => [[
                    'sell_line_id' => $sellLine->id,
                    'quantity' => 3,
                ]],
                'refund_method' => 'cash',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    /** @test */
    public function shift_lifecycle_calculates_expected_cash_and_variance(): void
    {
        // Open shift with 50 opening cash.
        $open = $this->actingAsPosUser()
            ->postJson('/api/v1/shifts/open', [
                'location_id' => $this->posLocation->id,
                'opening_cash' => 50,
                'opening_notes' => 'Morning shift',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $shiftId = $open->json('data.shift_id');
        $this->assertNotNull($shiftId);

        // Opening a second shift while one is open must fail.
        $this->actingAsPosUser()
            ->postJson('/api/v1/shifts/open', [
                'location_id' => $this->posLocation->id,
                'opening_cash' => 25,
            ])
            ->assertStatus(400);

        // Make a 200 cash sale during the shift.
        $this->postSale($this->salePayload())->assertStatus(201);

        // Current shift should report the open shift and live totals.
        $this->actingAsPosUser()
            ->getJson('/api/v1/shifts/current?location_id='.$this->posLocation->id)
            ->assertOk()
            ->assertJsonPath('data.shift.id', $shiftId);

        // Close shift with counted_cash = 245 (expected = 50 + 200 = 250, diff = -5).
        $close = $this->actingAsPosUser()
            ->postJson('/api/v1/shifts/close', [
                'counted_cash' => 245,
                'closing_notes' => 'Short by 5',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEquals(250, (float) $close->json('data.expected_cash'));
        $this->assertEquals(245, (float) $close->json('data.counted_cash'));
    }
}
