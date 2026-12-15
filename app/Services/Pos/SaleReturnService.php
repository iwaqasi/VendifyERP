<?php

namespace App\Services\Pos;

use App\Product;
use App\Transaction;
use App\TransactionPayment;
use App\TransactionSellLine;
use App\VariationLocationDetails;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleReturnService
{
    /**
     * Process a partial or full sale return (and optional exchange) inside a DB transaction.
     *
     * @throws InvalidArgumentException when a sell line is missing or return quantity exceeds returnable amount.
     */
    public function processReturn(Transaction $transaction, int $businessId, int $userId, array $payload): array
    {
        $totalReturnAmount = 0.0;
        $returnLines = [];

        return DB::transaction(function () use ($transaction, $businessId, $userId, $payload, &$totalReturnAmount, &$returnLines) {
            foreach ($payload['return_items'] as $item) {
                $sellLine = TransactionSellLine::where('transaction_id', $transaction->id)
                    ->where('id', $item['sell_line_id'])
                    ->first();

                if (! $sellLine) {
                    throw new InvalidArgumentException('Sell line not found: ' . $item['sell_line_id']);
                }

                $returnable = (float) $sellLine->quantity - (float) ($sellLine->quantity_returned ?? 0);
                if ((float) $item['quantity'] > $returnable) {
                    throw new InvalidArgumentException('Cannot return more than purchased. Returnable: ' . $returnable);
                }

                $lineReturnAmount = (float) $item['quantity'] * (float) $sellLine->unit_price;
                $totalReturnAmount += $lineReturnAmount;

                $sellLine->quantity_returned = (float) ($sellLine->quantity_returned ?? 0) + (float) $item['quantity'];
                $sellLine->save();

                // Restore inventory if stock management is enabled on this product
                $product = Product::find($sellLine->product_id);
                if ($product && $product->enable_stock) {
                    VariationLocationDetails::where('variation_id', $sellLine->variation_id)
                        ->where('location_id', $transaction->location_id)
                        ->increment('qty_available', $item['quantity']);
                }

                $returnLines[] = [
                    'sell_line_id' => $sellLine->id,
                    'product_id' => $sellLine->product_id,
                    'variation_id' => $sellLine->variation_id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $sellLine->unit_price,
                    'line_total' => $lineReturnAmount,
                    'reason' => $item['return_reason'] ?? null,
                ];
            }

            $refundMethod = $payload['refund_method'] ?? 'cash';

            TransactionPayment::create([
                'transaction_id' => $transaction->id,
                'business_id' => $businessId,
                'method' => $refundMethod,
                'amount' => -$totalReturnAmount,
                'is_return' => 1,
                'paid_on' => now(),
                'created_by' => $userId,
            ]);

            $exchangeSaleId = null;
            if (! empty($payload['exchange_product_id']) && ! empty($payload['exchange_variation_id']) && ! empty($payload['exchange_quantity'])) {
                $exchangeUnitPrice = (float) ($payload['exchange_unit_price'] ?? 0);
                $exchangeFinal = (float) $payload['exchange_quantity'] * $exchangeUnitPrice;

                $exchangeSaleId = DB::table('transactions')->insertGetId([
                    'business_id' => $businessId,
                    'location_id' => $transaction->location_id,
                    'contact_id' => $transaction->contact_id,
                    'type' => 'sell',
                    'status' => 'final',
                    'total_before_tax' => $exchangeFinal,
                    'tax_amount' => 0,
                    'discount_amount' => 0,
                    'final_total' => $exchangeFinal,
                    'payment_status' => 'due',
                    'invoice_no' => 'RET-' . time(),
                    'transaction_date' => now(),
                    'created_by' => $userId,
                ]);

                $exchangeDiff = $totalReturnAmount - $exchangeFinal;
                if ($exchangeDiff < 0) {
                    TransactionPayment::create([
                        'transaction_id' => $exchangeSaleId,
                        'business_id' => $businessId,
                        'method' => 'cash',
                        'amount' => abs($exchangeDiff),
                        'paid_on' => now(),
                        'created_by' => $userId,
                    ]);
                }
            }

            return [
                'return_amount' => $totalReturnAmount,
                'refund_method' => $refundMethod,
                'return_lines' => $returnLines,
                'exchange_sale_id' => $exchangeSaleId,
            ];
        });
    }
}
