<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('pos.index');
        }

        $devices = Device::query()
            ->whereNull('revoked_at')
            ->orderBy('device_code')
            ->get();

        if ($devices->isEmpty()) {
            $default = current_device();
            if ($default && ! $default->isRevoked()) {
                $devices = collect([$default]);
            }
        }

        $selectedDeviceCode = $request->old('device_code')
            ?? $request->cookie('kasira_device_code')
            ?? $devices->first()?->device_code;

        return view('auth.login', compact('devices', 'selectedDeviceCode'));
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_code' => ['nullable', 'string', 'max:40'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $throttleKey = 'login:' . Str::lower($validated['email']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withInput($request->only('email', 'device_code'))
                ->withErrors(['email' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik."]);
        }

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withInput($request->only('email', 'device_code'))
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        if (! $user->is_active) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withInput($request->only('email', 'device_code'))
                ->withErrors(['email' => 'Akun Anda tidak aktif. Hubungi Owner.']);
        }

        // Validasi perangkat kasir (FR-01.3)
        $requestedCode = trim((string) ($validated['device_code'] ?? '')) ?: $request->cookie('kasira_device_code');
        $device = $requestedCode
            ? Device::where('device_code', $requestedCode)->first()
            : current_device();

        if (! $device || $device->isRevoked()) {
            return back()
                ->withInput($request->only('email', 'device_code'))
                ->withErrors(['device_code' => 'Perangkat kasir tidak valid atau sudah dicabut oleh Owner.']);
        }

        RateLimiter::clear($throttleKey);

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->put('device_code', $device->device_code);

        AuditLogger::log('LOGIN', 'user', $user->id, null, [
            'device_code' => $device->device_code,
            'ip' => $request->ip(),
        ], null, $user->id, $device->id);

        return redirect()
            ->intended(route('pos.index'))
            ->withCookie(cookie('kasira_device_code', $device->device_code, 60 * 24 * 30));
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        $device = current_device();

        if ($user) {
            AuditLogger::log('LOGOUT', 'user', $user->id, null, [
                'device_code' => $device?->device_code,
            ], null, $user->id, $device?->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Buka kunci layar otomatis setelah tidak aktif (FR-01.5) tanpa menghapus keranjang POS.
     */
    public function unlock(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Kata sandi wajib diisi untuk membuka kunci.',
        ]);

        $user = $request->user();
        $throttleKey = 'unlock:' . $user->id . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'message' => "Terlalu banyak percobaan gagal. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        if (! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'message' => 'Kata sandi tidak sesuai.',
            ], 422);
        }

        RateLimiter::clear($throttleKey);

        return response()->json([
            'unlocked' => true,
            'message' => 'Layar dibuka kembali.',
        ]);
    }
}
