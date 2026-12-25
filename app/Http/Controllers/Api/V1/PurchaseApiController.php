<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GRN / Purchase Receiving API for Vendify Retail OS.
 * Writes directly into UltimatePOS's canonical `transactions` (type=purchase),
 * `purchase_lines`, and increments `variation_location_details.qty_available`.
 */
class PurchaseApiController extends BaseApiController
{
    /**
     * POST /api/v1/purchases
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'location_id' => 'required|integer',
            'contact_id' => 'required|integer',
            'ref_no' => 'nullable|string|max:191',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.variation_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_cost' => 'required|numeric|min:0',
        ]);

        $businessId = $this->getBusinessId($request);
        $userId = $request->user()->id;
        $locationId = (int) $request->input('location_id');
        $contactId = (int) $request->input('contact_id');

        $locationOwned = DB::table('business_locations')
            ->where('id', $locationId)
            ->where('business_id', $businessId)
            ->exists();
        if (! $locationOwned) {
            return $this->errorResponse('Location not found for this business.', 422);
        }

        $supplierOwned = DB::table('contacts')
            ->where('id', $contactId)
            ->where('business_id', $businessId)
            ->exists();
        if (! $supplierOwned) {
            return $this->errorResponse('Supplier not found for this business.', 422);
        }

        $items = $request->input('items');
        $variationIds = array_unique(array_map(fn ($i) => (int) $i['variation_id'], $items));
        $variations = DB::table('variations')
            ->join('products', 'variations.product_id', '=', 'products.id')
            ->where('products.business_id', $businessId)
            ->whereIn('variations.id', $variationIds)
            ->get(['variations.id', 'variations.product_id', 'variations.product_variation_id'])
            ->keyBy('id');

        if ($variations->count() !== count($variationIds)) {
            return $this->errorResponse('One or more variations do not belong to this business.', 422);
        }

        $result = DB::transaction(function () use ($businessId, $userId, $locationId, $contactId, $request, $items, $variations) {
            $now = now();
            $total = 0.0;
            foreach ($items as $item) {
                $total = round($total + ((float) $item['quantity'] * (float) $item['unit_cost']), 4);
            }

            $refNo = $request->input('ref_no') ?: ('GRN-' . $now->format('YmdHis'));
            $txId = DB::table('transactions')->insertGetId([
                'business_id' => $businessId,
                'location_id' => $locationId,
                'contact_id' => $contactId,
                'type' => 'purchase',
                'status' => 'received',
                'payment_status' => 'due',
                'ref_no' => $refNo,
                'transaction_date' => $now,
                'total_before_tax' => $total,
                'tax_amount' => 0,
                'discount_amount' => 0,
                'final_total' => $total,
                'additional_notes' => $request->input('notes'),
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($items as $item) {
                $var = $variations[(int) $item['variation_id']];
                $qty = round((float) $item['quantity'], 4);
                $unitCost = round((float) $item['unit_cost'], 4);

                DB::table('purchase_lines')->insert([
                    'transaction_id' => $txId,
                    'product_id' => $var->product_id,
                    'variation_id' => $var->id,
                    'quantity' => $qty,
                    'pp_without_discount' => $unitCost,
                    'purchase_price' => $unitCost,
                    'purchase_price_inc_tax' => $unitCost,
                    'item_tax' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $vld = DB::table('variation_location_details')
                    ->where('variation_id', $var->id)
                    ->where('location_id', $locationId)
                    ->lockForUpdate()
                    ->first();

                if ($vld) {
                    DB::table('variation_location_details')
                        ->where('id', $vld->id)
                        ->update([
                            'qty_available' => round((float) $vld->qty_available + $qty, 4),
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('variation_location_details')->insert([
                        'product_id' => $var->product_id,
                        'product_variation_id' => $var->product_variation_id,
                        'variation_id' => $var->id,
                        'location_id' => $locationId,
                        'qty_available' => $qty,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            return [
                'transaction_id' => $txId,
                'ref_no' => $refNo,
                'final_total' => $total,
                'lines_count' => count($items),
            ];
        });

        return $this->successResponse($result, 'Purchase GRN recorded and stock updated', 201);
    }
}
