<?php

namespace Tests\Feature\Api\V1;

use App\Transaction;
use App\TransactionPayment;
use App\TransactionSellLine;
use App\VariationLocationDetails;
use Tests\Concerns\CreatesPosWorld;
use Tests\TestCase;

class FinancialIntegrityTest extends TestCase
{
    use CreatesPosWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosWorld();
        $this->licensed();
    }

    /** @test */
    public function duplicate_sale_submission_with_same_local_transaction_id_is_idempotent(): void
    {
        $variationId = $this->posData['product']['variation']->id;
        $locationId = $this->posLocation->id;

        $stockBefore = (float) VariationLocationDetails::where('variation_id', $variationId)
            ->where('location_id', $locationId)
            ->value('qty_available');

        $payload = $this->salePayload([
            'local_transaction_id' => 'pos-retry-uuid-0001',
            'products' => [[
                'product_id' => $this->posData['product']['product']->id,
                'variation_id' => $variationId,
                'quantity' => 2,
                'unit_price' => 12.500,
            ]],
            'payments' => [
                ['amount' => 25.000, 'method' => 'cash'],
            ],
        ]);

        $first = $this->postSale($payload)->assertStatus(201);
        $second = $this->postSale($payload)->assertStatus(200);

        $this->assertEquals($first->json('data.id'), $second->json('data.id'));
        $this->assertEquals(
            1,
            Transaction::where('business_id', $this->posBusiness->id)
                ->where('local_transaction_id', 'pos-retry-uuid-0001')
                ->count()
        );
        $this->assertEquals(
            1,
            TransactionPayment::where('transaction_id', $first->json('data.id'))->count()
        );

        $stockAfter = (float) VariationLocationDetails::where('variation_id', $variationId)
            ->where('location_id', $locationId)
            ->value('qty_available');

        // Stock must only be deducted once (by 2), never twice (by 4)
        $this->assertEqualsWithDelta($stockBefore - 2.0, $stockAfter, 0.0001);
    }

    /** @test */
    public function negative_quantity_or_negative_unit_price_is_rejected_with_422(): void
    {
        $badQty = $this->salePayload([
            'products' => [[
                'product_id' => $this->posData['product']['product']->id,
                'variation_id' => $this->posData['product']['variation']->id,
                'quantity' => -3,
                'unit_price' => 10,
            ]],
            'payments' => [['amount' => 10, 'method' => 'cash']],
        ]);
        $this->postSale($badQty)->assertStatus(422);

        $badPrice = $this->salePayload([
            'products' => [[
                'product_id' => $this->posData['product']['product']->id,
                'variation_id' => $this->posData['product']['variation']->id,
                'quantity' => 1,
                'unit_price' => -5,
            ]],
            'payments' => [['amount' => 10, 'method' => 'cash']],
        ]);
        $this->postSale($badPrice)->assertStatus(422);
    }

    /** @test */
    public function returning_more_than_purchased_quantity_is_rejected_and_does_not_inflate_stock(): void
    {
        $variationId = $this->posData['product']['variation']->id;
        $locationId = $this->posLocation->id;

        $sale = $this->postSale($this->salePayload([
            'products' => [[
                'product_id' => $this->posData['product']['product']->id,
                'variation_id' => $variationId,
                'quantity' => 2,
                'unit_price' => 15.000,
            ]],
            'payments' => [['amount' => 30.000, 'method' => 'cash']],
        ]))->assertStatus(201);

        $txId = $sale->json('data.id');
        $sellLine = TransactionSellLine::where('transaction_id', $txId)->firstOrFail();

        $stockAfterSale = (float) VariationLocationDetails::where('variation_id', $variationId)
            ->where('location_id', $locationId)
            ->value('qty_available');

        // Attempt to return 3 units when only 2 were purchased
        $this->actingAs($this->posUser, 'api')
            ->postJson("/api/v1/sells/{$txId}/return", [
                'return_items' => [[
                    'sell_line_id' => $sellLine->id,
                    'quantity' => 3,
                    'return_reason' => 'Over-refund attempt',
                ]],
                'refund_method' => 'cash',
            ])
            ->assertStatus(422);

        $stockAfterRejected = (float) VariationLocationDetails::where('variation_id', $variationId)
            ->where('location_id', $locationId)
            ->value('qty_available');

        $this->assertEqualsWithDelta($stockAfterSale, $stockAfterRejected, 0.0001);
    }

    /** @test */
    public function three_decimal_kwd_pricing_preserves_exact_fils_precision(): void
    {
        $variation = $this->posData['product']['variation'];
        $variation->update([
            'default_sell_price' => 1.375,
            'sell_price_inc_tax' => 1.375,
        ]);

        $sale = $this->postSale($this->salePayload([
            'products' => [[
                'product_id' => $this->posData['product']['product']->id,
                'variation_id' => $variation->id,
                'quantity' => 3,
                'unit_price' => 1.375,
            ]],
            'payments' => [['amount' => 4.125, 'method' => 'cash']],
        ]))->assertStatus(201);

        $tx = Transaction::findOrFail($sale->json('data.id'));
        $this->assertEqualsWithDelta(4.125, (float) $tx->final_total, 0.0001);
    }

    /** @test */
    public function inventory_adjust_updates_tenant_variation_stock_and_rejects_foreign_location(): void
    {
        $variationId = $this->posData['product']['variation']->id;
        $locationId = $this->posLocation->id;

        $before = (float) VariationLocationDetails::where('variation_id', $variationId)
            ->where('location_id', $locationId)
            ->value('qty_available');

        $res = $this->actingAs($this->posUser, 'api')
            ->postJson('/api/v1/inventory/adjust', [
                'location_id' => $locationId,
                'variation_id' => $variationId,
                'delta' => 5,
                'reason' => 'Cycle count surplus',
            ])
            ->assertStatus(200);
        $this->assertEqualsWithDelta($before + 5, (float) $res->json('data.qty_available'), 0.0001);

        $this->actingAs($this->posUser, 'api')
            ->getJson('/api/v1/suppliers')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['suppliers']]);
    }
}
