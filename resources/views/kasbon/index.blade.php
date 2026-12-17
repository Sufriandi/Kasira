@extends('layouts.admin')

@section('title', 'Piutang & Kasbon')
@section('page_title', 'Aktivitas')
@section('breadcrumb_sub', 'Piutang')

@section('sidebar')
  <x-side-nav
    :searchAction="route('kasbon.index')"
    :searchValue="$search"
    searchPlaceholder="Cari nama pelanggan atau nota..."
    :items="[
      ['label' => 'Riwayat', 'icon' => 'receipt-text', 'href' => route('history.index'), 'active' => false],
      ['label' => 'Piutang', 'icon' => 'book-open-check', 'href' => route('kasbon.index'), 'active' => true, 'badge' => $kasbons->total()],
      ['label' => 'Antrean Offline', 'icon' => 'refresh-cw', 'href' => route('sync.index'), 'active' => false],
    ]"
  />
@endsection

@section('content')
  <div class="space-y-4" x-data="{
    payTarget: { id: null, invoice_code: '', customer_name: '', total_amount: 0, paid_amount: 0, remaining: 0 },
    payAmount: 0,
    payDisplay: '0',
    payNote: '',
    openPay(item) {
      this.payTarget = { ...item };
      this.payAmount = item.remaining;
      this.payDisplay = item.remaining > 0 ? window.formatDots(item.remaining) : '0';
      this.payNote = '';
      this.$dispatch('open-modal', 'kasbon-pay-modal');
    },
    onPayInput(e) {
      this.payAmount = window.parseDots(e.target.value);
      this.payDisplay = this.payAmount > 0 ? window.formatDots(this.payAmount) : '0';
    },
    get payInvalid() {
      return this.payAmount <= 0 || this.payAmount > this.payTarget.remaining;
    }
  }">
    {{-- Header ringkasan piutang --}}
    <div class="bg-surface border border-line rounded-lg p-5 flex flex-wrap items-center justify-between gap-4">
      <div>
        <div class="text-[13px] font-medium text-ink-2">Total piutang aktif</div>
        <div class="mt-1 text-[32px] leading-10 font-semibold money text-danger">{{ rupiah($totalOutstanding) }}</div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <x-chip variant="warning" :label="$kasbons->total() . ' piutang aktif'" />
        <form method="GET" action="{{ route('kasbon.index') }}" class="flex items-center gap-2">
          <label for="kasbon-q" class="sr-only">Cari pelanggan</label>
          <input id="kasbon-q" name="q" type="text" value="{{ $search }}" placeholder="Cari pelanggan..." class="manggis-input w-48 sm:w-56">
          <x-button type="submit" variant="secondary">Cari</x-button>
        </form>
      </div>
    </div>

    {{-- Baris daftar gaya Billing Queue (design.md §7.11) --}}
    <div class="bg-surface border border-line rounded-lg divide-y divide-line overflow-hidden">
      @forelse($kasbons as $k)
        @php $remaining = (int) round($k->remainingDebt()); @endphp
        <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-primary-soft/40 transition-colors">
          <div class="min-w-0 space-y-1">
            <div class="text-[16px] leading-6 font-semibold text-ink truncate">{{ $k->customer_name }}</div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-ink-2">
              <span class="font-mono">{{ $k->invoice_code }}</span>
              <span class="money">{{ $k->transacted_at->translatedFormat('D, d M Y') }} &middot; {{ $k->transacted_at->format('H.i') }}</span>
            </div>
            <div class="text-[12.5px] text-ink-3 money">
              Tagihan {{ rupiah($k->total_amount) }} &middot; Terbayar {{ rupiah($k->paid_amount) }} ({{ $k->kasbonPayments->count() }}x)
            </div>
          </div>

          <div class="flex sm:flex-col items-center sm:items-end justify-between gap-2 shrink-0">
            <div class="text-left sm:text-right">
              <div class="text-[20px] leading-7 font-semibold text-danger money">{{ rupiah($remaining) }}</div>
              <div class="mt-0.5"><x-chip :status="$k->payment_status" /></div>
            </div>
            <div class="flex items-center gap-2">
              <x-button variant="ghost" :href="route('history.receipt', $k)" class="min-h-[40px] px-3.5 text-[13px]">Struk</x-button>
              <x-button
                variant="primary"
                class="min-h-[40px] px-4 text-[13px]"
                x-on:click="openPay(@js([
                  'id' => $k->id,
                  'invoice_code' => $k->invoice_code,
                  'customer_name' => $k->customer_name,
                  'total_amount' => (int) round((float) $k->total_amount),
                  'paid_amount' => (int) round((float) $k->paid_amount),
                  'remaining' => $remaining,
                ]))"
              >Terima Cicilan</x-button>
            </div>
          </div>
        </div>
      @empty
        <div class="p-10 text-center space-y-3">
          <p class="text-[14px] text-ink-2">Tidak ada piutang kasbon yang belum lunas.</p>
          <x-button variant="secondary" :href="route('pos.index')">Kembali ke Kasir</x-button>
        </div>
      @endforelse

      @if($kasbons->hasPages())
        <div class="px-4 py-3">{{ $kasbons->links() }}</div>
      @endif
    </div>

    {{-- Modal Terima Cicilan --}}
    <x-modal name="kasbon-pay-modal" title="Terima Cicilan Kasbon">
      <form method="POST" :action="'/kasbon/' + payTarget.id + '/bayar'" class="space-y-4">
        @csrf
        <div class="p-4 rounded-md bg-canvas space-y-1.5 text-[14px]">
          <div class="flex justify-between"><span class="text-ink-2">Pelanggan</span><span class="font-semibold text-ink" x-text="payTarget.customer_name"></span></div>
          <div class="flex justify-between"><span class="text-ink-2">No. Nota</span><span class="font-mono" x-text="payTarget.invoice_code"></span></div>
          <div class="flex justify-between pt-2 receipt-dashed font-semibold">
            <span>Sisa utang</span>
            <span class="money text-danger" x-text="window.formatRupiah(payTarget.remaining)"></span>
          </div>
        </div>

        <div>
          <label for="kasbon-pay-amount" class="block text-[13px] font-medium text-ink mb-1.5">Nominal pembayaran</label>
          <div class="relative flex items-center">
            <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
            <input
              id="kasbon-pay-amount"
              type="text"
              inputmode="numeric"
              autocomplete="off"
              x-model="payDisplay"
              x-on:input="onPayInput($event)"
              class="manggis-input w-full pl-11 pr-4 text-right money font-bold text-[18px]"
            >
            <input type="hidden" name="amount" x-bind:value="payAmount">
          </div>
          <p x-show="payAmount <= 0" class="mt-1 text-[12.5px] text-danger">Nominal harus lebih dari Rp0.</p>
          <p x-show="payAmount > payTarget.remaining" class="mt-1 text-[12.5px] text-danger">Nominal melebihi sisa utang.</p>
        </div>

        <div>
          <label for="kasbon-pay-note" class="block text-[13px] font-medium text-ink mb-1.5">Catatan (opsional)</label>
          <input id="kasbon-pay-note" name="note" type="text" x-model="payNote" placeholder="Contoh: Cicilan tahap 2" class="manggis-input w-full">
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'kasbon-pay-modal')">Batal</x-button>
          <x-button type="submit" variant="primary" x-bind:disabled="payInvalid">Simpan Pembayaran</x-button>
        </div>
      </form>
    </x-modal>
  </div>
@endsection
