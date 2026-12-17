<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DeviceController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'device_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/', 'unique:devices,device_code'],
        ], [
            'name.required' => 'Nama perangkat kasir wajib diisi.',
            'device_code.regex' => 'Kode perangkat hanya boleh huruf, angka, dan tanda hubung.',
            'device_code.unique' => 'Kode perangkat sudah terdaftar.',
        ]);

        $code = ! empty($validated['device_code'])
            ? strtoupper(trim($validated['device_code']))
            : $this->generateNextDeviceCode();

        $device = Device::create([
            'device_code' => $code,
            'name' => trim($validated['name']),
            'token_hash' => hash('sha256', Str::random(40)),
            'last_seq' => 0,
        ]);

        AuditLogger::log('DEVICE_CREATE', 'device', $device->id, null, [
            'device_code' => $device->device_code,
            'name' => $device->name,
        ]);

        return back()->with('success', "Perangkat {$device->device_code} ({$device->name}) ditambahkan.");
    }

    public function update(Request $request, Device $device): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ], [
            'name.required' => 'Nama perangkat wajib diisi.',
        ]);

        $oldName = $device->name;
        $device->update(['name' => trim($validated['name'])]);

        AuditLogger::log('DEVICE_UPDATE', 'device', $device->id, ['name' => $oldName], ['name' => $device->name]);

        return back()->with('success', "Nama perangkat {$device->device_code} diperbarui.");
    }

    public function toggleRevoke(Request $request, Device $device): RedirectResponse
    {
        if (! $device->isRevoked()) {
            $activeCount = Device::whereNull('revoked_at')->count();
            if ($activeCount <= 1) {
                return back()->with('error', 'Minimal harus ada satu perangkat kasir yang aktif.');
            }

            if ($device->shifts()->where('status', 'OPEN')->exists()) {
                return back()->with('error', "Perangkat {$device->device_code} masih memiliki shift terbuka. Tutup shift terlebih dahulu.");
            }

            $device->update(['revoked_at' => now()]);
            AuditLogger::log('DEVICE_REVOKE', 'device', $device->id, ['revoked_at' => null], ['revoked_at' => $device->revoked_at->toIso8601String()]);

            return back()->with('success', "Akses perangkat {$device->device_code} dicabut.");
        }

        $device->update(['revoked_at' => null]);
        AuditLogger::log('DEVICE_RESTORE', 'device', $device->id, null, ['revoked_at' => null]);

        return back()->with('success', "Perangkat {$device->device_code} diaktifkan kembali.");
    }

    public function select(Request $request, Device $device): RedirectResponse
    {
        if ($device->isRevoked()) {
            return back()->with('error', 'Perangkat yang sudah dicabut tidak dapat dipilih.');
        }

        $request->session()->put('device_code', $device->device_code);

        return back()
            ->with('success', "Browser ini sekarang terhubung ke perangkat {$device->device_code} ({$device->name}).")
            ->withCookie(cookie('kasira_device_code', $device->device_code, 60 * 24 * 30));
    }

    private function generateNextDeviceCode(): string
    {
        $num = Device::count() + 1;
        do {
            $code = 'DEV-' . str_pad((string) $num, 2, '0', STR_PAD_LEFT);
            $num++;
        } while (Device::where('device_code', $code)->exists());

        return $code;
    }
}
