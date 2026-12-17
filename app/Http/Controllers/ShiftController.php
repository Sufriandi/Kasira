<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\Device;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ShiftController extends Controller
{
    public function open(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'handover_note' => ['nullable', 'string', 'max:250'],
        ], [
            'opening_cash.required' => 'Modal awal laci kas wajib diisi.',
            'opening_cash.numeric' => 'Modal awal harus berupa angka.',
            'opening_cash.min' => 'Modal awal tidak boleh kurang dari Rp0.',
        ]);

        $user = $request->user();
        $device = current_device();

        if (! $device || $device->isRevoked()) {
            return $this->errorResponse($request, 'Perangkat kasir tidak aktif atau sudah dicabut oleh Owner.');
        }

        $openingCash = (int) round((float) $validated['opening_cash']);
        $handoverNote = trim((string) ($validated['handover_note'] ?? '')) ?: null;
        $errorMessage = null;
        $errorField = 'opening_cash';
        $shift = null;

        DB::transaction(function () use ($user, $device, $openingCash, $handoverNote, &$errorMessage, &$errorField, &$shift) {
            $existingUserShift = CashierShift::where('user_id', $user->id)
                ->where('status', 'OPEN')
                ->lockForUpdate()
                ->first();

            if ($existingUserShift) {
                $errorMessage = 'Anda masih memiliki shift yang sedang aktif.';

                return;
            }

            $existingDeviceShift = CashierShift::where('device_id', $device->id)
                ->where('status', 'OPEN')
                ->with('user:id,name')
                ->lockForUpdate()
                ->first();

            if ($existingDeviceShift) {
                $holder = $existingDeviceShift->user?->name ?? 'kasir lain';
                $errorMessage = "Perangkat {$device->device_code} masih dipakai shift aktif milik {$holder}. Tutup shift tersebut lebih dahulu.";

                return;
            }

            // Cek serah terima transparan dari shift sebelumnya di perangkat yang sama
            $previousShift = $device->lastClosedShift();
            if ($previousShift && $previousShift->closing_float !== null) {
                $prevFloat = (int) round((float) $previousShift->closing_float);
                if ($openingCash !== $prevFloat && ! $handoverNote) {
                    $errorField = 'handover_note';
                    $errorMessage = 'Modal awal berbeda dari sisa kas laci shift sebelumnya (' . rupiah($prevFloat) . '). Catatan serah terima wajib diisi.';

                    return;
                }
            }

            $shift = CashierShift::create([
                'user_id' => $user->id,
                'device_id' => $device->id,
                'opened_at' => now(),
                'opening_cash' => $openingCash,
                'expected_cash' => $openingCash,
                'previous_shift_id' => $previousShift?->id,
                'handover_note' => $handoverNote,
                'status' => 'OPEN',
                'open_user_id' => $user->id,
                'open_device_id' => $device->id,
            ]);

            AuditLogger::log('SHIFT_OPEN', 'cashier_shift', $shift->id, null, [
                'device_code' => $device->device_code,
                'opening_cash' => $openingCash,
                'previous_shift_id' => $previousShift?->id,
                'previous_closing_float' => $previousShift?->closing_float !== null ? (int) round((float) $previousShift->closing_float) : null,
            ], $handoverNote, $user->id, $device->id);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage, $errorField);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Shift kasir dibuka.',
                'shift' => $shift,
            ], 201);
        }

        return back()->with('success', 'Shift kasir dibuka.');
    }

    /**
     * Ambil info shift aktif + serah terima perangkat.
     * FR-02.5: expected_cash TIDAK boleh dikirim sebelum hitung buta dikunci!
     */
    public function current(Request $request): JsonResponse
    {
        $device = current_device();
        $shift = CashierShift::where('user_id', $request->user()->id)
            ->where('status', 'OPEN')
            ->with('device:id,device_code,name')
            ->latest('opened_at')
            ->first();

        $handover = $this->handoverPayload($device);

        if (! $shift) {
            return response()->json([
                'shift' => null,
                'device' => $device ? [
                    'id' => $device->id,
                    'device_code' => $device->device_code,
                    'name' => $device->name,
                ] : null,
                'handover' => $handover,
            ]);
        }

        $blindLocked = $shift->actual_cash !== null;
        $payload = [
            'id' => $shift->id,
            'opened_at' => $shift->opened_at->format('d M Y H:i'),
            'status' => $shift->status,
            'device_code' => $shift->device?->device_code ?? $device?->device_code ?? 'DEV-01',
            'opening_cash' => (int) round((float) $shift->opening_cash),
            'blind_locked' => $blindLocked,
        ];

        // Hanya tampilkan expected_cash & ringkasan SETELAH hitung buta dikunci (FR-02.5 & 02.6)
        if ($blindLocked) {
            $summary = $shift->cashSummary();
            $payload['actual_cash'] = (int) round((float) $shift->actual_cash);
            $payload['expected_cash'] = (int) round((float) $shift->expected_cash);
            $payload['cash_difference'] = (int) round((float) $shift->cash_difference);
            $payload['cash_deposited'] = (int) round((float) ($shift->cash_deposited ?? 0));
            $payload['closing_float'] = (int) round((float) ($shift->closing_float ?? 0));
            $payload['summary'] = $summary;
        }

        return response()->json([
            'shift' => $payload,
            'device' => $device ? [
                'id' => $device->id,
                'device_code' => $device->device_code,
                'name' => $device->name,
            ] : null,
            'handover' => $handover,
        ]);
    }

    /**
     * Langkah 1 Tutup Shift (Hitung Buta — FR-02.5 & FR-02.6):
     * Kasir memasukkan uang fisik & setoran ke Owner tanpa melihat expected_cash.
     * Nilai dikunci di server. Jika selisih = 0 shift langsung ditutup; jika != 0 minta catatan selisih.
     */
    public function submitBlindCount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'cash_deposited' => ['nullable', 'numeric', 'min:0'],
            'offline_queue_count' => ['nullable', 'integer', 'min:0'],
        ], [
            'actual_cash.required' => 'Nominal uang fisik aktual wajib diisi.',
            'actual_cash.numeric' => 'Uang fisik aktual harus berupa angka.',
            'actual_cash.min' => 'Uang fisik aktual tidak boleh negatif.',
            'cash_deposited.min' => 'Setoran ke Owner tidak boleh negatif.',
        ]);

        if ((int) ($validated['offline_queue_count'] ?? 0) > 0) {
            return response()->json([
                'message' => 'Masih ada transaksi offline yang belum disinkronkan. Sinkronkan lebih dulu sebelum menutup shift.',
            ], 422);
        }

        $actualCash = (int) round((float) $validated['actual_cash']);
        $cashDeposited = (int) round((float) ($validated['cash_deposited'] ?? 0));

        if ($cashDeposited > $actualCash) {
            return response()->json([
                'message' => 'Nominal setoran ke Owner tidak boleh melebihi uang fisik aktual.',
                'errors' => ['cash_deposited' => ['Setoran tidak boleh melebihi uang fisik aktual.']],
            ], 422);
        }

        $user = $request->user();
        $result = null;
        $error = null;

        DB::transaction(function () use ($user, $actualCash, $cashDeposited, &$result, &$error) {
            $shift = CashierShift::where('user_id', $user->id)
                ->where('status', 'OPEN')
                ->latest('opened_at')
                ->lockForUpdate()
                ->first();

            if (! $shift) {
                $error = 'Tidak ada shift aktif untuk ditutup.';

                return;
            }

            if ($shift->actual_cash !== null) {
                $error = 'Nominal hitung fisik sudah dikunci dan tidak dapat diubah lagi.';

                return;
            }

            $summary = $shift->cashSummary();
            $expectedCash = $summary['expected_cash'];
            $difference = $actualCash - $expectedCash;
            $closingFloat = $actualCash - $cashDeposited;

            if ($difference === 0) {
                $shift->update([
                    'closed_at' => now(),
                    'expected_cash' => $expectedCash,
                    'actual_cash' => $actualCash,
                    'cash_difference' => 0,
                    'cash_deposited' => $cashDeposited,
                    'closing_float' => $closingFloat,
                    'status' => 'CLOSED',
                    'closed_by' => $user->id,
                    'open_user_id' => null,
                    'open_device_id' => null,
                ]);

                AuditLogger::log('SHIFT_CLOSE', 'cashier_shift', $shift->id, null, [
                    'expected_cash' => $expectedCash,
                    'actual_cash' => $actualCash,
                    'cash_difference' => 0,
                    'cash_deposited' => $cashDeposited,
                    'closing_float' => $closingFloat,
                ], null, $user->id, $shift->device_id);

                $result = [
                    'closed' => true,
                    'requires_note' => false,
                    'message' => 'Shift berhasil ditutup. Kas sesuai, sisa modal untuk shift berikutnya: ' . rupiah($closingFloat) . '.',
                    'shift' => $shift->fresh(),
                    'summary' => $summary,
                    'difference' => 0,
                    'cash_deposited' => $cashDeposited,
                    'closing_float' => $closingFloat,
                ];

                return;
            }

            // Kunci hasil hitung buta di server agar tidak dapat diubah setelah selisih terlihat
            $shift->update([
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash,
                'cash_difference' => $difference,
                'cash_deposited' => $cashDeposited,
                'closing_float' => $closingFloat,
            ]);

            $result = [
                'closed' => false,
                'requires_note' => true,
                'message' => 'Hasil hitung fisik dikunci. Terdapat selisih kas ' . rupiah($difference) . ', harap isi catatan selisih untuk menyelesaikan tutup shift.',
                'shift' => $shift->fresh(),
                'summary' => $summary,
                'difference' => $difference,
                'cash_deposited' => $cashDeposited,
                'closing_float' => $closingFloat,
            ];
        });

        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        if (! empty($result['closed'])) {
            $this->logoutAfterShiftClose($request);
            $result['logged_out'] = true;
            $result['redirect_url'] = route('login');
        }

        return response()->json($result);
    }

    /**
     * Langkah 2 Tutup Shift (atau penutupan langsung dengan catatan selisih).
     */
    public function close(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'actual_cash' => ['nullable', 'numeric', 'min:0'],
            'cash_deposited' => ['nullable', 'numeric', 'min:0'],
            'difference_note' => ['nullable', 'string', 'max:250'],
            'offline_queue_count' => ['nullable', 'integer', 'min:0'],
        ], [
            'actual_cash.numeric' => 'Uang fisik aktual harus berupa angka.',
            'actual_cash.min' => 'Uang fisik aktual tidak boleh negatif.',
            'cash_deposited.min' => 'Setoran ke Owner tidak boleh negatif.',
        ]);

        if ((int) ($validated['offline_queue_count'] ?? 0) > 0) {
            return $this->errorResponse($request, 'Masih ada transaksi offline yang belum disinkronkan. Sinkronkan lebih dulu sebelum menutup shift.');
        }

        $user = $request->user();
        $differenceNote = trim((string) ($validated['difference_note'] ?? '')) ?: null;
        $errorMessage = null;
        $errorField = 'actual_cash';
        $payload = null;

        DB::transaction(function () use ($user, $validated, $differenceNote, &$errorMessage, &$errorField, &$payload) {
            $shift = CashierShift::where('user_id', $user->id)
                ->where('status', 'OPEN')
                ->latest('opened_at')
                ->lockForUpdate()
                ->first();

            if (! $shift) {
                $errorMessage = 'Tidak ada shift aktif untuk ditutup.';

                return;
            }

            $summary = $shift->cashSummary();

            if ($shift->actual_cash !== null) {
                // Gunakan nilai yang sudah dikunci di Langkah 1 (anti manipulasi!)
                $actualCash = (int) round((float) $shift->actual_cash);
                $expectedCash = (int) round((float) $shift->expected_cash);
                $difference = (int) round((float) $shift->cash_difference);
                $cashDeposited = (int) round((float) ($shift->cash_deposited ?? 0));
                $closingFloat = (int) round((float) ($shift->closing_float ?? ($actualCash - $cashDeposited)));
            } else {
                if (! array_key_exists('actual_cash', $validated) || $validated['actual_cash'] === null) {
                    $errorMessage = 'Nominal uang fisik aktual wajib diisi.';

                    return;
                }

                $actualCash = (int) round((float) $validated['actual_cash']);
                $cashDeposited = (int) round((float) ($validated['cash_deposited'] ?? 0));
                if ($cashDeposited > $actualCash) {
                    $errorField = 'cash_deposited';
                    $errorMessage = 'Nominal setoran ke Owner tidak boleh melebihi uang fisik aktual.';

                    return;
                }

                $expectedCash = $summary['expected_cash'];
                $difference = $actualCash - $expectedCash;
                $closingFloat = $actualCash - $cashDeposited;
            }

            if ($difference !== 0 && ! $differenceNote) {
                // Kunci hasil hitung buta bila belum dikunci
                if ($shift->actual_cash === null) {
                    $shift->update([
                        'expected_cash' => $expectedCash,
                        'actual_cash' => $actualCash,
                        'cash_difference' => $difference,
                        'cash_deposited' => $cashDeposited,
                        'closing_float' => $closingFloat,
                    ]);
                }

                $errorField = 'difference_note';
                $errorMessage = 'Terdapat selisih kas (' . rupiah($difference) . '). Catatan selisih wajib diisi.';

                return;
            }

            $shift->update([
                'closed_at' => now(),
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash,
                'cash_difference' => $difference,
                'difference_note' => $differenceNote,
                'cash_deposited' => $cashDeposited,
                'closing_float' => $closingFloat,
                'status' => 'CLOSED',
                'closed_by' => $user->id,
                'open_user_id' => null,
                'open_device_id' => null,
            ]);

            AuditLogger::log('SHIFT_CLOSE', 'cashier_shift', $shift->id, null, [
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash,
                'cash_difference' => $difference,
                'cash_deposited' => $cashDeposited,
                'closing_float' => $closingFloat,
            ], $differenceNote, $user->id, $shift->device_id);

            $payload = [
                'message' => 'Shift berhasil ditutup.',
                'shift' => $shift->fresh(),
                'summary' => $summary,
                'difference' => $difference,
                'cash_deposited' => $cashDeposited,
                'closing_float' => $closingFloat,
            ];
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage, $errorField);
        }

        $this->logoutAfterShiftClose($request);

        if ($request->expectsJson()) {
            $payload['closed'] = true;
            $payload['logged_out'] = true;
            $payload['redirect_url'] = route('login');

            return response()->json($payload);
        }

        return redirect()->route('login')
            ->with('success', 'Shift ditutup (selisih kas: ' . rupiah($payload['difference']) . '). Sesi telah keluar, silakan masuk untuk kasir berikutnya.');
    }

    /**
     * Owner menutup paksa shift kasir yang lupa ditutup (FR-02.8).
     */
    public function forceClose(Request $request, CashierShift $shift): RedirectResponse
    {
        $validated = $request->validate([
            'difference_note' => ['required', 'string', 'min:5', 'max:250'],
            'actual_cash' => ['nullable', 'numeric', 'min:0'],
            'cash_deposited' => ['nullable', 'numeric', 'min:0'],
        ], [
            'difference_note.required' => 'Alasan tutup paksa wajib diisi.',
            'difference_note.min' => 'Alasan tutup paksa minimal 5 karakter.',
        ]);

        $errorMessage = null;

        DB::transaction(function () use ($shift, $validated, $request, &$errorMessage) {
            /** @var CashierShift $locked */
            $locked = CashierShift::where('id', $shift->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                $errorMessage = 'Shift tersebut sudah ditutup sebelumnya.';

                return;
            }

            $summary = $locked->cashSummary();
            $expectedCash = $summary['expected_cash'];
            $actualCash = array_key_exists('actual_cash', $validated) && $validated['actual_cash'] !== null
                ? (int) round((float) $validated['actual_cash'])
                : $expectedCash;
            $cashDeposited = min($actualCash, (int) round((float) ($validated['cash_deposited'] ?? 0)));
            $difference = $actualCash - $expectedCash;
            $closingFloat = $actualCash - $cashDeposited;

            $locked->update([
                'closed_at' => now(),
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash,
                'cash_difference' => $difference,
                'difference_note' => '[Tutup Paksa Owner] ' . trim($validated['difference_note']),
                'cash_deposited' => $cashDeposited,
                'closing_float' => $closingFloat,
                'status' => 'CLOSED',
                'closed_by' => $request->user()->id,
                'open_user_id' => null,
                'open_device_id' => null,
            ]);

            AuditLogger::log('SHIFT_FORCE_CLOSE', 'cashier_shift', $locked->id, null, [
                'shift_user_id' => $locked->user_id,
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash,
                'cash_difference' => $difference,
                'cash_deposited' => $cashDeposited,
                'closing_float' => $closingFloat,
            ], trim($validated['difference_note']));
        });

        if ($errorMessage) {
            return back()->with('error', $errorMessage);
        }

        return back()->with('success', 'Shift berhasil ditutup paksa oleh Owner dan dicatat di log audit.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function handoverPayload(?Device $device): ?array
    {
        if (! $device) {
            return null;
        }

        $prev = $device->lastClosedShift();
        if (! $prev || $prev->closing_float === null) {
            return null;
        }

        $prev->loadMissing('user:id,name');

        return [
            'previous_shift_id' => $prev->id,
            'previous_cashier' => $prev->user?->name ?? 'Kasir sebelumnya',
            'closed_at' => $prev->closed_at?->format('d/m/Y H:i'),
            'closing_float' => (int) round((float) $prev->closing_float),
            'cash_deposited' => (int) round((float) ($prev->cash_deposited ?? 0)),
        ];
    }

    private function errorResponse(Request $request, string $message, string $field = 'shift'): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'errors' => [$field => [$message]],
            ], 422);
        }

        return back()->with('error', $message);
    }

    /**
     * Keluarkan sesi pengguna secara otomatis setelah menutup shift agar kasir berikutnya langsung login.
     */
    private function logoutAfterShiftClose(Request $request): void
    {
        $deviceCode = $request->session()->get('device_code');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($deviceCode) {
            $request->session()->put('device_code', $deviceCode);
        }
    }
}
