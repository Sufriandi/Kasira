@extends('layouts.admin')

@section('title', 'Struk ' . $transaction->invoice_code)
@section('page_title', 'Aktivitas')
@section('breadcrumb_sub', 'Cetak Struk')

@section('content')
  <div
    class="max-w-xl mx-auto space-y-4"
    x-data="{ receipt: @js($receipt), widthMm: '58mm' }"
    x-on:keydown.window="
      if (($event.ctrlKey || $event.metaKey) && $event.key.toLowerCase() === 'p') {
        $event.preventDefault();
        window.print();
      }
    "
  >
    <div class="flex flex-wrap items-center justify-between gap-2">
      <x-button variant="secondary" :href="Route::has('history.index') ? route('history.index') : route('pos.index')">
        Kembali
      </x-button>

      <div class="flex items-center gap-2">
        <div class="inline-flex bg-surface border border-line rounded-full p-1">
          <button type="button" x-on:click="widthMm = '58mm'; document.documentElement.style.setProperty('--receipt-print-width', '58mm')" class="min-h-[36px] px-3 rounded-full text-[13px] font-medium" :class="widthMm === '58mm' ? 'bg-primary text-white' : 'text-ink-2'">58 mm</button>
          <button type="button" x-on:click="widthMm = '80mm'; document.documentElement.style.setProperty('--receipt-print-width', '80mm')" class="min-h-[36px] px-3 rounded-full text-[13px] font-medium" :class="widthMm === '80mm' ? 'bg-primary text-white' : 'text-ink-2'">80 mm</button>
        </div>

        <x-button variant="primary" onclick="window.print()">
          <x-icon name="printer" size="18" />
          <span>Cetak Struk</span>
        </x-button>
      </div>
    </div>

    <div class="bg-surface border border-line rounded-lg p-5 flex justify-center">
      @include('components.receipt-content', ['storeSettings' => $storeSettings, 'isCopy' => true])
    </div>
  </div>
@endsection
