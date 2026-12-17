<?php

namespace App\Http\Controllers;

use App\Models\StoreSetting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        $settings = store_settings();

        return view('settings.index', compact('settings'));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:100'],
            'store_address' => ['required', 'string', 'max:200'],
            'store_phone' => ['required', 'string', 'max:40'],
            'receipt_footer' => ['required', 'string', 'max:200'],
            'tax_rate' => ['nullable', 'integer', 'min:0', 'max:50'],
            'receipt_width' => ['nullable', Rule::in([58, 80])],
            'idle_lock_minutes' => ['nullable', 'integer', 'min:1', 'max:120'],
            'offline_max_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
            'offline_max_queue' => ['nullable', 'integer', 'min:10', 'max:1000'],
        ], [
            'store_name.required' => 'Nama toko wajib diisi.',
            'store_address.required' => 'Alamat toko wajib diisi.',
            'store_phone.required' => 'Nomor telepon toko wajib diisi.',
            'receipt_footer.required' => 'Catatan kaki struk wajib diisi.',
            'tax_rate.integer' => 'Tarif pajak harus berupa bilangan bulat persen.',
            'idle_lock_minutes.min' => 'Kunci layar otomatis minimal 1 menit.',
        ]);

        $setting = StoreSetting::query()->first();
        $old = $setting ? $setting->only(['name', 'address', 'phone', 'tax_rate', 'receipt_width', 'idle_lock_minutes']) : null;

        $payload = [
            'name' => trim($validated['store_name']),
            'address' => trim($validated['store_address']),
            'phone' => trim($validated['store_phone']),
            'receipt_footer' => trim($validated['receipt_footer']),
            'tax_rate' => (int) ($validated['tax_rate'] ?? ($setting?->tax_rate ?? 0)),
            'receipt_width' => (int) ($validated['receipt_width'] ?? ($setting?->receipt_width ?? 58)),
            'idle_lock_minutes' => (int) ($validated['idle_lock_minutes'] ?? ($setting?->idle_lock_minutes ?? 15)),
            'offline_max_hours' => (int) ($validated['offline_max_hours'] ?? ($setting?->offline_max_hours ?? 24)),
            'offline_max_queue' => (int) ($validated['offline_max_queue'] ?? ($setting?->offline_max_queue ?? 200)),
        ];

        if ($setting) {
            $setting->update($payload);
        } else {
            $setting = StoreSetting::create($payload);
        }

        AuditLogger::log('STORE_SETTINGS_UPDATE', 'store_setting', $setting->id, $old, $payload);

        return back()->with('success', 'Pengaturan toko disimpan.');
    }
}
