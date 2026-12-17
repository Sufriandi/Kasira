<?php

use App\Models\Device;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

if (! function_exists('rupiah')) {
    /**
     * Format nominal angka bulat menjadi rupiah tanpa spasi dan tanpa desimal (contoh: "Rp21.000").
     */
    function rupiah(int|float|string|null $amount): string
    {
        $numeric = (float) ($amount ?? 0);
        $prefix = $numeric < 0 ? '-Rp' : 'Rp';

        return $prefix . number_format((int) round(abs($numeric)), 0, ',', '.');
    }
}

if (! function_exists('format_dots')) {
    /**
     * Format angka bulat dengan pemisah titik ribuan tanpa awalan Rp (contoh: "21.000").
     */
    function format_dots(int|float|string|null $amount): string
    {
        return number_format((int) round(abs((float) ($amount ?? 0))), 0, ',', '.');
    }
}

if (! function_exists('category_chip_classes')) {
    function category_chip_classes(int|string|null $seed = 0): string
    {
        $palettes = [
            'bg-cat-food-bg text-cat-food',
            'bg-cat-drink-bg text-cat-drink',
            'bg-cat-staple-bg text-cat-staple',
            'bg-cat-other-bg text-cat-other',
        ];
        $idx = abs((int) $seed) % count($palettes);

        return $palettes[$idx];
    }
}

if (! function_exists('store_settings')) {
    /**
     * Baca pengaturan toko dari tabel store_settings (PRD §11.1).
     *
     * @return array<string, mixed>
     */
    function store_settings(): array
    {
        $defaults = [
            'store_name' => 'Toko Kasira UMKM',
            'store_address' => 'Jl. Merdeka No. 12, Kota Nusantara',
            'store_phone' => '0812-3456-7890',
            'receipt_footer' => 'Terima kasih sudah berbelanja di toko kami.',
            'timezone' => 'Asia/Jakarta',
            'tax_rate' => 0.0,
            'cashier_discount_limit' => 0.0,
            'offline_max_hours' => 24,
            'offline_max_queue' => 200,
            'offline_qris_enabled' => false,
            'receipt_width' => 58,
            'idle_lock_minutes' => 15,
        ];

        try {
            if (Schema::hasTable('store_settings')) {
                $row = StoreSetting::query()->first();
                if ($row) {
                    return [
                        'store_name' => $row->name,
                        'store_address' => $row->address,
                        'store_phone' => $row->phone,
                        'receipt_footer' => $row->receipt_footer,
                        'timezone' => $row->timezone,
                        'tax_rate' => (float) $row->tax_rate,
                        'cashier_discount_limit' => (float) $row->cashier_discount_limit,
                        'offline_max_hours' => (int) $row->offline_max_hours,
                        'offline_max_queue' => (int) $row->offline_max_queue,
                        'offline_qris_enabled' => (bool) $row->offline_qris_enabled,
                        'receipt_width' => (int) $row->receipt_width,
                        'idle_lock_minutes' => (int) $row->idle_lock_minutes,
                    ];
                }
            }
        } catch (\Throwable) {
            // Fallback bila dipanggil sebelum migrasi
        }

        return $defaults;
    }
}

if (! function_exists('current_device')) {
    /**
     * Ambil perangkat aktif dari sesi/cookie atau perangkat aktif pertama (DEV-01).
     */
    function current_device(): ?Device
    {
        try {
            if (! Schema::hasTable('devices')) {
                return null;
            }

            $code = session('device_code') ?? request()?->cookie('kasira_device_code');
            if ($code) {
                $found = Device::where('device_code', $code)->first();
                if ($found) {
                    return $found;
                }
            }

            $default = Device::whereNull('revoked_at')->orderBy('id')->first();
            if (! $default) {
                $default = Device::create([
                    'device_code' => 'DEV-01',
                    'name' => 'Kasir Utama',
                    'token_hash' => hash('sha256', Str::random(32)),
                    'last_seq' => 0,
                ]);
            }

            return $default;
        } catch (\Throwable) {
            return null;
        }
    }
}
