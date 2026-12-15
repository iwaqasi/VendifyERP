<?php

namespace Tests\Feature\Api\V1;

use App\Business;
use App\BusinessLocation;
use App\InvoiceLayout;
use App\InvoiceScheme;
use App\Product;
use App\ProductVariation;
use App\Transaction;
use App\User;
use App\Variation;
use App\VariationLocationDetails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesPosWorld;
use Tests\TestCase;

class MultiTenantIsolationTest extends TestCase
{
    use CreatesPosWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosWorld();
    }

    /** @test */
    public function unlicensed_business_is_blocked_from_locations_and_audit_logs(): void
    {
        // Do NOT call $this->licensed() — verify pos.license protects these routes.
        $this->actingAsPosUser()->getJson('/api/v1/locations')->assertStatus(403);
        $this->actingAsPosUser()->getJson('/api/v1/locations/stock-summary')->assertStatus(403);
        $this->actingAsPosUser()->getJson('/api/v1/audit-logs')->assertStatus(403);
        $this->actingAsPosUser()->postJson('/api/v1/locations/transfer', [
            'from_location_id' => $this->posLocation->id,
            'to_location_id' => $this->posLocation->id + 1,
            'products' => [[
                'product_id' => $this->posData['product']['product']->id,
                'variation_id' => $this->posData['product']['variation']->id,
                'quantity' => 1,
            ]],
        ])->assertStatus(403);
    }

    /** @test */
    public function tenant_cannot_view_another_tenants_sale(): void
    {
        $this->licensed();
        $foreign = $this->createForeignTenantWorld();

        $foreignTx = Transaction::create([
            'business_id' => $foreign['business']->id,
            'location_id' => $foreign['location']->id,
            'type' => 'sell',
            'status' => 'final',
            'payment_status' => 'paid',
            'final_total' => 500,
            'total_before_tax' => 500,
            'transaction_date' => now(),
            'created_by' => $foreign['user']->id,
        ]);

        $this->actingAsPosUser()
            ->getJson('/api/v1/sells/'.$foreignTx->id)
            ->assertStatus(404);
    }

    /** @test */
    public function tenant_cannot_read_another_tenants_product_stock_by_location(): void
    {
        $this->licensed();
        $foreign = $this->createForeignTenantWorld();

        $response = $this->actingAsPosUser()
            ->getJson('/api/v1/locations/stock/'.$foreign['product']->id)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEmpty($response->json('data.stock'));
    }

    /** @test */
    public function tenant_cannot_transfer_stock_from_or_to_another_tenants_location(): void
    {
        $this->licensed();
        $foreign = $this->createForeignTenantWorld();

        $this->actingAsPosUser()
            ->postJson('/api/v1/locations/transfer', [
                'from_location_id' => $foreign['location']->id,
                'to_location_id' => $this->posLocation->id,
                'products' => [[
                    'product_id' => $this->posData['product']['product']->id,
                    'variation_id' => $this->posData['product']['variation']->id,
                    'quantity' => 5,
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Foreign stock must remain completely untouched.
        $foreignStock = VariationLocationDetails::where('variation_id', $foreign['variation']->id)
            ->where('location_id', $foreign['location']->id)
            ->value('qty_available');
        $this->assertEquals(50, (float) $foreignStock);
    }

    /** @test */
    public function tenant_locations_list_only_returns_own_locations(): void
    {
        $this->licensed();
        $foreign = $this->createForeignTenantWorld();

        $response = $this->actingAsPosUser()
            ->getJson('/api/v1/locations')
            ->assertOk()
            ->assertJsonPath('success', true);

        $ids = collect($response->json('data.locations'))->pluck('id')->all();
        $this->assertContains($this->posLocation->id, $ids);
        $this->assertNotContains($foreign['location']->id, $ids);
    }

    /**
     * Create an isolated second tenant (Tenant B) with its own user, business,
     * location, product, variation, and stock.
     */
    private function createForeignTenantWorld(): array
    {
        $user = User::create([
            'surname' => 'Foreign',
            'first_name' => 'Owner',
            'username' => 'foreign_'.uniqid(),
            'email' => uniqid().'@foreign.local',
            'password' => Hash::make('password'),
        ]);

        $business = Business::create([
            'name' => 'Foreign Biz '.uniqid(),
            'owner_id' => $user->id,
            'currency_id' => $this->posBusiness->currency_id,
            'stop_selling_before' => 0,
            'weighing_scale_setting' => '{}',
        ]);
        $user->update(['business_id' => $business->id]);

        $layout = InvoiceLayout::create([
            'name' => 'Foreign Default',
            'business_id' => $business->id,
            'is_default' => 1,
        ]);
        $scheme = InvoiceScheme::create([
            'name' => 'Foreign Default',
            'business_id' => $business->id,
            'scheme_type' => 'blank',
            'prefix' => 'FINV-',
            'is_default' => 1,
        ]);

        $location = BusinessLocation::create([
            'business_id' => $business->id,
            'name' => 'Foreign Branch',
            'city' => 'Other',
            'state' => 'OT',
            'country' => 'Otherland',
            'zip_code' => '99999',
            'invoice_layout_id' => $layout->id,
            'invoice_scheme_id' => $scheme->id,
        ]);

        $sku = 'FSKU-'.uniqid();
        $product = Product::create([
            'name' => 'Foreign Item',
            'business_id' => $business->id,
            'type' => 'single',
            'sku' => $sku,
            'tax_type' => 'exclusive',
            'enable_stock' => 1,
            'created_by' => $user->id,
        ]);

        $pv = ProductVariation::create([
            'name' => 'DUMMY',
            'product_id' => $product->id,
        ]);

        $variation = Variation::create([
            'name' => 'DUMMY',
            'product_id' => $product->id,
            'product_variation_id' => $pv->id,
            'sub_sku' => $sku,
            'default_purchase_price' => 20,
            'dpp_inc_tax' => 20,
            'profit_percent' => 50,
            'default_sell_price' => 40,
            'sell_price_inc_tax' => 40,
        ]);

        VariationLocationDetails::create([
            'product_id' => $product->id,
            'product_variation_id' => $pv->id,
            'variation_id' => $variation->id,
            'location_id' => $location->id,
            'qty_available' => 50,
        ]);

        return compact('user', 'business', 'location', 'product', 'variation');
    }
}
