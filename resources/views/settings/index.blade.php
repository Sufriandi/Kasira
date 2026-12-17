@extends('layouts.admin')

@section('title', 'Pengaturan Toko')
@section('page_title', 'Pengaturan')

@section('content')
  @php $isOwner = auth()->user()->isOwner(); @endphp
  <div class="max-w-3xl">
    <div class="bg-surface border border-line rounded-lg p-5 sm:p-6">
      <div class="flex items-center justify-between gap-2 pb-4 border-b border-line">
        <div>
          <h2 class="text-[18px] font-semibold text-ink">Identitas Toko, Struk &amp; Keamanan</h2>
          <p class="text-[13.5px] text-ink-2">Pengaturan ini tersimpan di basis data dan berlaku untuk semua perangkat kasir.</p>
        </div>
        @if(!$isOwner)
          <x-chip variant="neutral" label="Hanya Baca" />
        @endif
      </div>

      <form method="POST" action="{{ route('settings.update') }}" class="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
        @csrf
        @method('PUT')
        <div>
          <label for="store_name" class="block text-[13px] font-medium text-ink mb-1.5">Nama toko</label>
          <input id="store_name" name="store_name" type="text" required @disabled(!$isOwner) value="{{ old('store_name', $settings['store_name']) }}" class="manggis-input w-full disabled:bg-surface-sunken">
          @error('store_name')<p class="mt-1 text-[12.5px] text-danger">{{ $message }}</p>@enderror
        </div>
        <div>
          <label for="store_phone" class="block text-[13px] font-medium text-ink mb-1.5">Nomor telepon</label>
          <input id="store_phone" name="store_phone" type="text" required @disabled(!$isOwner) value="{{ old('store_phone', $settings['store_phone']) }}" class="manggis-input w-full disabled:bg-surface-sunken">
          @error('store_phone')<p class="mt-1 text-[12.5px] text-danger">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
          <label for="store_address" class="block text-[13px] font-medium text-ink mb-1.5">Alamat toko</label>
          <input id="store_address" name="store_address" type="text" required @disabled(!$isOwner) value="{{ old('store_address', $settings['store_address']) }}" class="manggis-input w-full disabled:bg-surface-sunken">
          @error('store_address')<p class="mt-1 text-[12.5px] text-danger">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
          <label for="receipt_footer" class="block text-[13px] font-medium text-ink mb-1.5">Catatan kaki struk</label>
          <input id="receipt_footer" name="receipt_footer" type="text" required @disabled(!$isOwner) value="{{ old('receipt_footer', $settings['receipt_footer']) }}" class="manggis-input w-full disabled:bg-surface-sunken">
          @error('receipt_footer')<p class="mt-1 text-[12.5px] text-danger">{{ $message }}</p>@enderror
        </div>

        <div class="sm:col-span-2 pt-3 border-t border-line">
          <h3 class="text-[15px] font-semibold text-ink">Operasional Kasir</h3>
        </div>

        <div>
          <label for="tax_rate" class="block text-[13px] font-medium text-ink mb-1.5">Tarif pajak penjualan (%)</label>
          <input id="tax_rate" name="tax_rate" type="number" min="0" max="50" step="1" @disabled(!$isOwner) value="{{ old('tax_rate', (int) round($settings['tax_rate'] ?? 0)) }}" class="manggis-input w-full text-right money disabled:bg-surface-sunken">
          <p class="mt-1 text-[12px] text-ink-3">Isi 0 jika harga sudah termasuk pajak atau non-PKP.</p>
          @error('tax_rate')<p class="mt-1 text-[12.5px] text-danger">{{ $message }}</p>@enderror
        </div>

        <div>
          <label for="receipt_width" class="block text-[13px] font-medium text-ink mb-1.5">Lebar kertas printer thermal</label>
          <select id="receipt_width" name="receipt_width" @disabled(!$isOwner) class="manggis-input w-full disabled:bg-surface-sunken">
            <option value="58" @selected((int) old('receipt_width', $settings['receipt_width'] ?? 58) === 58)>58 mm (standar UMKM)</option>
            <option value="80" @selected((int) old('receipt_width', $settings['receipt_width'] ?? 58) === 80)>80 mm</option>
          </select>
        </div>

        <div>
          <label for="idle_lock_minutes" class="block text-[13px] font-medium text-ink mb-1.5">Kunci layar otomatis (menit)</label>
          <input id="idle_lock_minutes" name="idle_lock_minutes" type="number" min="1" max="120" step="1" @disabled(!$isOwner) value="{{ old('idle_lock_minutes', (int) ($settings['idle_lock_minutes'] ?? 15)) }}" class="manggis-input w-full text-right money disabled:bg-surface-sunken">
          <p class="mt-1 text-[12px] text-ink-3">Keranjang kasir tetap utuh saat layar terkunci.</p>
        </div>

        <div>
          <label for="offline_max_queue" class="block text-[13px] font-medium text-ink mb-1.5">Batas antrean offline per perangkat</label>
          <input id="offline_max_queue" name="offline_max_queue" type="number" min="10" max="1000" step="1" @disabled(!$isOwner) value="{{ old('offline_max_queue', (int) ($settings['offline_max_queue'] ?? 200)) }}" class="manggis-input w-full text-right money disabled:bg-surface-sunken">
        </div>

        @if($isOwner)
          <div class="sm:col-span-2 pt-2 flex justify-end">
            <x-button type="submit" variant="primary">Simpan Perubahan</x-button>
          </div>
        @else
          <p class="sm:col-span-2 text-[13px] text-ink-3">Halaman pengaturan hanya dapat diubah oleh Owner.</p>
        @endif
      </form>
    </div>
  </div>
@endsection
