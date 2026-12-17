<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_eight_prd_tables_exist(): void
    {
        foreach ([
            'users',
            'devices',
            'cashier_shifts',
            'categories',
            'products',
            'product_units',
            'price_histories',
            'suppliers',
            'stock_receipts',
            'stock_receipt_items',
            'stock_opnames',
            'stock_opname_items',
            'stock_movements',
            'transactions',
            'transaction_items',
            'payments',
            'store_settings',
            'audit_logs',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} tidak ditemukan.");
        }
    }

    public function test_seeder_populates_prd_baseline_data_and_relations(): void
    {
        $this->seed();

        $this->assertSame(1, User::where('role', 'owner')->count());
        $this->assertSame(1, User::where('role', 'cashier')->count());
        $this->assertSame(1, CashierShift::where('status', 'OPEN')->count());
        $this->assertGreaterThanOrEqual(4, Category::count());
        $this->assertSame(12, Product::count());
        $this->assertGreaterThanOrEqual(1, Product::whereColumn('stock', '<=', 'min_stock')->count());
        $this->assertSame(5, Transaction::count());
        $this->assertGreaterThanOrEqual(1, Payment::where('purpose', 'DP')->count());
        $this->assertGreaterThanOrEqual(11, StockMovement::where('type', 'OPENING')->count());

        $kasbon = Transaction::where('payment_method', 'KASBON')->firstOrFail();
        $this->assertSame('BELUM_LUNAS', $kasbon->payment_status);
        $this->assertGreaterThan(0, $kasbon->remainingDebt());
        $this->assertNotEmpty($kasbon->items);

        $this->artisan('kasira:reconcile-stock')->assertSuccessful();
    }
}
