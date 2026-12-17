@extends('layouts.admin')

@section('title', 'Riwayat Transaksi')
@section('page_title', 'Aktivitas')
@section('breadcrumb_sub', 'Riwayat')

@section('sidebar')
  <x-side-nav
    :searchAction="route('history.index')"
    :searchValue="$search"
    searchPlaceholder="Cari nomor nota atau pelanggan..."
    :items="[
      ['label' => 'Riwayat', 'icon' => 'receipt-text', 'href' => route('history.index'), 'active' => true],
      ['label' => 'Piutang', 'icon' => 'book-open-check', 'href' => route('kasbon.index'), 'active' => false],
      ['label' => 'Antrean Offline', 'icon' => 'refresh-cw', 'href' => route('sync.index'), 'active' => false],
    ]"
  />
@endsection

@section('content')
  @php $isOwner = auth()->user()->isOwner(); @endphp
  <div class="space-y-4" x-data="{
    detailTx: null,
    voidTx: null,
    openDetail(tx) {
      this.detailTx = tx;
    },
    openVoid(tx) {
      this.voidTx = tx;
      this.$dispatch('open-modal', 'history-void-modal');
    }
  }">
    {{-- Filter bar --}}
    <form method="GET" action="{{ route('history.index') }}" class="bg-surface border border-line rounded-lg p-4 grid grid-cols-1 xs:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
      <div>
        <label for="f-from" class="block text-[12px] font-medium text-ink-2 mb-1">Dari tanggal</label>
        <input id="f-from" name="date_from" type="date" value="{{ $dateFrom }}" class="manggis-input w-full">
      </div>
      <div>
        <label for="f-to" class="block text-[12px] font-medium text-ink-2 mb-1">Sampai tanggal</label>
        <input id="f-to" name="date_to" type="date" value="{{ $dateTo }}" class="manggis-input w-full">
      </div>
      <div>
        <label for="f-method" class="block text-[12px] font-medium text-ink-2 mb-1">Metode</label>
        <select id="f-method" name="payment_method" class="manggis-input w-full">
          <option value="">Semua metode</option>
          <option value="TUNAI" @selected($paymentMethod === 'TUNAI')>Tunai</option>
          <option value="QRIS" @selected($paymentMethod === 'QRIS')>QRIS</option>
          <option value="KASBON" @selected($paymentMethod === 'KASBON')>Kasbon</option>
        </select>
      </div>
      <div>
        <label for="f-pay-status" class="block text-[12px] font-medium text-ink-2 mb-1">Status bayar</label>
        <select id="f-pay-status" name="payment_status" class="manggis-input w-full">
          <option value="">Semua</option>
          <option value="LUNAS" @selected($paymentStatus === 'LUNAS')>Lunas</option>
          <option value="BELUM_LUNAS" @selected($paymentStatus === 'BELUM_LUNAS')>Belum Lunas</option>
        </select>
      </div>
      <div>
        <label for="f-sync" class="block text-[12px] font-medium text-ink-2 mb-1">Sumber</label>
        <select id="f-sync" name="sync_source" class="manggis-input w-full">
          <option value="">Semua sumber</option>
          <option value="ONLINE" @selected($syncSource === 'ONLINE')>Online</option>
          <option value="OFFLINE_SYNC" @selected($syncSource === 'OFFLINE_SYNC')>Offline</option>
        </select>
      </div>
      <div>
        <label for="f-status" class="block text-[12px] font-medium text-ink-2 mb-1">Status nota</label>
        <select id="f-status" name="status" class="manggis-input w-full">
          <option value="">Semua status</option>
          <option value="COMPLETED" @selected($status === 'COMPLETED')>Selesai</option>
          <option value="VOID" @selected($status === 'VOID')>Void</option>
        </select>
      </div>
      <div>
        <label for="f-search" class="block text-[12px] font-medium text-ink-2 mb-1">Cari nota / pelanggan</label>
        <input id="f-search" name="q" type="text" value="{{ $search }}" placeholder="INV-..." class="manggis-input w-full">
      </div>
      <div class="flex gap-2">
        <select name="per_page" aria-label="Jumlah baris" class="manggis-input w-20">
          @foreach([10, 25, 50] as $n)
            <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
          @endforeach
        </select>
        <x-button type="submit" variant="primary" class="flex-1">Filter</x-button>
      </div>
    </form>

    {{-- Data table bergaya Manggis (header pill terpisah) --}}
    <x-data-table
      :columns="[
        ['label' => '#', 'align' => 'left'],
        ['label' => 'Waktu', 'align' => 'left'],
        ['label' => 'Pelanggan & Kasir', 'align' => 'left'],
        ['label' => 'Status Nota', 'align' => 'center'],
        ['label' => 'Total', 'align' => 'right'],
        ['label' => 'Status Bayar', 'align' => 'center'],
        ['label' => 'Aksi', 'align' => 'center'],
      ]"
    >
      @forelse($transactions as $tx)
        @php
          $isVoid = $tx->status === 'VOID';
          $txJson = [
              'id' => $tx->id,
              'invoice_code' => $tx->invoice_code,
              'transacted_at' => $tx->transacted_at->translatedFormat('D, d M Y') . ' ' . $tx->transacted_at->format('H.i'),
              'cashier_name' => $tx->user?->name ?? '-',
              'customer_name' => $tx->customer_name ?: 'Pelanggan umum',
              'payment_method' => $tx->payment_method,
              'payment_status' => $tx->payment_status,
              'status' => $tx->status,
              'receipt_url' => route('history.receipt', $tx),
              'subtotal' => (int) round((float) $tx->subtotal),
              'discount_amount' => (int) round((float) $tx->discount_amount),
              'total_amount' => (int) round((float) $tx->total_amount),
              'paid_amount' => (int) round((float) $tx->paid_amount),
              'change_amount' => (int) round((float) $tx->change_amount),
              'items' => $tx->items->map(fn ($i) => [
                  'name' => $i->product_name ?: ($i->product?->name ?? 'Produk'),
                  'qty' => (int) $i->qty,
                  'unit' => $i->unit_name ?: ($i->product?->unit ?? 'pcs'),
                  'unit_price' => (int) round((float) $i->unit_price),
                  'subtotal' => (int) round((float) $i->subtotal),
              ])->values()->all(),
              'can_void' => !$isVoid && ($tx->shift === null || $tx->shift->isOpen()),
              'payments' => $tx->kasbonPayments->map(fn ($p) => [
                  'amount' => (int) round((float) $p->amount),
                  'paid_at' => $p->paid_at->format('d M Y H.i'),
                  'note' => $p->note,
              ])->values()->all(),
          ];
        @endphp
        <tr class="h-[52px] hover:bg-primary-soft/50 transition-colors {{ $isVoid ? 'text-ink-3' : 'text-ink' }}">
          <td class="px-4 font-mono text-[13px] font-medium whitespace-nowrap">{{ $tx->invoice_code }}</td>
          <td class="px-3 text-[13px] text-ink-2 whitespace-nowrap money">{{ $tx->transacted_at->format('d/m/Y H.i') }}</td>
          <td class="px-3">
            <div class="font-medium">{{ $tx->customer_name ?: 'Pelanggan umum' }}</div>
            <div class="text-[12px] text-ink-3">{{ $tx->user?->name ?? '-' }} &middot; {{ $tx->payment_method }}</div>
          </td>
          <td class="px-3 text-center">
            <div class="inline-flex items-center gap-1">
              <x-chip :status="$tx->status" />
              @if($tx->sync_source === 'OFFLINE_SYNC')
                <x-chip status="OFFLINE_SYNC" />
              @endif
            </div>
          </td>
          <td class="px-3 text-right money font-semibold {{ $isVoid ? 'line-through' : '' }}">{{ rupiah($tx->total_amount) }}</td>
          <td class="px-3 text-center"><x-chip :status="$tx->payment_status" /></td>
          <td class="px-4 text-center whitespace-nowrap">
            <div class="inline-flex items-center gap-3">
              <button type="button" x-on:click="openDetail(@js($txJson))" class="text-[13.5px] font-medium text-primary underline hover:text-primary-hover min-h-[36px] px-1">
                Detail
              </button>
              <a href="{{ route('history.receipt', $tx) }}" class="text-[13px] text-ink-2 hover:text-primary min-h-[36px] inline-flex items-center">
                Struk
              </a>
              @if($isOwner && !$isVoid && ($tx->shift === null || $tx->shift->isOpen()))
                <button type="button" x-on:click="openVoid(@js($txJson))" class="text-[13px] font-medium text-danger hover:underline min-h-[36px] px-1">
                  Batalkan
                </button>
              @endif
            </div>
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="7" class="py-10 px-4 text-center space-y-2 text-ink-2">
            <p>Tidak ada transaksi pada rentang ini. Ubah filter tanggal.</p>
            <x-button variant="secondary" :href="route('history.index')">Atur Ulang Filter</x-button>
          </td>
        </tr>
      @endforelse

      <x-slot:mobile>
        @forelse($transactions as $tx)
          @php
            $isVoid = $tx->status === 'VOID';
            $mobileVoidJson = [
                'id' => $tx->id,
                'invoice_code' => $tx->invoice_code,
                'total_amount' => (int) round((float) $tx->total_amount),
                'items' => $tx->items->map(fn ($i) => [
                    'name' => $i->product?->name ?? 'Produk',
                    'qty' => (int) $i->qty,
                    'unit' => $i->product?->unit ?? 'pcs',
                ])->values()->all(),
            ];
          @endphp
          <div class="p-4 space-y-2.5 {{ $isVoid ? 'text-ink-3' : '' }}">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="font-semibold text-ink truncate">{{ $tx->customer_name ?: 'Pelanggan umum' }}</div>
                <div class="font-mono text-[12px] text-ink-3">{{ $tx->invoice_code }}</div>
                <div class="text-[12px] text-ink-3 money">{{ $tx->transacted_at->format('d/m/Y H.i') }} &middot; {{ $tx->user?->name }}</div>
              </div>
              <div class="text-right shrink-0">
                <div class="money text-[17px] font-semibold {{ $isVoid ? 'line-through' : 'text-ink' }}">{{ rupiah($tx->total_amount) }}</div>
                <div class="mt-1"><x-chip :status="$tx->payment_status" /></div>
              </div>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
              <x-chip :status="$tx->payment_method" />
              <x-chip :status="$tx->status" />
            </div>
            <div class="flex gap-2 pt-1">
              <a href="{{ route('history.receipt', $tx) }}" class="min-h-[40px] px-3.5 inline-flex items-center rounded-full bg-surface-sunken text-[13px] font-medium text-ink">Cetak Ulang</a>
              @if($isOwner && !$isVoid)
                <button type="button" x-on:click="openVoid(@js($mobileVoidJson))" class="min-h-[40px] px-3.5 rounded-full bg-danger-bg text-danger text-[13px] font-semibold">Batalkan</button>
              @endif
            </div>
          </div>
        @empty
          <div class="p-8 text-center text-ink-2">Tidak ada transaksi pada rentang ini.</div>
        @endforelse
      </x-slot:mobile>

      @if($transactions->hasPages())
        <x-slot:pagination>{{ $transactions->links() }}</x-slot:pagination>
      @endif
    </x-data-table>

    {{-- Panel Detail Kanan 440px (design.md §8.F) --}}
    <div
      x-show="detailTx"
      x-cloak
      x-on:keydown.escape.window="detailTx = null"
      class="fixed inset-0 z-50 flex justify-end"
      role="dialog"
      aria-modal="true"
      aria-label="Detail transaksi"
    >
      <div x-on:click="detailTx = null" class="fixed inset-0 bg-ink/20" aria-hidden="true"></div>
      <aside class="relative z-10 w-full max-w-[440px] h-[100dvh] bg-surface shadow-overlay flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-line flex items-center justify-between">
          <div>
            <h2 class="text-[18px] font-semibold text-ink">Detail Nota</h2>
            <p class="font-mono text-[12px] text-ink-3" x-text="detailTx?.invoice_code"></p>
          </div>
          <button type="button" x-on:click="detailTx = null" aria-label="Tutup detail" class="size-11 rounded-full bg-surface-sunken text-ink-2 flex items-center justify-center">
            <x-icon name="x" size="18" />
          </button>
        </div>

        <template x-if="detailTx">
          <div class="p-5 overflow-y-auto flex-1 space-y-4 text-[14px]">
            <div class="p-4 rounded-md bg-canvas space-y-1.5">
              <div class="flex justify-between"><span class="text-ink-2">Waktu</span><span class="money font-medium" x-text="detailTx.transacted_at"></span></div>
              <div class="flex justify-between"><span class="text-ink-2">Kasir</span><span class="font-medium" x-text="detailTx.cashier_name"></span></div>
              <div class="flex justify-between"><span class="text-ink-2">Pelanggan</span><span class="font-medium" x-text="detailTx.customer_name"></span></div>
              <div class="flex justify-between"><span class="text-ink-2">Metode</span><span class="font-medium" x-text="detailTx.payment_method"></span></div>
            </div>

            <div class="divide-y divide-line border border-line rounded-md">
              <template x-for="(item, i) in detailTx.items" :key="i">
                <div class="p-3.5 flex justify-between gap-2">
                  <div>
                    <div class="font-medium text-ink" x-text="item.name"></div>
                    <div class="text-[12px] text-ink-3 money" x-text="item.qty + ' ' + item.unit + ' x ' + window.formatRupiah(item.unit_price)"></div>
                  </div>
                  <div class="money font-semibold" x-text="window.formatRupiah(item.subtotal)"></div>
                </div>
              </template>
            </div>

            <div class="space-y-1.5 pt-2 receipt-dashed">
              <div class="flex justify-between"><span class="text-ink-2">Subtotal</span><span class="money" x-text="window.formatRupiah(detailTx.subtotal)"></span></div>
              <div class="flex justify-between"><span class="text-ink-2">Diskon</span><span class="money text-success" x-text="detailTx.discount_amount > 0 ? '-' + window.formatRupiah(detailTx.discount_amount) : 'Rp0'"></span></div>
              <div class="flex justify-between text-[16px] font-bold pt-2 border-t border-line"><span>Total</span><span class="money" x-text="window.formatRupiah(detailTx.total_amount)"></span></div>
              <div class="flex justify-between"><span class="text-ink-2">Dibayar</span><span class="money" x-text="window.formatRupiah(detailTx.paid_amount)"></span></div>
              <div class="flex justify-between"><span class="text-ink-2">Kembalian</span><span class="money" x-text="window.formatRupiah(detailTx.change_amount)"></span></div>
            </div>

            <template x-if="detailTx.payments && detailTx.payments.length > 0">
              <div class="pt-2 border-t border-line space-y-1.5">
                <div class="font-semibold text-ink">Riwayat pembayaran</div>
                <template x-for="(p, idx) in detailTx.payments" :key="idx">
                  <div class="flex justify-between text-[13px] text-ink-2">
                    <span x-text="p.paid_at + (p.note ? ' (' + p.note + ')' : '')"></span>
                    <span class="money font-semibold text-ink" x-text="window.formatRupiah(p.amount)"></span>
                  </div>
                </template>
              </div>
            </template>
          </div>
        </template>

        <div class="p-4 border-t border-line flex gap-2 safe-bottom" x-show="detailTx">
          <a :href="detailTx?.receipt_url" class="flex-1 min-h-[44px] rounded-full border border-ink bg-surface text-ink text-[14px] font-medium inline-flex items-center justify-center gap-2 hover:bg-surface-sunken">
            <x-icon name="printer" size="18" />
            <span>Cetak Ulang</span>
          </a>
          @if($isOwner)
            <button
              type="button"
              x-show="detailTx && detailTx.status === 'COMPLETED'"
              x-on:click="openVoid(detailTx); detailTx = null"
              class="min-h-[44px] px-5 rounded-full bg-danger text-white text-[14px] font-semibold"
            >Void</button>
          @endif
        </div>
      </aside>
    </div>

    {{-- Modal Konfirmasi VOID --}}
    @if($isOwner)
      <x-modal name="history-void-modal" title="Batalkan Transaksi (Void)">
        <template x-if="voidTx">
          <form method="POST" :action="'/riwayat/' + voidTx.id + '/void'" class="space-y-4">
            @csrf
            <p class="text-[14px] text-ink">
              Anda akan membatalkan nota <strong class="font-mono" x-text="voidTx.invoice_code"></strong> senilai <strong class="money" x-text="window.formatRupiah(voidTx.total_amount)"></strong>.
            </p>
            <div class="border border-line rounded-md divide-y divide-line max-h-48 overflow-y-auto">
              <template x-for="(item, idx) in voidTx.items" :key="idx">
                <div class="px-3.5 py-2.5 flex justify-between text-[13.5px]">
                  <span x-text="item.name"></span>
                  <span class="font-semibold text-success money" x-text="'+' + item.qty + ' ' + item.unit"></span>
                </div>
              </template>
            </div>
            <div>
              <label for="void-reason-input" class="block text-[13px] font-medium text-ink mb-1.5">Alasan pembatalan (dicatat di log audit)</label>
              <input id="void-reason-input" name="void_reason" type="text" required minlength="3" placeholder="Contoh: Salah input item / pelanggan batal beli" class="manggis-input w-full">
            </div>
            <div class="p-3.5 rounded-md bg-danger-bg text-danger text-[13.5px] font-medium">
              Stok setiap item akan dikembalikan dan dana pembayaran dibalik pada shift aktif. Tindakan ini tidak dapat diurungkan.
            </div>
            <div class="flex justify-end gap-2 pt-1">
              <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'history-void-modal')">Batal</x-button>
              <x-button type="submit" variant="danger">Batalkan Transaksi</x-button>
            </div>
          </form>
        </template>
      </x-modal>
    @endif
  </div>
@endsection
