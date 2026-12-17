@extends('layouts.admin')

@section('title', 'Sinkronisasi Antrean')
@section('page_title', 'Aktivitas')
@section('breadcrumb_sub', 'Antrean Offline')

@section('sidebar')
  <x-side-nav
    :items="[
      ['label' => 'Riwayat', 'icon' => 'receipt-text', 'href' => route('history.index'), 'active' => false],
      ['label' => 'Piutang', 'icon' => 'book-open-check', 'href' => route('kasbon.index'), 'active' => false],
      ['label' => 'Antrean Offline', 'icon' => 'refresh-cw', 'href' => route('sync.index'), 'active' => true],
    ]"
  />
@endsection

@section('content')
  <div class="space-y-4" x-data="syncPage(@js(['syncUrl' => route('pos.sync')]))">
    <div class="bg-surface border border-line rounded-lg p-5 flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-[18px] font-semibold text-ink">Antrean Transaksi Perangkat</h2>
        <p class="text-[13.5px] text-ink-2">Transaksi yang dicatat saat offline menunggu dikirim ke server.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span x-show="syncing" x-text="progressText" class="text-[13px] font-medium text-info"></span>
        <x-button
          variant="primary"
          x-on:click="syncAll()"
          x-bind:disabled="syncing || $store.connection.isOffline || queueItems.length === 0"
        >
          <x-icon name="refresh-cw" size="18" />
          <span x-text="syncing ? 'Menyinkronkan...' : 'Sinkronkan Sekarang'"></span>
        </x-button>
      </div>
    </div>

    <div x-show="$store.connection.isOffline && queueItems.length > 0" x-cloak class="p-3.5 rounded-md bg-warning-bg text-warning text-[13.5px] font-medium">
      Tombol sinkronisasi aktif setelah koneksi kembali Online.
    </div>

    <template x-if="lastResults.length > 0">
      <div class="bg-surface border border-line rounded-lg p-4 space-y-2">
        <h3 class="text-[15px] font-semibold text-ink">Hasil sinkronisasi terakhir</h3>
        <div class="divide-y divide-line">
          <template x-for="res in lastResults" :key="res.invoice_code">
            <div class="py-2.5 flex flex-wrap items-center justify-between gap-2 text-[13.5px]">
              <span class="font-mono font-medium text-ink" x-text="res.invoice_code"></span>
              <div class="flex items-center gap-2">
                <span class="text-ink-2" x-text="res.reason"></span>
                <span
                  class="inline-flex items-center h-6 px-3 rounded-sm text-[12px] font-medium"
                  :class="{
                    'bg-success-bg text-success': res.status === 'synced',
                    'bg-info-bg text-info': res.status === 'skipped',
                    'bg-danger-bg text-danger': res.status === 'failed'
                  }"
                  x-text="res.status === 'synced' ? 'Diterima' : (res.status === 'skipped' ? 'Sudah Ada' : 'Ditolak')"
                ></span>
              </div>
            </div>
          </template>
        </div>
      </div>
    </template>

    <div class="bg-surface border border-line rounded-lg overflow-hidden">
      <template x-if="queueItems.length === 0">
        <div class="p-10 text-center space-y-3">
          <p class="text-[14px] text-ink-2">Tidak ada transaksi offline yang menunggu sinkronisasi.</p>
          <x-button variant="secondary" :href="route('pos.index')">Kembali ke Kasir</x-button>
        </div>
      </template>

      <template x-if="queueItems.length > 0">
        <div class="divide-y divide-line">
          <template x-for="item in queueItems" :key="item.invoice_code">
            <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-primary-soft/40">
              <div class="space-y-1">
                <div class="font-mono text-[14px] font-semibold text-ink" x-text="item.invoice_code"></div>
                <div class="text-[13px] text-ink-2" x-text="(item.display_time || item.transacted_at) + ' · ' + item.payment_method"></div>
                <p x-show="item.sync_error" x-text="item.sync_error" class="text-[12.5px] text-danger font-medium"></p>
              </div>
              <div class="flex items-center justify-between sm:justify-end gap-3">
                <span class="money text-[17px] font-semibold text-ink" x-text="window.formatRupiah(item.total_amount)"></span>
                <span class="inline-flex items-center h-6 px-3 rounded-sm text-[12px] font-medium" :class="item.sync_error ? 'bg-danger-bg text-danger' : 'bg-warning-bg text-warning'" x-text="item.sync_error ? 'Ditolak' : 'Menunggu'"></span>
                @if(auth()->user()->isOwner())
                  <button type="button" x-on:click="removeFailedItem(item.invoice_code)" class="min-h-[38px] px-3 rounded-full bg-danger-bg text-danger text-[12.5px] font-medium hover:bg-danger hover:text-white">Hapus</button>
                @endif
              </div>
            </div>
          </template>
        </div>
      </template>
    </div>
  </div>
@endsection
