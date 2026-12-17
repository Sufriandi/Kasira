<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\Device;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('tab', 'pengguna');
        if (! in_array($tab, ['pengguna', 'perangkat', 'shift'], true)) {
            $tab = 'pengguna';
        }

        $users = User::query()
            ->withCount(['shifts', 'transactions'])
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END")
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $devices = Device::query()
            ->withCount('shifts')
            ->with(['shifts' => fn ($q) => $q->where('status', 'OPEN')->with('user:id,name')])
            ->orderBy('device_code')
            ->get();

        $openShifts = CashierShift::query()
            ->where('status', 'OPEN')
            ->with(['user:id,name', 'device:id,device_code,name'])
            ->orderByDesc('opened_at')
            ->get();

        $recentShifts = CashierShift::query()
            ->with(['user:id,name', 'device:id,device_code,name', 'closedByUser:id,name'])
            ->orderByDesc('opened_at')
            ->limit(25)
            ->get();

        $currentDevice = current_device();

        return view('users.index', compact(
            'tab',
            'users',
            'devices',
            'openShifts',
            'recentShifts',
            'currentDevice'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in(['owner', 'cashier'])],
            'pin' => ['nullable', 'digits:6'],
        ], [
            'name.required' => 'Nama pengguna wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 6 karakter.',
            'role.in' => 'Peran harus Owner atau Kasir.',
            'pin.digits' => 'PIN Owner harus 6 digit angka.',
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'pin_hash' => ! empty($validated['pin']) ? Hash::make($validated['pin']) : null,
            'is_active' => true,
        ]);

        AuditLogger::log('USER_CREATE', 'user', $user->id, null, [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ]);

        return back()->with('success', 'Akun pengguna ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['required', Rule::in(['owner', 'cashier'])],
            'pin' => ['nullable', 'digits:6'],
        ], [
            'name.required' => 'Nama pengguna wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'password.min' => 'Kata sandi baru minimal 6 karakter.',
            'role.in' => 'Peran harus Owner atau Kasir.',
            'pin.digits' => 'PIN Owner harus 6 digit angka.',
        ]);

        if ($user->id === $request->user()->id && $validated['role'] !== 'owner') {
            return back()->with('error', 'Anda tidak dapat menurunkan peran akun Anda sendiri.');
        }

        if ($user->isOwner() && $validated['role'] !== 'owner') {
            $activeOwners = User::where('role', 'owner')->where('is_active', true)->count();
            if ($activeOwners <= 1) {
                return back()->with('error', 'Minimal harus ada satu Owner aktif di sistem.');
            }
        }

        $old = [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];

        $data = [
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'role' => $validated['role'],
        ];

        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        if (! empty($validated['pin'])) {
            $data['pin_hash'] = Hash::make($validated['pin']);
        }

        $user->update($data);

        AuditLogger::log('USER_UPDATE', 'user', $user->id, $old, [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'password_changed' => ! empty($validated['password']),
            'pin_changed' => ! empty($validated['pin']),
        ]);

        return back()->with('success', 'Perubahan pengguna disimpan.');
    }

    /**
     * Nonaktifkan / aktifkan kembali pengguna (FR-01.4 — bukan hapus permanen).
     */
    public function toggle(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Akun yang sedang aktif tidak dapat dinonaktifkan.');
        }

        if ($user->isOwner() && $user->is_active) {
            $activeOwners = User::where('role', 'owner')->where('is_active', true)->count();
            if ($activeOwners <= 1) {
                return back()->with('error', 'Owner terakhir yang aktif tidak dapat dinonaktifkan.');
            }
        }

        $wasActive = (bool) $user->is_active;
        $user->update(['is_active' => ! $wasActive]);

        AuditLogger::log(
            $user->is_active ? 'USER_ACTIVATE' : 'USER_DEACTIVATE',
            'user',
            $user->id,
            ['is_active' => $wasActive],
            ['is_active' => $user->is_active]
        );

        return back()->with('success', $user->is_active ? 'Akun pengguna diaktifkan.' : 'Akun pengguna dinonaktifkan.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        return back()->with('error', 'Akun pengguna tidak dihapus permanen agar riwayat tetap utuh. Gunakan tombol Nonaktifkan.');
    }
}
