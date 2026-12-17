<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\KasbonController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductUnitController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\StockReceiptController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\TransactionHistoryController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('pos.index') : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/lock/unlock', [AuthController::class, 'unlock'])->name('lock.unlock');

    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('/pos/products', [PosController::class, 'products'])->name('pos.products');
    Route::post('/pos/checkout', [PosController::class, 'store'])->name('pos.checkout');

    Route::get('/sinkron', [SyncController::class, 'index'])->name('sync.index');
    Route::post('/pos/sync-offline', [SyncController::class, 'syncOffline'])->name('pos.sync');

    Route::get('/kasbon', [KasbonController::class, 'index'])->name('kasbon.index');
    Route::post('/kasbon/{transaction}/bayar', [KasbonController::class, 'pay'])->name('kasbon.pay');

    Route::get('/riwayat', [TransactionHistoryController::class, 'index'])->name('history.index');
    Route::get('/riwayat/{transaction}/struk', [TransactionHistoryController::class, 'receipt'])->name('history.receipt');

    Route::post('/shift/buka', [ShiftController::class, 'open'])->name('shifts.open');
    Route::get('/shift/saat-ini', [ShiftController::class, 'current'])->name('shifts.current');
    Route::post('/shift/tutup/hitung', [ShiftController::class, 'submitBlindCount'])->name('shifts.blind-count');
    Route::post('/shift/tutup', [ShiftController::class, 'close'])->name('shifts.close');

    Route::get('/pengaturan', [SettingController::class, 'index'])->name('settings.index');

    Route::middleware('role:owner')->group(function () {
        Route::post('/riwayat/{transaction}/void', [TransactionHistoryController::class, 'void'])->name('history.void');
        Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
        Route::put('/pengaturan', [SettingController::class, 'update'])->name('settings.update');

        Route::get('/pengguna', [UserController::class, 'index'])->name('users.index');
        Route::post('/pengguna', [UserController::class, 'store'])->name('users.store');
        Route::put('/pengguna/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/pengguna/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::delete('/pengguna/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::post('/perangkat', [DeviceController::class, 'store'])->name('devices.store');
        Route::put('/perangkat/{device}', [DeviceController::class, 'update'])->name('devices.update');
        Route::patch('/perangkat/{device}/revoke', [DeviceController::class, 'toggleRevoke'])->name('devices.revoke');
        Route::post('/perangkat/{device}/pilih', [DeviceController::class, 'select'])->name('devices.select');

        Route::post('/shift/{shift}/tutup-paksa', [ShiftController::class, 'forceClose'])->name('shifts.force-close');

        Route::get('/stok', [StockController::class, 'index'])->name('stock.index');
        Route::post('/stok/masuk', [StockController::class, 'restock'])->name('stock.restock');
        Route::post('/stok/penyesuaian', [StockController::class, 'adjust'])->name('stock.adjust');

        Route::post('/pemasok', [StockReceiptController::class, 'storeSupplier'])->name('suppliers.store');
        Route::post('/stok/masuk-dokumen', [StockReceiptController::class, 'store'])->name('stock-receipts.store');
        Route::post('/stok/masuk-dokumen/{receipt}/balik', [StockReceiptController::class, 'reverse'])->name('stock-receipts.reverse');

        Route::post('/stok/opname', [StockOpnameController::class, 'store'])->name('stock-opnames.store');
        Route::put('/stok/opname/{opname}', [StockOpnameController::class, 'update'])->name('stock-opnames.update');
        Route::post('/stok/opname/{opname}/posting', [StockOpnameController::class, 'post'])->name('stock-opnames.post');
        Route::post('/stok/opname/{opname}/segarkan', [StockOpnameController::class, 'refreshSnapshot'])->name('stock-opnames.refresh');

        Route::post('/kategori', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('/kategori/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::patch('/kategori/{category}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');

        Route::post('/produk', [ProductController::class, 'store'])->name('products.store');
        Route::put('/produk/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::patch('/produk/{product}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');

        Route::post('/produk/{product}/satuan', [ProductUnitController::class, 'store'])->name('product-units.store');
        Route::put('/produk/{product}/satuan/{unit}', [ProductUnitController::class, 'update'])->name('product-units.update');
        Route::patch('/produk/{product}/satuan/{unit}/toggle', [ProductUnitController::class, 'toggle'])->name('product-units.toggle');
    });
});
