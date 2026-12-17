<?php

namespace Database\Seeders;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Device;
use App\Models\Payment;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\StoreSetting;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // NFR 5.7: Seeder demo dilarang berjalan di lingkungan production
        if (app()->isProduction()) {
            throw new \RuntimeException('DatabaseSeeder demo dilarang dijalankan di lingkungan production.');
        }

        // 0. Pengaturan toko & perangkat kasir bawaan
        StoreSetting::firstOrCreate([], [
            'name' => 'Toko Kasira UMKM',
            'address' => 'Jl. Merdeka No. 12, Kota Nusantara',
            'phone' => '0812-3456-7890',
            'receipt_footer' => 'Terima kasih sudah berbelanja di toko kami.',
            'timezone' => 'Asia/Jakarta',
            'tax_rate' => 0,
            'cashier_discount_limit' => 0,
            'offline_max_hours' => 24,
            'offline_max_queue' => 200,
            'offline_qris_enabled' => false,
            'receipt_width' => 58,
            'idle_lock_minutes' => 15,
        ]);

        $device = Device::firstOrCreate(
            ['device_code' => 'DEV-01'],
            [
                'name' => 'Kasir Utama',
                'token_hash' => hash('sha256', Str::random(32)),
                'last_seq' => 0,
            ]
        );

        Supplier::firstOrCreate(['name' => 'UD Sumber Makmur'], [
            'phone' => '0811-2233-4455',
            'is_active' => true,
        ]);

        // 1. Akun pengguna uji (owner & cashier)
        $owner = User::create([
            'name' => 'Hendra Wijaya',
            'email' => 'owner@kasira.test',
            'password' => Hash::make('password'),
            'role' => 'owner',
            'pin_hash' => Hash::make('123456'),
            'is_active' => true,
        ]);

        $cashier = User::create([
            'name' => 'Siti Rahma',
            'email' => 'kasir@kasira.test',
            'password' => Hash::make('password'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        // 2. Satu shift OPEN untuk kasir di DEV-01
        $openShift = CashierShift::create([
            'user_id' => $cashier->id,
            'device_id' => $device->id,
            'opened_at' => now()->subHours(3),
            'opening_cash' => 200000,
            'expected_cash' => 200000,
            'status' => 'OPEN',
            'open_user_id' => $cashier->id,
            'open_device_id' => $device->id,
        ]);

        // 3. Minimal 4 kategori
        $categories = [
            'sembako' => Category::create(['name' => 'Sembako', 'is_active' => true]),
            'minuman' => Category::create(['name' => 'Minuman', 'is_active' => true]),
            'snack' => Category::create(['name' => 'Makanan Ringan', 'is_active' => true]),
            'rumah' => Category::create(['name' => 'Kebutuhan Rumah', 'is_active' => true]),
        ];

        // 4. 12 produk UMKM dengan variasi stok (termasuk stok kritis <= min_stock dan 1 habis)
        $productSpecs = [
            ['cat' => 'sembako', 'sku' => 'SMB-001', 'name' => 'Beras Pandan Wangi 5 kg', 'buy' => 64000, 'sell' => 72000, 'stock' => 24, 'min' => 5, 'unit' => 'karung'],
            ['cat' => 'sembako', 'sku' => 'SMB-002', 'name' => 'Minyak Goreng 1 L', 'buy' => 15500, 'sell' => 18000, 'stock' => 4, 'min' => 6, 'unit' => 'pouch'],
            ['cat' => 'sembako', 'sku' => 'SMB-003', 'name' => 'Gula Pasir Putih 1 kg', 'buy' => 15000, 'sell' => 17500, 'stock' => 18, 'min' => 5, 'unit' => 'bungkus'],
            ['cat' => 'sembako', 'sku' => 'SMB-004', 'name' => 'Telur Ayam Negeri 1 kg', 'buy' => 25500, 'sell' => 29000, 'stock' => 3, 'min' => 5, 'unit' => 'kg'],
            ['cat' => 'minuman', 'sku' => 'MNM-001', 'name' => 'Air Mineral 600 ml', 'buy' => 2200, 'sell' => 3500, 'stock' => 48, 'min' => 12, 'unit' => 'botol'],
            ['cat' => 'minuman', 'sku' => 'MNM-002', 'name' => 'Teh Melati Kotak 250 ml', 'buy' => 3200, 'sell' => 4500, 'stock' => 5, 'min' => 8, 'unit' => 'kotak'],
            ['cat' => 'minuman', 'sku' => 'MNM-003', 'name' => 'Kopi Susu Kaleng 200 ml', 'buy' => 5500, 'sell' => 7500, 'stock' => 20, 'min' => 6, 'unit' => 'kaleng'],
            ['cat' => 'snack', 'sku' => 'SNK-001', 'name' => 'Keripik Singkong Balado 150 g', 'buy' => 6000, 'sell' => 8500, 'stock' => 16, 'min' => 5, 'unit' => 'bungkus'],
            ['cat' => 'snack', 'sku' => 'SNK-002', 'name' => 'Biskuit Kelapa 200 g', 'buy' => 7500, 'sell' => 10000, 'stock' => 2, 'min' => 5, 'unit' => 'bungkus'],
            ['cat' => 'snack', 'sku' => 'SNK-003', 'name' => 'Kacang Panggang 100 g', 'buy' => 4800, 'sell' => 7000, 'stock' => 0, 'min' => 5, 'unit' => 'bungkus'],
            ['cat' => 'rumah', 'sku' => 'RMH-001', 'name' => 'Sabun Cuci Piring 750 ml', 'buy' => 11500, 'sell' => 14500, 'stock' => 14, 'min' => 4, 'unit' => 'pouch'],
            ['cat' => 'rumah', 'sku' => 'RMH-002', 'name' => 'Detergen Bubuk 800 g', 'buy' => 16000, 'sell' => 19500, 'stock' => 5, 'min' => 5, 'unit' => 'bungkus'],
        ];

        $products = [];
        // Hitung stok awal + penjualan agar setelah 5 transaksi stok cocok dengan spec dan rekonsiliasi 100% cocok
        $txOutQty = [
            'SMB-001' => 1, 'MNM-001' => 4,
            'SMB-003' => 2, 'SNK-001' => 2,
            'SMB-002' => 2, 'RMH-001' => 2,
            'MNM-003' => 3, 'SNK-002' => 2,
            'SMB-004' => 1, 'RMH-002' => 2,
        ];

        foreach ($productSpecs as $spec) {
            $openingQty = $spec['stock'] + ($txOutQty[$spec['sku']] ?? 0);
            $product = Product::create([
                'category_id' => $categories[$spec['cat']]->id,
                'sku' => $spec['sku'],
                'name' => $spec['name'],
                'buy_price' => $spec['buy'],
                'sell_price' => $spec['sell'],
                'stock' => $openingQty,
                'min_stock' => $spec['min'],
                'unit' => $spec['unit'],
                'is_active' => true,
            ]);
            $products[$spec['sku']] = $product;

            PriceHistory::create([
                'product_id' => $product->id,
                'buy_price' => $spec['buy'],
                'sell_price' => $spec['sell'],
                'effective_at' => now()->subDays(2),
                'changed_by' => $owner->id,
            ]);

            if ($openingQty > 0) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $owner->id,
                    'type' => 'OPENING',
                    'qty' => $openingQty,
                    'stock_before' => 0,
                    'stock_after' => $openingQty,
                    'unit_cost' => $spec['buy'],
                    'reference_code' => 'INIT-SEED',
                    'reference_type' => 'product',
                    'reference_id' => $product->id,
                    'note' => 'Stok awal toko',
                ]);
            }
        }

        // Contoh satuan kemasan (dus isi 24 botol untuk Air Mineral 600 ml)
        ProductUnit::create([
            'product_id' => $products['MNM-001']->id,
            'name' => 'dus',
            'conversion' => 24,
            'sell_price' => 78000,
            'is_active' => true,
        ]);

        // 5. Lima riwayat transaksi awal
        $datePrefix = now()->format('Ymd');
        $txSeeds = [
            [
                'invoice_code' => "INV-SRV-{$datePrefix}-000001",
                'user_id' => $cashier->id,
                'shift_id' => $openShift->id,
                'customer_name' => null,
                'payment_method' => 'TUNAI',
                'payment_status' => 'LUNAS',
                'discount' => 0,
                'paid_amount' => 100000,
                'sync_source' => 'ONLINE',
                'transacted_at' => now()->subHours(2)->subMinutes(30),
                'lines' => [
                    ['sku' => 'SMB-001', 'qty' => 1],
                    ['sku' => 'MNM-001', 'qty' => 4],
                ],
            ],
            [
                'invoice_code' => "INV-SRV-{$datePrefix}-000002",
                'user_id' => $cashier->id,
                'shift_id' => $openShift->id,
                'customer_name' => null,
                'payment_method' => 'QRIS',
                'payment_status' => 'LUNAS',
                'discount' => 2000,
                'paid_amount' => null,
                'sync_source' => 'ONLINE',
                'transacted_at' => now()->subHours(2),
                'lines' => [
                    ['sku' => 'SMB-003', 'qty' => 2],
                    ['sku' => 'SNK-001', 'qty' => 2],
                ],
            ],
            [
                'invoice_code' => "INV-SRV-{$datePrefix}-000003",
                'user_id' => $cashier->id,
                'shift_id' => $openShift->id,
                'customer_name' => 'Warung Bu Sari',
                'payment_method' => 'KASBON',
                'payment_status' => 'BELUM_LUNAS',
                'discount' => 0,
                'paid_amount' => 20000,
                'sync_source' => 'ONLINE',
                'transacted_at' => now()->subHours(1)->subMinutes(20),
                'lines' => [
                    ['sku' => 'SMB-002', 'qty' => 2],
                    ['sku' => 'RMH-001', 'qty' => 2],
                ],
            ],
            [
                'invoice_code' => "OFF-DEV01-{$datePrefix}-0001",
                'user_id' => $cashier->id,
                'shift_id' => $openShift->id,
                'customer_name' => null,
                'payment_method' => 'TUNAI',
                'payment_status' => 'LUNAS',
                'discount' => 0,
                'paid_amount' => 50000,
                'sync_source' => 'OFFLINE_SYNC',
                'transacted_at' => now()->subMinutes(50),
                'lines' => [
                    ['sku' => 'MNM-003', 'qty' => 3],
                    ['sku' => 'SNK-002', 'qty' => 2],
                ],
            ],
            [
                'invoice_code' => "INV-SRV-{$datePrefix}-000005",
                'user_id' => $owner->id,
                'shift_id' => null,
                'customer_name' => 'Pak Budi',
                'payment_method' => 'TUNAI',
                'payment_status' => 'LUNAS',
                'discount' => 5000,
                'paid_amount' => 70000,
                'sync_source' => 'ONLINE',
                'transacted_at' => now()->subDays(1),
                'lines' => [
                    ['sku' => 'SMB-004', 'qty' => 1],
                    ['sku' => 'RMH-002', 'qty' => 2],
                ],
            ],
        ];

        foreach ($txSeeds as $seed) {
            $subtotal = 0;
            foreach ($seed['lines'] as $line) {
                $p = $products[$line['sku']];
                $subtotal += (int) round((float) $p->sell_price) * $line['qty'];
            }
            $total = max(0, $subtotal - $seed['discount']);
            $paid = $seed['payment_method'] === 'QRIS' ? $total : (int) round((float) $seed['paid_amount']);
            $change = $seed['payment_method'] === 'TUNAI' ? max(0, $paid - $total) : 0;

            $tx = Transaction::create([
                'client_uuid' => (string) Str::uuid(),
                'invoice_code' => $seed['invoice_code'],
                'user_id' => $seed['user_id'],
                'shift_id' => $seed['shift_id'],
                'device_id' => $device->id,
                'customer_name' => $seed['customer_name'],
                'payment_method' => $seed['payment_method'],
                'payment_status' => $seed['payment_status'],
                'subtotal' => $subtotal,
                'discount_amount' => $seed['discount'],
                'tax_amount' => 0,
                'total_amount' => $total,
                'paid_amount' => $paid,
                'change_amount' => $change,
                'sync_source' => $seed['sync_source'],
                'status' => 'COMPLETED',
                'transacted_at' => $seed['transacted_at'],
            ]);

            foreach ($seed['lines'] as $line) {
                /** @var Product $p */
                $p = $products[$line['sku']];
                $before = (int) $p->stock;
                $after = $before - $line['qty'];
                $lineSubtotal = (int) round((float) $p->sell_price) * $line['qty'];

                TransactionItem::create([
                    'transaction_id' => $tx->id,
                    'product_id' => $p->id,
                    'product_name' => $p->name,
                    'sku' => $p->sku,
                    'unit_name' => $p->unit,
                    'conversion' => 1,
                    'qty' => $line['qty'],
                    'base_qty' => $line['qty'],
                    'unit_price' => (int) round((float) $p->sell_price),
                    'unit_cost' => (float) $p->buy_price,
                    'subtotal' => $lineSubtotal,
                ]);

                $p->stock = $after;
                $p->save();

                StockMovement::create([
                    'product_id' => $p->id,
                    'user_id' => $seed['user_id'],
                    'type' => 'OUT',
                    'qty' => -1 * $line['qty'],
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'unit_cost' => (float) $p->buy_price,
                    'reference_code' => $tx->invoice_code,
                    'reference_type' => 'transaction',
                    'reference_id' => $tx->id,
                    'note' => 'Penjualan awal seeder',
                ]);
            }

            if ($seed['payment_method'] === 'TUNAI' || $seed['payment_method'] === 'QRIS') {
                Payment::create([
                    'client_uuid' => (string) Str::uuid(),
                    'transaction_id' => $tx->id,
                    'shift_id' => $seed['shift_id'],
                    'user_id' => $seed['user_id'],
                    'direction' => 'IN',
                    'purpose' => 'SALE',
                    'method' => $seed['payment_method'],
                    'amount' => $total,
                    'verification_status' => $seed['payment_method'] === 'QRIS' ? 'PENDING' : 'VERIFIED',
                    'paid_at' => $seed['transacted_at'],
                    'note' => 'Pembayaran penjualan awal',
                ]);
            } elseif ($seed['payment_method'] === 'KASBON' && $paid > 0) {
                Payment::create([
                    'client_uuid' => (string) Str::uuid(),
                    'transaction_id' => $tx->id,
                    'shift_id' => $seed['shift_id'],
                    'user_id' => $seed['user_id'],
                    'direction' => 'IN',
                    'purpose' => 'DP',
                    'method' => 'TUNAI',
                    'amount' => $paid,
                    'verification_status' => 'VERIFIED',
                    'paid_at' => $seed['transacted_at'],
                    'note' => 'Pembayaran awal (DP)',
                ]);
            }
        }

        // Perbarui expected_cash pada shift aktif
        $summary = $openShift->cashSummary();
        $openShift->update(['expected_cash' => $summary['expected_cash']]);
    }
}
