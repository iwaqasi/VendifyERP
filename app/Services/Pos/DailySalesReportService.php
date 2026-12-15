<?php

namespace App\Services\Pos;

use App\Transaction;
use App\TransactionPayment;

class DailySalesReportService
{
    public function summarize(int $businessId, string $date, ?int $locationId = null): array
    {
        $query = Transaction::where('business_id', $businessId)
            ->where('type', 'sell')
            ->where('status', 'final')
            ->whereDate('transaction_date', $date);

        if ($locationId) {
            $query->where('location_id', $locationId);
        }

        $totalSales = (float) (clone $query)->sum('final_total');
        $totalTax = (float) (clone $query)->sum('tax_amount');
        $totalDiscount = (float) (clone $query)->sum('discount_amount');
        $transactionCount = (clone $query)->count();

        $payments = TransactionPayment::where('business_id', $businessId)
            ->whereDate('paid_on', $date)
            ->selectRaw('method, SUM(amount) as total')
            ->groupBy('method')
            ->get();

        return [
            'date' => $date,
            'total_sales' => $totalSales,
            'total_tax' => $totalTax,
            'total_discount' => $totalDiscount,
            'transaction_count' => $transactionCount,
            'average_sale' => $transactionCount > 0 ? $totalSales / $transactionCount : 0,
            'payment_breakdown' => $payments,
        ];
    }
}
