<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Akun Anda telah dinonaktifkan oleh Owner.',
                ], 403);
            }

            return redirect()->route('login')
                ->withErrors(['email' => 'Akun Anda telah dinonaktifkan oleh Owner.']);
        }

        // Cek perangkat yang dicabut (kecuali Owner yang mengelola perangkat di /pengguna atau /perangkat)
        $device = current_device();
        if ($user && $device && $device->isRevoked()) {
            $isOwnerManaging = $user->isOwner() && (
                $request->is('pengguna*') || $request->is('perangkat*') || $request->is('logout')
            );

            if (! $isOwnerManaging) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => "Perangkat {$device->device_code} telah dicabut aksesnya oleh Owner.",
                    ], 403);
                }

                if (! $user->isOwner()) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return redirect()->route('login')
                        ->withErrors(['device_code' => "Perangkat {$device->device_code} telah dicabut aksesnya oleh Owner."]);
                }
            }
        }

        return $next($request);
    }
}
