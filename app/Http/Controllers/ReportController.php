<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\TransactionItem;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $defaultTo = now()->toDateString();
        $defaultFrom = now()->subDays(6)->toDateString();

        $dateFrom = (string) $request->query('date_from', $defaultFrom);
        $dateTo = (string) $request->query('date_to', $defaultTo);

        try {
            $start = Carbon::parse($dateFrom)->startOfDay();
            $end = Carbon::parse($dateTo)->endOfDay();
        } catch (\Throwable) {
            $start = Carbon::parse($defaultFrom)->startOfDay();
            $end = Carbon::parse($defaultTo)->endOfDay();
            $dateFrom = $defaultFrom;
            $dateTo = $defaultTo;
        }

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            $dateFrom = $start->toDateString();
            $dateTo = $end->toDateString();
        }

        $daysSpan = max(1, $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $prevEnd = $start->copy()->subSecond();
        $prevStart = $prevEnd->copy()->subDays($daysSpan - 1)->startOfDay();

        $currentSummary = $this->summarizePeriod($start, $end);
        $prevSummary = $this->summarizePeriod($prevStart, $prevEnd);

        // Deret harian untuk grafik area Chart.js
        $dailyRows = Transaction::query()
            ->where('status', 'COMPLETED')
            ->whereBetween('transacted_at', [$start, $end])
            ->selectRaw('DATE(transacted_at) as day, COUNT(*) as tx_count, COALESCE(SUM(total_amount - tax_amount), 0) as net_revenue')
            ->groupByRaw('DATE(transacted_at)')
            ->get()
            ->keyBy('day');

        // HPP memakai snapshot unit_cost & base_qty pada saat transaksi (AC-13)
        $dailyCogsRows = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->leftJoin('products', 'products.id', '=', 'transaction_items.product_id')
            ->where('transactions.status', 'COMPLETED')
            ->whereBetween('transactions.transacted_at', [$start, $end])
            ->selectRaw('DATE(transactions.transacted_at) as day, COALESCE(SUM(GREATEST(transaction_items.base_qty, transaction_items.qty) * CASE WHEN transaction_items.unit_cost > 0 THEN transaction_items.unit_cost ELSE COALESCE(products.buy_price, 0) END), 0) as cogs')
            ->groupByRaw('DATE(transactions.transacted_at)')
            ->get()
            ->keyBy('day');

        $chartLabels = [];
        $chartRevenue = [];
        $chartCount = [];
        $chartProfit = [];

        foreach (CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()) as $day) {
            $key = $day->toDateString();
            $row = $dailyRows->get($key);
            $cogsRow = $dailyCogsRows->get($key);
            $net = (float) ($row->net_revenue ?? 0);
            $cogs = (float) ($cogsRow->cogs ?? 0);

            $chartLabels[] = $day->format('d/m');
            $chartRevenue[] = (int) round($net);
            $chartCount[] = (int) ($row->tx_count ?? 0);
            $chartProfit[] = (int) round($net - $cogs);
        }

        // Produk terlaris peringkat 1-5
        $topProducts = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->join('products', 'products.id', '=', 'transaction_items.product_id')
            ->where('transactions.status', 'COMPLETED')
            ->whereBetween('transactions.transacted_at', [$start, $end])
            ->select([
                'products.id',
                'products.sku',
                'products.name',
                'products.unit',
                DB::raw('SUM(GREATEST(transaction_items.base_qty, transaction_items.qty)) as total_qty'),
                DB::raw('SUM(transaction_items.subtotal) as total_sales'),
            ])
            ->groupBy('products.id', 'products.sku', 'products.name', 'products.unit')
            ->orderByDesc('total_qty')
            ->limit(5)
            ->get();

        $transactions = Transaction::query()
            ->with('user:id,name')
            ->whereBetween('transacted_at', [$start, $end])
            ->orderByDesc('transacted_at')
            ->paginate(15)
            ->withQueryString();

        return view('reports.index', compact(
            'dateFrom',
            'dateTo',
            'currentSummary',
            'prevSummary',
            'chartLabels',
            'chartRevenue',
            'chartCount',
            'chartProfit',
            'topProducts',
            'transactions'
        ));
    }

    /**
     * @return array{tx_count:int,gross_revenue:float,total_discount:float,net_revenue:float,cogs:float,gross_profit:float}
     */
    private function summarizePeriod(Carbon $start, Carbon $end): array
    {
        $totals = Transaction::query()
            ->where('status', 'COMPLETED')
            ->whereBetween('transacted_at', [$start, $end])
            ->selectRaw('COUNT(*) as tx_count, COALESCE(SUM(subtotal), 0) as gross_revenue, COALESCE(SUM(discount_amount), 0) as total_discount, COALESCE(SUM(total_amount - tax_amount), 0) as net_revenue')
            ->first();

        // HPP memakai snapshot unit_cost saat transaksi agar perubahan harga modal di masa depan tidak mengubah laba historis (AC-13)
        $cogs = (float) TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->leftJoin('products', 'products.id', '=', 'transaction_items.product_id')
            ->where('transactions.status', 'COMPLETED')
            ->whereBetween('transactions.transacted_at', [$start, $end])
            ->selectRaw('COALESCE(SUM(GREATEST(transaction_items.base_qty, transaction_items.qty) * CASE WHEN transaction_items.unit_cost > 0 THEN transaction_items.unit_cost ELSE COALESCE(products.buy_price, 0) END), 0) as total_cogs')
            ->value('total_cogs');

        $net = (float) ($totals->net_revenue ?? 0);

        return [
            'tx_count' => (int) ($totals->tx_count ?? 0),
            'gross_revenue' => (float) ($totals->gross_revenue ?? 0),
            'total_discount' => (float) ($totals->total_discount ?? 0),
            'net_revenue' => $net,
            'cogs' => $cogs,
            'gross_profit' => $net - $cogs,
        ];
    }
}
