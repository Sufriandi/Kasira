{{-- Modal Buka Shift (serah terima transparan) & Tutup Shift (hitung buta 2 langkah FR-02.5/02.6) --}}
<div
  x-data="{
    open: false,
    loading: false,
    device: null,
    handover: null,
    openingRaw: 200000,
    openingDisplay: '200.000',
    handoverNote: '',
    error: '',
    submitting: false,
    async openModal() {
      this.open = true;
      this.loading = true;
      this.error = '';
      this.handoverNote = '';
      try {
        const res = await fetch('{{ route('shifts.current') }}', { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        this.device = data.device || null;
        this.handover = data.handover || null;
        if (this.handover && typeof this.handover.closing_float === 'number') {
          this.openingRaw = this.handover.closing_float;
        } else {
          this.openingRaw = 200000;
        }
        this.openingDisplay = this.openingRaw > 0 ? window.formatDots(this.openingRaw) : '0';
      } catch {
        this.openingRaw = 200000;
        this.openingDisplay = '200.000';
      } finally {
        this.loading = false;
      }
    },
    onOpeningInput(e) {
      this.openingRaw = window.parseDots(e.target.value);
      this.openingDisplay = this.openingRaw > 0 ? window.formatDots(this.openingRaw) : '0';
    },
    get needsHandoverNote() {
      return this.handover !== null && Number(this.openingRaw) !== Number(this.handover.closing_float);
    },
    async submitOpen() {
      this.error = '';
      if (this.needsHandoverNote && !this.handoverNote.trim()) {
        this.error = 'Modal awal berbeda dari sisa kas shift sebelumnya. Wajib isi catatan serah terima.';
        return;
      }
      this.submitting = true;
      try {
        const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content');
        const res = await fetch('{{ route('shifts.open') }}', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token || '',
          },
          body: JSON.stringify({
            opening_cash: this.openingRaw,
            handover_note: this.handoverNote.trim() || null,
          }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
          this.error = data.message || 'Gagal membuka shift.';
          return;
        }
        this.open = false;
        window.location.reload();
      } catch {
        this.error = 'Tidak dapat terhubung ke server.';
      } finally {
        this.submitting = false;
      }
    }
  }"
  x-on:open-modal.window="if ($event.detail === 'open-shift-modal') openModal()"
  x-on:close-modal.window="if ($event.detail === 'open-shift-modal') open = false"
  x-on:keydown.escape.window="if (open) open = false"
  x-show="open"
  x-cloak
  class="fixed inset-0 z-50 flex items-center justify-center xs:p-4 bg-ink/25"
  role="dialog"
  aria-modal="true"
  aria-labelledby="modal-title-open-shift"
>
  <div x-on:click.outside="if (!submitting) open = false" class="w-full max-w-[480px] max-xs:max-w-none max-xs:h-[100dvh] max-xs:rounded-none bg-surface xs:border border-line xs:rounded-lg shadow-overlay flex flex-col overflow-hidden">
    <div class="flex items-center justify-between px-5 py-4 border-b border-line">
      <div>
        <h2 id="modal-title-open-shift" class="text-[18px] font-semibold text-ink">Buka Shift Kasir</h2>
        <p x-show="device" class="text-[12px] text-ink-3" x-text="'Perangkat ' + (device?.device_code || '') + ' - ' + (device?.name || '')"></p>
      </div>
      <button type="button" x-on:click="open = false" aria-label="Tutup dialog" class="inline-flex items-center justify-center size-11 -mr-2 rounded-full bg-surface-sunken text-ink-2 hover:bg-danger-bg hover:text-danger">
        <x-icon name="x" size="18" />
      </button>
    </div>

    <form x-on:submit.prevent="submitOpen()" class="p-5 space-y-4 overflow-y-auto flex-1 safe-bottom">
      <div x-show="loading" class="space-y-2 py-2">
        <div class="h-4 bg-surface-sunken rounded"></div>
        <div class="h-4 bg-surface-sunken rounded w-2/3"></div>
      </div>

      <template x-if="!loading && handover">
        <div class="p-3.5 rounded-md bg-primary-soft border border-primary-line space-y-1 text-[13px]">
          <div class="font-semibold text-primary">Serah Terima Shift Sebelumnya</div>
          <p class="text-ink-2">
            Ditutup oleh <strong class="text-ink" x-text="handover.previous_cashier"></strong> pada <span class="money" x-text="handover.closed_at"></span>.
          </p>
          <div class="flex justify-between pt-1 text-[13.5px]">
            <span class="text-ink-2">Sisa kas laci yang diserahterimakan</span>
            <span class="money font-bold text-ink" x-text="window.formatRupiah(handover.closing_float)"></span>
          </div>
          <p class="text-[12px] text-ink-3">Hitung fisik uang di laci. Jika cocok, langsung klik Buka Shift.</p>
        </div>
      </template>

      <div x-show="!loading && !handover" class="text-[13.5px] text-ink-2">
        Masukkan modal awal uang tunai yang tersedia di laci kas sebelum mulai bertransaksi.
      </div>

      <div x-show="!loading">
        <label for="shift-opening-cash" class="block text-[13px] font-medium text-ink mb-1.5">Modal awal laci kas</label>
        <div class="relative flex items-center">
          <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
          <input
            id="shift-opening-cash"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            x-model="openingDisplay"
            x-on:input="onOpeningInput($event)"
            class="manggis-input w-full pl-11 pr-3.5 text-right money font-bold text-[18px]"
          >
        </div>
      </div>

      <div x-show="!loading && needsHandoverNote" x-cloak class="space-y-1.5">
        <label for="shift-handover-note" class="block text-[13px] font-medium text-ink">
          Catatan serah terima <span class="text-danger">*</span>
        </label>
        <input
          id="shift-handover-note"
          type="text"
          x-model="handoverNote"
          placeholder="Contoh: Tambah modal dari Owner Rp100.000 / selisih hitung laci"
          class="manggis-input w-full"
        >
        <p class="text-[12px] text-warning">Nominal berbeda dari sisa kas shift sebelumnya. Catatan ini dicatat ke log audit untuk transparansi.</p>
      </div>

      <p x-show="error" x-text="error" class="text-[13px] text-danger font-medium" role="alert"></p>

      <div class="flex justify-end gap-2 pt-2">
        <x-button variant="secondary" x-on:click="open = false">Batal</x-button>
        <x-button type="submit" variant="primary" x-bind:disabled="submitting || loading">
          <span x-text="submitting ? 'Membuka...' : 'Buka Shift'"></span>
        </x-button>
      </div>
    </form>
  </div>
</div>

{{-- Modal Tutup Shift 2 Langkah (Hitung Buta FR-02.5 & FR-02.6 + Transparansi Setoran/Sisa Laci) --}}
<div
  x-data="{
    open: false,
    loading: false,
    step: 1,
    shiftInfo: null,
    actualRaw: 0,
    actualDisplay: '0',
    depositedRaw: 0,
    depositedDisplay: '0',
    differenceNote: '',
    summary: null,
    difference: 0,
    closingFloat: 0,
    closedDone: false,
    redirectUrl: '{{ route('login') }}',
    error: '',
    submitting: false,
    async openModal() {
      this.open = true;
      this.loading = true;
      this.error = '';
      this.closedDone = false;
      this.differenceNote = '';
      try {
        const res = await fetch('{{ route('shifts.current') }}', { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        this.shiftInfo = data.shift;
        if (data.shift && data.shift.blind_locked) {
          this.step = 2;
          this.actualRaw = data.shift.actual_cash || 0;
          this.actualDisplay = window.formatDots(this.actualRaw) || '0';
          this.depositedRaw = data.shift.cash_deposited || 0;
          this.depositedDisplay = window.formatDots(this.depositedRaw) || '0';
          this.summary = data.shift.summary || null;
          this.difference = data.shift.cash_difference || 0;
          this.closingFloat = data.shift.closing_float || 0;
        } else {
          this.step = 1;
          this.actualRaw = 0;
          this.actualDisplay = '0';
          this.depositedRaw = 0;
          this.depositedDisplay = '0';
          this.summary = null;
          this.difference = 0;
          this.closingFloat = 0;
        }
      } catch {
        this.error = 'Gagal memuat status shift.';
      } finally {
        this.loading = false;
      }
    },
    onActualInput(e) {
      this.actualRaw = window.parseDots(e.target.value);
      this.actualDisplay = this.actualRaw > 0 ? window.formatDots(this.actualRaw) : '0';
    },
    onDepositedInput(e) {
      this.depositedRaw = window.parseDots(e.target.value);
      this.depositedDisplay = this.depositedRaw > 0 ? window.formatDots(this.depositedRaw) : '0';
    },
    get previewFloat() {
      return Math.max(0, Number(this.actualRaw || 0) - Number(this.depositedRaw || 0));
    },
    async submitStep1() {
      this.error = '';
      if (this.$store.offlineQueue.count > 0) {
        this.error = 'Masih ada ' + this.$store.offlineQueue.count + ' transaksi offline belum disinkronkan. Sinkronkan lebih dulu sebelum menutup shift.';
        return;
      }
      if (this.depositedRaw > this.actualRaw) {
        this.error = 'Setoran ke Owner tidak boleh melebihi uang fisik di laci.';
        return;
      }
      this.submitting = true;
      try {
        const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content');
        const res = await fetch('{{ route('shifts.blind-count') }}', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token || '',
          },
          body: JSON.stringify({
            actual_cash: this.actualRaw,
            cash_deposited: this.depositedRaw,
            offline_queue_count: this.$store.offlineQueue.count,
          }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
          this.error = data.message || 'Gagal mengunci hasil hitung fisik.';
          return;
        }
        this.summary = data.summary;
        this.difference = data.difference;
        this.closingFloat = data.closing_float;
        if (data.redirect_url) this.redirectUrl = data.redirect_url;
        this.step = 2;
        if (data.closed) {
          this.closedDone = true;
        }
      } catch {
        this.error = 'Tidak dapat terhubung ke server.';
      } finally {
        this.submitting = false;
      }
    },
    async submitStep2() {
      this.error = '';
      if (this.difference !== 0 && !this.differenceNote.trim()) {
        this.error = 'Catatan penyebab selisih wajib diisi.';
        return;
      }
      this.submitting = true;
      try {
        const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content');
        const res = await fetch('{{ route('shifts.close') }}', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token || '',
          },
          body: JSON.stringify({
            difference_note: this.differenceNote.trim(),
            offline_queue_count: this.$store.offlineQueue.count,
          }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
          this.error = data.message || 'Gagal menutup shift.';
          return;
        }
        if (data.redirect_url) this.redirectUrl = data.redirect_url;
        this.closedDone = true;
      } catch {
        this.error = 'Tidak dapat terhubung ke server.';
      } finally {
        this.submitting = false;
      }
    }
  }"
  x-on:open-close-shift-modal.window="openModal()"
  x-on:keydown.escape.window="if (open && !closedDone) open = false"
  x-show="open"
  x-cloak
  class="fixed inset-0 z-50 flex items-center justify-center xs:p-4 bg-ink/25"
  role="dialog"
  aria-modal="true"
  aria-labelledby="modal-title-close-shift"
>
  <div x-on:click.outside="if (!submitting && !closedDone) open = false" class="w-full max-w-[500px] max-xs:max-w-none max-xs:h-[100dvh] max-xs:rounded-none bg-surface xs:border border-line xs:rounded-lg shadow-overlay flex flex-col overflow-hidden max-h-[100dvh] xs:max-h-[92dvh]">
    <div class="flex items-center justify-between px-5 py-4 border-b border-line shrink-0">
      <div>
        <h2 id="modal-title-close-shift" class="text-[18px] font-semibold text-ink">Tutup Shift Kasir</h2>
        <p x-show="shiftInfo" class="text-[12px] text-ink-3" x-text="'Buka ' + (shiftInfo?.opened_at || '') + ' · ' + (shiftInfo?.device_code || '')"></p>
      </div>
      <button type="button" x-show="!closedDone" x-on:click="open = false" aria-label="Tutup dialog" class="inline-flex items-center justify-center size-11 -mr-2 rounded-full bg-surface-sunken text-ink-2 hover:bg-danger-bg hover:text-danger">
        <x-icon name="x" size="18" />
      </button>
    </div>

    <div class="p-5 space-y-4 overflow-y-auto flex-1 safe-bottom">
      <div x-show="loading" class="space-y-2 py-4">
        <div class="h-4 bg-surface-sunken rounded"></div>
        <div class="h-4 bg-surface-sunken rounded w-3/4"></div>
      </div>

      {{-- LANGKAH 1: HITUNG BUTA (expected_cash disembunyikan sesuai FR-02.5) --}}
      <form x-show="!loading && step === 1" x-on:submit.prevent="submitStep1()" class="space-y-4">
        <div class="p-3.5 rounded-md bg-info-bg text-info text-[13px] leading-5">
          <strong>Hitung Buta:</strong> Hitung seluruh uang tunai fisik di laci sekarang. Kas ekspektasi sistem baru ditampilkan setelah angka hitung fisik dikunci.
        </div>

        <div x-show="$store.offlineQueue.count > 0" class="p-3.5 rounded-md bg-danger-bg text-danger text-[13px] font-medium">
          Masih ada <strong x-text="$store.offlineQueue.count"></strong> transaksi offline belum disinkronkan. Sinkronkan dulu sebelum menutup shift.
        </div>

        <div>
          <label for="actual-cash-input" class="block text-[13px] font-medium text-ink mb-1.5">Total uang fisik di laci <span class="text-danger">*</span></label>
          <div class="relative flex items-center">
            <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
            <input
              id="actual-cash-input"
              type="text"
              inputmode="numeric"
              autocomplete="off"
              x-model="actualDisplay"
              x-on:input="onActualInput($event)"
              class="manggis-input w-full pl-11 pr-3.5 text-right money font-bold text-[18px]"
            >
          </div>
        </div>

        <div>
          <label for="deposited-cash-input" class="block text-[13px] font-medium text-ink mb-1.5">Disetor ke Owner / Brankas (opsional)</label>
          <div class="relative flex items-center">
            <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
            <input
              id="deposited-cash-input"
              type="text"
              inputmode="numeric"
              autocomplete="off"
              x-model="depositedDisplay"
              x-on:input="onDepositedInput($event)"
              class="manggis-input w-full pl-11 pr-3.5 text-right money font-semibold text-[16px]"
            >
          </div>
          <p class="mt-1 text-[12px] text-ink-3">Sisa uang di laci akan otomatis menjadi modal awal shift kasir berikutnya.</p>
        </div>

        <div class="p-3.5 rounded-md bg-canvas border border-line flex items-center justify-between text-[13.5px]">
          <span class="text-ink-2">Sisa kas laci untuk shift berikutnya</span>
          <span class="money font-bold text-ink" x-text="window.formatRupiah(previewFloat)"></span>
        </div>

        <p x-show="error" x-text="error" class="text-[13px] text-danger font-medium" role="alert"></p>

        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="open = false">Batal</x-button>
          <x-button type="submit" variant="primary" x-bind:disabled="submitting || $store.offlineQueue.count > 0">
            <span x-text="submitting ? 'Menghitung...' : 'Kunci Hitung & Periksa'"></span>
          </x-button>
        </div>
      </form>

      {{-- LANGKAH 2: HASIL TERKUNCI + CATATAN SELISIH / KONFIRMASI SELESAI --}}
      <div x-show="!loading && step === 2" class="space-y-4">
        <div class="bg-surface-sunken rounded-md p-4 space-y-2 text-[13.5px]" x-show="summary">
          <div class="flex justify-between">
            <span class="text-ink-2">Modal awal shift</span>
            <span class="money font-medium" x-text="window.formatRupiah(summary?.opening_cash)"></span>
          </div>
          <div class="flex justify-between">
            <span class="text-ink-2">Penjualan tunai</span>
            <span class="money font-medium" x-text="window.formatRupiah(summary?.cash_sales)"></span>
          </div>
          <div class="flex justify-between" x-show="(summary?.kasbon_cash || 0) > 0">
            <span class="text-ink-2">DP &amp; cicilan kasbon tunai</span>
            <span class="money font-medium" x-text="window.formatRupiah(summary?.kasbon_cash)"></span>
          </div>
          <div class="flex justify-between text-danger" x-show="(summary?.cash_refunds || 0) > 0">
            <span>Pengembalian dana (VOID)</span>
            <span class="money font-medium" x-text="'-' + window.formatRupiah(summary?.cash_refunds)"></span>
          </div>
          <div class="flex justify-between pt-2 receipt-dashed font-semibold text-ink">
            <span>Kas ekspektasi sistem</span>
            <span class="money" x-text="window.formatRupiah(summary?.expected_cash)"></span>
          </div>
          <div class="flex justify-between font-semibold text-ink">
            <span>Uang fisik aktual (terkunci)</span>
            <span class="money" x-text="window.formatRupiah(actualRaw)"></span>
          </div>
          <div class="flex justify-between text-ink-2 pt-1 border-t border-line">
            <span>Disetor ke Owner</span>
            <span class="money font-medium text-ink" x-text="window.formatRupiah(depositedRaw)"></span>
          </div>
          <div class="flex justify-between font-semibold text-primary">
            <span>Sisa modal untuk shift berikutnya</span>
            <span class="money" x-text="window.formatRupiah(closingFloat)"></span>
          </div>
        </div>

        <div
          class="flex items-center justify-between px-4 py-3 rounded-md text-[14px] font-semibold"
          :class="difference === 0 ? 'bg-success-bg text-success' : 'bg-danger-bg text-danger'"
        >
          <span x-text="difference === 0 ? 'Kas cocok (selisih Rp0)' : (difference > 0 ? 'Kelebihan kas' : 'Kekurangan kas')"></span>
          <span class="money" x-text="window.formatRupiah(difference)"></span>
        </div>

        <form x-show="!closedDone" x-on:submit.prevent="submitStep2()" class="space-y-3">
          <div>
            <label for="shift-diff-note" class="block text-[13px] font-medium text-ink mb-1.5">
              Catatan penyebab selisih <span class="text-danger">*</span>
            </label>
            <textarea
              id="shift-diff-note"
              rows="2"
              x-model="differenceNote"
              required
              placeholder="Jelaskan penyebab selisih secara jujur untuk laporan Owner"
              class="manggis-input w-full py-2.5 min-h-[76px]"
            ></textarea>
          </div>
          <p x-show="error" x-text="error" class="text-[13px] text-danger font-medium" role="alert"></p>
          <div class="flex justify-end gap-2">
            <x-button type="submit" variant="primary" x-bind:disabled="submitting">
              <span x-text="submitting ? 'Menyimpan...' : 'Selesaikan Tutup Shift'"></span>
            </x-button>
          </div>
        </form>

        <div x-show="closedDone" class="space-y-3">
          <div class="p-3.5 rounded-md bg-success-bg text-success text-[13.5px] font-medium">
            Shift berhasil ditutup dan sesi akun Anda otomatis keluar. Sisa kas laci <strong class="money" x-text="window.formatRupiah(closingFloat)"></strong> siap dilanjutkan oleh kasir berikutnya saat masuk.
          </div>
          <div class="flex justify-end">
            <x-button variant="primary" x-on:click="window.location.href = redirectUrl">Selesai &amp; Keluar ke Login</x-button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
