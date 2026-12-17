<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Console\Command;

class ReconcileStockCommand extends Command
{
    protected $signature = 'kasira:reconcile-stock';

    protected $description = 'Rekonsiliasi stok setiap produk terhadap penjumlahan mutasi pada tabel stock_movements (FR-03.6).';

    public function handle(): int
    {
        $products = Product::query()->orderBy('id')->get();
        $sums = StockMovement::query()
            ->selectRaw('product_id, COALESCE(SUM(qty), 0) as total_qty')
            ->groupBy('product_id')
            ->pluck('total_qty', 'product_id');

        $mismatches = [];

        foreach ($products as $product) {
            $ledgerStock = (int) ($sums->get($product->id) ?? 0);
            $actualStock = (int) $product->stock;

            if ($ledgerStock !== $actualStock) {
                $mismatches[] = [
                    $product->id,
                    $product->sku,
                    $product->name,
                    $actualStock,
                    $ledgerStock,
                    $actualStock - $ledgerStock,
                ];
            }
        }

        if (empty($mismatches)) {
            $this->info("Rekonsiliasi selesai: seluruh {$products->count()} produk cocok 100% dengan kartu stok.");

            return self::SUCCESS;
        }

        $this->error('Ditemukan ' . count($mismatches) . ' produk dengan selisih stok terhadap buku mutasi:');
        $this->table(
            ['ID', 'SKU', 'Nama Produk', 'Stok Produk', 'SUM(Mutasi)', 'Selisih'],
            $mismatches
        );

        return self::FAILURE;
    }
}
