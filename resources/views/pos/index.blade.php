@extends('layouts.pos')

@section('title', 'Kasir')

@section('content')
  <div
    x-data="posTerminal(@js([
      'categories' => $categories->map(fn($c) => ['id' => $c->id, 'name' => $c->name, 'products_count' => $c->products_count])->values(),
      'products' => $products,
      'hasActiveShift' => (bool) $activeShift,
      'isOwner' => auth()->user()->isOwner(),
      'taxRate' => (float) ($storeSettings['tax_rate'] ?? 0),
      'deviceCode' => $currentDevice?->device_code ?? 'DEV-01',
      'shiftId' => $activeShift?->id,
      'cashierName' => auth()->user()->name,
      'checkoutUrl' => route('pos.checkout'),
      'productsUrl' => route('pos.products'),
    ]))"
    x-on:keydown.window="
      if ($event.key === 'F2') {
        $event.preventDefault();
        $refs.searchInput?.focus();
      } else if ($event.key === 'F4') {
        $event.preventDefault();
        holdCurrentCart();
      } else if ($event.key === 'F8') {
        $event.preventDefault();
        openDiscountModal();
      } else if ($event.key === 'F9') {
        $event.preventDefault();
        openPayModal();
      } else if ($event.key === 'Escape') {
        if (payModalOpen) { payModalOpen = false; }
        else if (discountModalOpen) { discountModalOpen = false; }
        else if (receiptModalOpen) { receiptModalOpen = false; }
        else if (sheetOpen) { sheetOpen = false; }
        else if (heldDrawerOpen) { heldDrawerOpen = false; }
      } else if (($event.ctrlKey || $event.metaKey) && $event.key.toLowerCase() === 'p' && receiptModalOpen) {
        $event.preventDefault();
        printReceipt();
      }
    "
    class="pos-shell"
  >
    {{-- KIRI: Area Katalog Fluid --}}
    <div class="min-w-0 flex flex-col min-h-0 h-full">
      {{-- Topbar POS bergaya pill (design.md §6.1 & §7.2) --}}
      <header class="px-4 pt-3.5 pb-2 flex items-center justify-between gap-2 flex-wrap shrink-0">
        <div class="flex items-center gap-2 flex-wrap">
          <button
            type="button"
            x-on:click="$store.drawer.toggle()"
            aria-label="Buka menu navigasi"
            class="size-12 rounded-full bg-surface border border-line text-ink flex items-center justify-center shrink-0 hover:border-primary-line hover:bg-primary-soft hover:text-primary transition-colors"
          >
            <x-icon name="menu" size="20" />
          </button>

          <div class="hidden sm:flex items-center gap-1.5">
            <x-pill icon="calendar" iconBg="bg-primary-soft text-primary">{{ now()->translatedFormat('D, d M Y') }}</x-pill>
            <span class="text-ink-3 text-[14px]" aria-hidden="true">-</span>
            <x-pill icon="clock" iconBg="bg-primary-soft text-primary" class="money">{{ now()->format('H.i') }}</x-pill>
          </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          {{-- Indikator koneksi + tombol Sinkron langsung di sebelahnya --}}
          <div class="inline-flex items-center gap-1.5">
            <button
              type="button"
              x-on:click="$store.connection.toggleManualOffline()"
              class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[48px] px-3 sm:px-4 rounded-full bg-surface border border-line text-[13px] sm:text-[14px] font-medium hover:border-primary-line transition-colors"
              aria-live="polite"
            >
              <span class="size-2.5 rounded-full" :class="$store.connection.isOnline ? 'bg-success' : 'bg-warning'" aria-hidden="true"></span>
              <span :class="$store.connection.isOnline ? 'text-success' : 'text-warning'" x-text="$store.connection.isOnline ? 'Online' : 'Offline'">Online</span>
            </button>

            <button
              type="button"
              x-on:click="$store.offlineQueue.syncAll('{{ route('pos.sync') }}')"
              :disabled="$store.offlineQueue.syncing || $store.connection.isOffline || $store.offlineQueue.count === 0"
              class="inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[48px] px-3 sm:px-4 rounded-full border text-[13px] sm:text-[14px] font-medium transition-colors disabled:opacity-50"
              :class="$store.offlineQueue.count > 0 && $store.connection.isOnline
                ? 'bg-primary text-white border-primary hover:bg-primary-hover'
                : 'bg-surface text-ink-2 border-line'"
              aria-label="Sinkronkan antrean transaksi offline"
            >
              <x-icon name="refresh-cw" size="16" x-bind:class="$store.offlineQueue.syncing ? 'animate-spin' : ''" />
              <span class="hidden sm:inline" x-text="$store.offlineQueue.syncing ? 'Menyinkron...' : 'Sinkron'">Sinkron</span>
              <span
                x-show="$store.offlineQueue.count > 0"
                x-cloak
                class="min-w-[20px] h-5 px-1.5 rounded-full text-[11.5px] font-bold flex items-center justify-center money"
                :class="$store.connection.isOnline ? 'bg-white text-primary' : 'bg-warning-bg text-warning'"
                x-text="$store.offlineQueue.count"
              ></span>
            </button>
          </div>

          {{-- Pill Shift + Tombol Power --}}
          <div class="inline-flex items-center bg-surface border border-line rounded-full p-1 pl-3 gap-2">
            @if($activeShift)
              <span class="hidden xs:inline-flex items-center gap-1.5 text-[13px] font-medium text-success whitespace-nowrap">
                <span class="size-2 rounded-full bg-success" aria-hidden="true"></span>
                <span>Shift Buka</span>
              </span>
              <button
                type="button"
                x-on:click="$dispatch('open-close-shift-modal')"
                aria-label="Tutup shift kasir"
                title="Tutup shift"
                class="size-10 rounded-full bg-danger-bg text-danger flex items-center justify-center hover:bg-danger hover:text-white transition-colors"
              >
                <x-icon name="power" size="18" />
              </button>
            @else
              <span class="hidden xs:inline-flex items-center gap-1.5 text-[13px] font-medium text-danger whitespace-nowrap">
                <span class="size-2 rounded-full bg-danger" aria-hidden="true"></span>
                <span>Shift Tutup</span>
              </span>
              <button
                type="button"
                x-on:click="$dispatch('open-modal', 'open-shift-modal')"
                aria-label="Buka shift kasir"
                title="Buka shift"
                class="size-10 rounded-full bg-primary text-white flex items-center justify-center hover:bg-primary-hover transition-colors"
              >
                <x-icon name="power" size="18" />
              </button>
            @endif
          </div>
        </div>
      </header>

      {{-- Banner peringatan offline / shift belum buka --}}
      <div class="px-4 space-y-2 shrink-0">
        <div
          x-show="$store.connection.isOffline"
          x-cloak
          class="px-4 py-2.5 rounded-md bg-warning-bg text-warning text-[13px] font-medium flex flex-wrap items-center justify-between gap-2"
        >
          <span>Mode offline: hanya pembayaran Tunai yang aktif. Transaksi disimpan di perangkat ini.</span>
          <a href="{{ route('sync.index') }}" class="underline font-semibold">Lihat antrean</a>
        </div>

        @if(!$activeShift)
          <div class="px-4 py-3 rounded-md bg-danger-bg text-danger flex flex-wrap items-center justify-between gap-3" role="alert">
            <div class="text-[13.5px]">
              <strong class="font-semibold">Shift belum dibuka.</strong> Buka shift dengan modal awal sebelum mulai berjualan.
            </div>
            <x-button variant="primary" x-on:click="$dispatch('open-modal', 'open-shift-modal')">
              Buka Shift
            </x-button>
          </div>
        @endif
      </div>

      {{-- Deretan Kartu Kategori 128x120px scroll horizontal (design.md §7.3) --}}
      <div class="px-4 pt-3 shrink-0">
        <div class="flex items-center gap-3 overflow-x-auto no-scrollbar pb-1" role="tablist" aria-label="Kategori produk">
          <button
            type="button"
            role="tab"
            :aria-selected="selectedCategory === 'all'"
            x-on:click="selectedCategory = 'all'"
            class="w-[128px] h-[112px] shrink-0 rounded-md p-3 flex flex-col justify-between text-left transition-all duration-150 border"
            :class="selectedCategory === 'all' ? 'border-[1.5px] border-primary bg-primary-soft' : 'border-line bg-surface hover:border-primary-line'"
          >
            <span class="size-10 rounded-full flex items-center justify-center" :class="selectedCategory === 'all' ? 'bg-primary text-white' : 'bg-surface-sunken text-ink-2'">
              <x-icon name="layers" size="20" />
            </span>
            <div>
              <div class="text-[15px] leading-5 font-medium text-ink truncate">Semua</div>
              <div class="text-[12px] text-ink-3" x-text="products.length + ' produk'"></div>
            </div>
          </button>

          <template x-for="cat in categories" :key="cat.id">
            <button
              type="button"
              role="tab"
              :aria-selected="String(selectedCategory) === String(cat.id)"
              x-on:click="selectedCategory = cat.id"
              class="w-[128px] h-[112px] shrink-0 rounded-md p-3 flex flex-col justify-between text-left transition-all duration-150 border"
              :class="String(selectedCategory) === String(cat.id) ? 'border-[1.5px] border-primary bg-primary-soft' : 'border-line bg-surface hover:border-primary-line'"
            >
              <span class="size-10 rounded-full flex items-center justify-center" :class="String(selectedCategory) === String(cat.id) ? 'bg-primary text-white' : 'bg-surface-sunken text-ink-2'">
                <x-icon name="package" size="20" />
              </span>
              <div class="min-w-0">
                <div class="text-[15px] leading-5 font-medium text-ink truncate" x-text="cat.name"></div>
                <div class="text-[12px] text-ink-3" x-text="cat.products_count + ' produk'"></div>
              </div>
            </button>
          </template>
        </div>
      </div>

      {{-- Kolom Pencarian Pill 52px (design.md §7.4) --}}
      <div class="px-4 pt-3 shrink-0">
        <div class="relative flex items-center">
          <label for="pos-search" class="sr-only">Cari nama, SKU, atau scan barcode</label>
          <input
            id="pos-search"
            x-ref="searchInput"
            type="text"
            x-model="search"
            x-on:keydown.enter.prevent="onSearchEnter()"
            placeholder="Cari nama, SKU, atau scan barcode... (F2)"
            class="w-full h-[52px] pl-5 pr-24 rounded-full bg-surface border border-line text-[14px] text-ink placeholder:text-ink-3 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
          >
          <button
            type="button"
            x-show="search.length > 0"
            x-cloak
            x-on:click="search = ''; $refs.searchInput?.focus()"
            aria-label="Bersihkan pencarian"
            class="absolute right-14 size-9 rounded-full text-ink-3 hover:bg-surface-sunken flex items-center justify-center"
          >
            <x-icon name="x" size="16" />
          </button>
          <button
            type="button"
            x-on:click="onSearchEnter()"
            aria-label="Cari produk"
            class="absolute right-1.5 size-10 rounded-full bg-surface-sunken text-ink hover:bg-primary hover:text-white flex items-center justify-center transition-colors"
          >
            <x-icon name="search" size="19" />
          </button>
        </div>
      </div>

      {{-- Area Scroll Grid Produk (hanya grid ini yang scroll pada >=900px) --}}
      <div class="flex-1 min-h-0 overflow-y-auto px-4 pt-4 pb-28 pos:pb-20">
        <div class="product-grid" x-show="filteredProducts.length > 0">
          <template x-for="product in filteredProducts" :key="product.id">
            <button
              type="button"
              x-on:click="addProduct(product)"
              :disabled="product.stock <= 0"
              class="relative flex flex-col text-left bg-surface rounded-lg p-2 transition-all duration-150 border active:scale-[.98] disabled:opacity-70"
              :class="cartQty(product.id) > 0 ? 'border-2 border-primary' : 'border-line hover:border-primary-line'"
            >
              <div class="relative w-full aspect-[4/3] rounded-md bg-surface-sunken overflow-hidden flex items-center justify-center p-2" :class="product.stock <= 0 ? 'opacity-40' : ''">
                <template x-if="product.image_url">
                  <img :src="product.image_url" :alt="product.name" width="160" height="120" class="w-full h-full object-contain">
                </template>
                <template x-if="!product.image_url">
                  <span
                    class="size-14 rounded-md flex items-center justify-center text-[18px] font-semibold"
                    :class="categoryChipClass(product.category_id)"
                    x-text="product.initials"
                  ></span>
                </template>

                <span
                  x-show="cartQty(product.id) > 0"
                  x-cloak
                  class="absolute top-2 right-2 min-w-[26px] h-[26px] px-1.5 rounded-full bg-primary text-white text-[12px] font-semibold flex items-center justify-center money"
                  x-text="cartQty(product.id)"
                ></span>
              </div>

              <div class="mt-2.5 px-1 flex-1 flex flex-col justify-between gap-2">
                <div class="text-[15px] leading-[21px] font-medium text-ink line-clamp-2" x-text="product.name"></div>
                <div class="space-y-1">
                  <div class="flex items-center justify-between gap-1.5">
                    <template x-if="product.stock <= 0">
                      <span class="inline-flex items-center h-6 px-2.5 rounded-sm bg-danger-bg text-danger text-[12px] font-medium">Habis</span>
                    </template>
                    <template x-if="product.stock > 0 && product.stock <= product.min_stock">
                      <span class="inline-flex items-center h-6 px-2.5 rounded-sm bg-warning-bg text-warning text-[12px] font-medium" x-text="'Sisa ' + product.stock"></span>
                    </template>
                    <template x-if="product.stock > product.min_stock">
                      <span
                        class="inline-flex items-center h-6 px-2.5 rounded-sm text-[12px] font-medium max-w-[96px] truncate"
                        :class="categoryChipClass(product.category_id)"
                        x-text="product.category_name"
                      ></span>
                    </template>
                    <span class="money text-[15px] font-semibold text-ink shrink-0" x-text="window.formatRupiah(product.sell_price)"></span>
                  </div>
                  <div class="text-[12px] leading-4 text-ink-3" x-text="'Stok ' + product.stock + ' ' + product.unit"></div>
                </div>
              </div>
            </button>
          </template>
        </div>

        {{-- State pencarian kosong (design.md §9) --}}
        <div x-show="filteredProducts.length === 0" x-cloak class="bg-surface border border-line rounded-lg p-8 text-center space-y-3">
          <p class="text-[14px] text-ink-2">
            Tidak ada produk <span x-show="search" class="font-semibold text-ink" x-text="'\'' + search + '\''"></span>. Periksa ejaan atau SKU.
          </p>
          <x-button variant="secondary" x-on:click="search = ''; selectedCategory = 'all'">
            Tampilkan Semua Produk
          </x-button>
        </div>
      </div>

      {{-- Tombol mengambang Nota Ditahan kiri bawah (design.md §7.7) --}}
      <div class="hidden pos:flex items-center gap-2 fixed bottom-4 left-4 z-20">
        <button
          type="button"
          x-on:click="heldDrawerOpen = !heldDrawerOpen"
          class="min-h-[48px] pl-4 pr-2 rounded-full bg-primary text-white shadow-float flex items-center gap-3 text-[14px] font-medium hover:bg-primary-hover transition-colors"
        >
          <span>Nota Ditahan</span>
          <span class="min-w-[32px] h-8 px-2 rounded-full bg-white text-primary text-[13px] font-bold flex items-center justify-center money" x-text="heldCarts.length">0</span>
        </button>
      </div>

      {{-- Strip Kartu Nota Ditahan (muncul di bawah katalog saat dibuka, di atas bar bawah pada <900px) --}}
      <div
        x-show="heldDrawerOpen"
        x-cloak
        class="fixed pos:absolute inset-x-0 bottom-[74px] pos:bottom-16 z-40 bg-surface border-t border-line shadow-overlay p-4 space-y-3"
      >
        <div class="flex items-center justify-between gap-2 flex-wrap">
          <div class="flex items-center gap-2">
            <h2 class="text-[16px] font-semibold text-ink">Nota Ditahan</h2>
            <span class="px-2.5 py-0.5 rounded-sm bg-info-bg text-info text-[12px] font-medium" x-text="heldCarts.length + ' nota'"></span>
          </div>
          <div class="flex items-center gap-2">
            <input
              type="text"
              x-model="heldSearch"
              placeholder="Cari nota ditahan..."
              class="h-10 px-3.5 rounded-full bg-surface-sunken text-[13px] text-ink placeholder:text-ink-3 focus:outline-none focus:ring-2 focus:ring-primary/25"
            >
            <button type="button" x-on:click="heldDrawerOpen = false" aria-label="Tutup strip nota ditahan" class="size-10 rounded-full bg-surface-sunken text-ink-2 flex items-center justify-center">
              <x-icon name="x" size="18" />
            </button>
          </div>
        </div>

        <template x-if="filteredHeldCarts.length === 0">
          <p class="text-[13.5px] text-ink-3 py-4 text-center">Belum ada nota yang ditahan.</p>
        </template>

        <div class="flex gap-3 overflow-x-auto pb-1" x-show="filteredHeldCarts.length > 0">
          <template x-for="held in filteredHeldCarts" :key="held.id">
            <div class="w-[224px] shrink-0 bg-canvas border border-line rounded-md p-3 flex flex-col justify-between gap-2.5">
              <div>
                <div class="flex items-start justify-between gap-2">
                  <div class="font-semibold text-[14px] text-ink truncate" x-text="held.customerName"></div>
                  <span class="px-2 py-0.5 rounded-sm bg-info-bg text-info text-[11px] font-medium shrink-0">Ditahan</span>
                </div>
                <div class="text-[12px] text-ink-3 money" x-text="held.time"></div>
                <ul class="mt-2 space-y-0.5 text-[12px] text-ink-2">
                  <template x-for="(it, idx) in held.items.slice(0, 4)" :key="idx">
                    <li class="flex justify-between gap-1">
                      <span class="truncate" x-text="it.qty + 'x ' + it.name"></span>
                    </li>
                  </template>
                </ul>
              </div>
              <div class="pt-2 border-t border-line space-y-2">
                <div class="flex justify-between text-[12.5px]">
                  <span class="text-ink-3" x-text="held.totalItems + ' barang'"></span>
                  <span class="font-semibold text-ink money" x-text="window.formatRupiah(held.totalAmount)"></span>
                </div>
                <x-button variant="primary" class="w-full min-h-[38px] text-[13px]" x-on:click="resumeHeldCart(held.id)">Lanjutkan</x-button>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>

    {{-- BAR BAWAH (<900px): jumlah barang, total, tombol Nota & Bayar (selalu terjangkau) --}}
    <div class="pos:hidden fixed inset-x-0 bottom-0 z-30 bg-surface border-t border-line shadow-float px-4 py-2.5 safe-bottom flex items-center justify-between gap-3">
      <button type="button" x-on:click="sheetOpen = true" class="text-left min-w-0 flex-1">
        <div class="text-[12px] text-ink-3"><span class="font-semibold text-primary" x-text="totalItemsCount">0</span> barang di nota &middot; Ketuk untuk ubah</div>
        <div class="text-[20px] leading-7 font-bold text-ink money" x-text="window.formatRupiah(totalAmount)" aria-live="polite">Rp0</div>
      </button>
      <x-button variant="primary" class="min-w-[132px] min-h-[48px]" x-bind:disabled="cart.length === 0 || !hasActiveShift" x-on:click="openPayModal()">
        Bayar
      </x-button>
    </div>

    {{-- Backdrop Bottom Sheet (<900px) --}}
    <div
      x-show="sheetOpen"
      x-cloak
      x-on:click="sheetOpen = false"
      class="pos:hidden fixed inset-0 z-40 bg-ink/25"
      aria-hidden="true"
    ></div>

    {{-- KANAN (>=900px): Panel Nota Fluid | (<900px): Bottom Sheet --}}
    <div
      :class="sheetOpen ? 'translate-y-0' : 'translate-y-full pos:translate-y-0'"
      class="fixed pos:static inset-x-0 bottom-0 z-50 pos:z-10 h-[86dvh] pos:h-full rounded-t-[20px] pos:rounded-none overflow-hidden transition-transform duration-200 shadow-overlay pos:shadow-none"
    >
      <x-receipt-panel>
        <x-slot:header>
          <div class="flex items-center justify-between gap-2">
            <button
              type="button"
              x-on:click="holdCurrentCart()"
              aria-label="Tahan nota saat ini"
              title="Tahan Nota (F4)"
              class="relative size-11 rounded-full bg-surface-sunken text-ink flex items-center justify-center hover:bg-primary-soft hover:text-primary shrink-0"
            >
              <x-icon name="pause-circle" size="20" />
              <span x-show="heldCarts.length > 0" x-cloak class="absolute top-1.5 right-1.5 size-2.5 rounded-full bg-primary" aria-hidden="true"></span>
            </button>

            <div class="text-center min-w-0 flex-1">
              <h2 class="text-[18px] leading-6 font-semibold text-ink truncate" x-text="customerName.trim() || 'Pelanggan umum'"></h2>
              <div class="text-[12px] text-ink-3 money" x-text="previewInvoice"></div>
            </div>

            <div class="flex items-center gap-1 shrink-0">
              <button
                type="button"
                x-on:click="editingCustomer = !editingCustomer"
                aria-label="Ubah nama pelanggan"
                class="size-11 rounded-full bg-surface-sunken text-ink flex items-center justify-center hover:bg-primary-soft hover:text-primary"
              >
                <x-icon name="pencil" size="18" />
              </button>
              <button
                type="button"
                x-on:click="sheetOpen = false"
                aria-label="Tutup panel nota"
                class="pos:hidden size-11 rounded-full bg-danger-bg text-danger flex items-center justify-center"
              >
                <x-icon name="x" size="18" />
              </button>
            </div>
          </div>

          <div>
            <label for="nota-customer" class="sr-only">Pilih atau tulis nama pelanggan</label>
            <input
              id="nota-customer"
              type="text"
              x-model="customerName"
              x-on:input="persistCart()"
              placeholder="Pelanggan umum (wajib diisi untuk Kasbon)"
              class="w-full h-11 px-4 rounded-full bg-surface-sunken text-[13.5px] text-ink placeholder:text-ink-3 focus:outline-none focus:ring-2 focus:ring-primary/25"
            >
          </div>
        </x-slot:header>

        <x-slot:items>
          <template x-if="cart.length === 0">
            <div class="h-full min-h-[200px] flex flex-col items-center justify-center text-center px-4 py-10">
              <span class="size-14 rounded-full bg-surface-sunken text-ink-3 flex items-center justify-center mb-3">
                <x-icon name="shopping-basket" size="26" />
              </span>
              <p class="text-[14px] text-ink-2">Belum ada barang. Pilih produk atau scan barcode.</p>
            </div>
          </template>

          <div>
            <template x-for="item in cart" :key="item.key">
              <div
                class="py-3 flex gap-3 items-start receipt-dashed first:border-t-0 rounded-md transition-colors"
                :class="lastAddedKey === item.key ? 'cart-line-flash' : ''"
              >
                <div class="w-[76px] h-[60px] rounded-md bg-surface-sunken shrink-0 overflow-hidden flex items-center justify-center p-1">
                  <template x-if="item.image_url">
                    <img :src="item.image_url" :alt="item.name" width="76" height="60" class="w-full h-full object-contain">
                  </template>
                  <template x-if="!item.image_url">
                    <span class="size-10 rounded-sm flex items-center justify-center text-[13px] font-semibold" :class="categoryChipClass(item.category_id)" x-text="item.initials"></span>
                  </template>
                </div>

                <div class="min-w-0 flex-1 flex flex-col justify-between gap-2">
                  <div>
                    <div class="text-[14px] leading-5 font-medium text-ink line-clamp-2" x-text="item.name"></div>
                    <div class="text-[12px] text-ink-3 money" x-text="window.formatRupiah(item.sell_price) + ' / ' + item.unit"></div>
                    <template x-if="(productById(item.product_id)?.units || []).length > 0">
                      <select
                        :aria-label="'Satuan ' + item.name"
                        :value="item.product_unit_id || ''"
                        x-on:change="changeLineUnit(item.key, $event.target.value)"
                        class="mt-1 h-8 px-2.5 rounded-full bg-surface-sunken border border-line text-[12px] font-medium text-ink focus:outline-none focus:border-primary"
                      >
                        <option value="" x-text="productById(item.product_id)?.unit + ' (1)'"></option>
                        <template x-for="u in (productById(item.product_id)?.units || [])" :key="u.id">
                          <option :value="u.id" x-text="u.name + ' (isi ' + u.conversion + ' - ' + window.formatRupiah(u.sell_price) + ')'"></option>
                        </template>
                      </select>
                    </template>
                  </div>

                  <div class="flex items-center justify-between gap-2">
                    <span class="text-[14px] font-semibold text-ink money" x-text="window.formatRupiah(item.sell_price * item.qty)"></span>

                    <div class="inline-flex items-center gap-1 bg-surface-sunken rounded-full p-1">
                      <button
                        type="button"
                        x-on:click="decrementQty(item.key)"
                        :aria-label="item.qty === 1 ? 'Hapus ' + item.name : 'Kurangi jumlah ' + item.name"
                        class="size-9 rounded-full bg-surface text-ink flex items-center justify-center hover:bg-danger-bg hover:text-danger transition-colors"
                      >
                        <template x-if="item.qty === 1">
                          <x-icon name="trash-2" size="15" />
                        </template>
                        <template x-if="item.qty > 1">
                          <x-icon name="minus" size="15" />
                        </template>
                      </button>
                      <span class="min-w-[28px] text-center text-[14px] font-semibold money" x-text="item.qty"></span>
                      <button
                        type="button"
                        x-on:click="incrementQty(item.key)"
                        :disabled="usedBaseQtyForProduct(item.product_id) + (item.conversion || 1) > (productById(item.product_id)?.stock ?? item.stock)"
                        :aria-label="'Tambah jumlah ' + item.name"
                        class="size-9 rounded-full bg-surface text-ink flex items-center justify-center hover:bg-primary hover:text-white disabled:opacity-40 transition-colors"
                      >
                        <x-icon name="plus" size="15" />
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </template>
          </div>
        </x-slot:items>

        <x-slot:summary>
          {{-- Ringkasan dengan kolom Rp terpisah dan angka rata kanan (design.md §7.6) --}}
          <div class="space-y-1.5 text-[14px]">
            <div class="grid grid-cols-[1fr_auto_auto] gap-x-2 items-baseline">
              <span class="text-ink-2">Subtotal</span>
              <span class="text-ink-3 text-[13px]">Rp</span>
              <span class="money text-right font-medium text-ink min-w-[76px]" x-text="window.formatDots(subtotal) || '0'">0</span>
            </div>

            <template x-if="discountAmount > 0">
              <div class="grid grid-cols-[1fr_auto_auto] gap-x-2 items-baseline text-success">
                <span>Diskon</span>
                <span class="text-[13px]">-Rp</span>
                <span class="money text-right font-medium min-w-[76px]" x-text="window.formatDots(discountAmount)">0</span>
              </div>
            </template>

            <template x-if="taxAmount > 0">
              <div class="grid grid-cols-[1fr_auto_auto] gap-x-2 items-baseline text-ink-2">
                <span x-text="'Pajak (' + taxRate + '%)'"></span>
                <span class="text-[13px]">Rp</span>
                <span class="money text-right font-medium text-ink min-w-[76px]" x-text="window.formatDots(taxAmount)">0</span>
              </div>
            </template>

            <div class="grid grid-cols-[1fr_auto_auto] gap-x-2 items-baseline pt-2 receipt-dashed">
              <span class="text-[16px] font-bold text-ink">TOTAL</span>
              <span class="text-[15px] font-bold text-ink">Rp</span>
              <span class="money text-right text-[20px] leading-7 font-bold text-ink min-w-[76px]" aria-live="polite" x-text="window.formatDots(totalAmount) || '0'">0</span>
            </div>
          </div>

          {{-- Pill aksi: Diskon hanya untuk Owner, Metode Bayar untuk semua --}}
          <div class="grid gap-2 pt-1 {{ auth()->user()->isOwner() ? 'grid-cols-2' : 'grid-cols-1' }}">
            @if(auth()->user()->isOwner())
              <button
                type="button"
                x-on:click="openDiscountModal()"
                :disabled="cart.length === 0"
                class="min-h-[44px] px-3 rounded-full text-[13.5px] font-medium flex items-center justify-center gap-1.5 transition-colors border disabled:opacity-50"
                :class="discountAmount > 0 ? 'bg-success-bg border-success text-success' : 'bg-surface-sunken border-transparent text-ink hover:border-primary-line'"
              >
                <x-icon name="tag" size="16" />
                <span x-text="discountAmount > 0 ? 'Diskon diterapkan' : 'Diskon (F8)'"></span>
              </button>
            @endif

            <button
              type="button"
              x-on:click="openPayModal()"
              :disabled="cart.length === 0"
              class="min-h-[44px] px-3 rounded-full text-[13.5px] font-medium flex items-center justify-center gap-1.5 transition-colors border disabled:opacity-50"
              :class="paymentMethod ? 'bg-primary-soft border-primary text-primary' : 'bg-surface-sunken border-transparent text-ink'"
            >
              <x-icon name="wallet" size="16" />
              <span x-text="paymentMethod === 'TUNAI' ? 'Metode: Tunai' : (paymentMethod === 'QRIS' ? 'Metode: QRIS' : 'Metode: Kasbon')"></span>
            </button>
          </div>
        </x-slot:summary>

        <x-slot:footer>
          <x-button
            variant="pay"
            x-on:click="openPayModal()"
            x-bind:disabled="cart.length === 0 || !hasActiveShift || Boolean(discountError)"
          >
            <span x-text="cart.length > 0 ? 'Bayar ' + window.formatRupiah(totalAmount) + ' (F9)' : 'Bayar (F9)'"></span>
          </x-button>
        </x-slot:footer>
      </x-receipt-panel>
    </div>

    {{-- Modal Diskon --}}
    <div
      x-show="discountModalOpen"
      x-cloak
      class="fixed inset-0 z-50 flex items-center justify-center xs:p-4 bg-ink/20"
      role="dialog"
      aria-modal="true"
      aria-labelledby="discount-modal-title"
    >
      <div x-on:click.outside="discountModalOpen = false" class="w-full max-w-[440px] max-xs:max-w-none max-xs:h-[100dvh] max-xs:rounded-none bg-surface xs:border border-line xs:rounded-lg shadow-overlay overflow-hidden flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-line">
          <h2 id="discount-modal-title" class="text-[18px] font-semibold text-ink">Atur Diskon Nota</h2>
          <button type="button" x-on:click="discountModalOpen = false" aria-label="Tutup dialog diskon" class="size-11 -mr-2 rounded-full bg-surface-sunken text-ink-2 flex items-center justify-center">
            <x-icon name="x" size="18" />
          </button>
        </div>

        <div class="p-5 space-y-4 flex-1">
          <div class="flex justify-between text-[14px] text-ink-2">
            <span>Subtotal nota</span>
            <span class="money font-semibold text-ink" x-text="window.formatRupiah(subtotal)"></span>
          </div>

          <div>
            <label for="pos-discount-input" class="block text-[13px] font-medium text-ink mb-1.5">Nominal diskon</label>
            <div class="relative flex items-center">
              <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
              <input
                id="pos-discount-input"
                type="text"
                inputmode="numeric"
                autocomplete="off"
                x-model="discountDisplay"
                x-on:input="onDiscountInput($event)"
                :aria-invalid="discountError ? 'true' : 'false'"
                class="manggis-input w-full pl-11 pr-3.5 text-right money font-semibold text-[18px]"
              >
            </div>
            <p x-show="discountError" x-text="discountError" class="mt-1.5 text-[13px] text-danger font-medium" role="alert"></p>
          </div>

          <div>
            <label for="pos-discount-reason" class="block text-[13px] font-medium text-ink mb-1.5">Alasan diskon (dicatat di log audit)</label>
            <input
              id="pos-discount-reason"
              type="text"
              x-model="discountReason"
              placeholder="Contoh: Pembelian grosir / pelanggan tetap"
              class="manggis-input w-full"
            >
          </div>
        </div>

        <div class="px-5 py-4 border-t border-line flex justify-between gap-2 safe-bottom">
          <x-button variant="ghost" x-on:click="clearDiscount()">Hapus Diskon</x-button>
          <x-button variant="primary" x-on:click="applyDiscount()" x-bind:disabled="Boolean(discountError)">Terapkan</x-button>
        </div>
      </div>
    </div>

    {{-- Modal Pembayaran dua kolom berdampingan (kiri form & kembalian, kanan numpad angka) --}}
    <div
      x-show="payModalOpen"
      x-cloak
      class="fixed inset-0 z-50 flex items-center justify-center xs:p-4 bg-ink/25"
      role="dialog"
      aria-modal="true"
      aria-labelledby="pay-modal-title"
    >
      <div x-on:click.outside="if (!submitting) payModalOpen = false" class="w-full max-w-[760px] max-xs:max-w-none max-xs:h-[100dvh] max-xs:rounded-none bg-surface xs:border border-line xs:rounded-lg shadow-overlay overflow-hidden flex flex-col max-h-[100dvh] xs:max-h-[92dvh]">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-line shrink-0">
          <div class="flex items-baseline gap-3 flex-wrap">
            <h2 id="pay-modal-title" class="text-[18px] font-semibold text-ink">Pembayaran</h2>
            <span class="text-[13px] text-ink-3">Total: <strong class="text-ink money text-[16px]" x-text="window.formatRupiah(totalAmount)"></strong></span>
          </div>
          <button type="button" x-on:click="payModalOpen = false" aria-label="Tutup dialog pembayaran" class="size-11 -mr-2 rounded-full bg-surface-sunken text-ink-2 flex items-center justify-center hover:bg-danger-bg hover:text-danger">
            <x-icon name="x" size="18" />
          </button>
        </div>

        <div class="p-5 overflow-y-auto flex-1 grid grid-cols-1 md:grid-cols-[1fr_256px] gap-5 items-start">
          {{-- Kolom Kiri: Total, Metode, Input & Kembalian --}}
          <div class="space-y-4">
            <div class="px-4 py-3 bg-canvas rounded-md flex items-center justify-between gap-2">
              <span class="text-[13px] font-medium text-ink-2">Total tagihan</span>
              <span class="text-[30px] sm:text-[34px] leading-10 font-bold text-ink money" x-text="window.formatRupiah(totalAmount)"></span>
            </div>

            <div class="grid grid-cols-3 gap-2" role="tablist" aria-label="Metode pembayaran">
              <button
                type="button"
                role="tab"
                :aria-selected="paymentMethod === 'TUNAI'"
                x-on:click="paymentMethod = 'TUNAI'; paymentError = ''"
                class="min-h-[44px] rounded-full text-[14px] font-medium border transition-colors"
                :class="paymentMethod === 'TUNAI' ? 'bg-primary-soft border-[1.5px] border-primary text-primary font-semibold' : 'bg-surface-sunken border-transparent text-ink'"
              >Tunai</button>

              <button
                type="button"
                role="tab"
                :aria-selected="paymentMethod === 'QRIS'"
                :disabled="$store.connection.isOffline"
                x-on:click="paymentMethod = 'QRIS'; paymentError = ''"
                class="min-h-[44px] rounded-full text-[14px] font-medium border transition-colors disabled:opacity-50"
                :class="paymentMethod === 'QRIS' ? 'bg-primary-soft border-[1.5px] border-primary text-primary font-semibold' : 'bg-surface-sunken border-transparent text-ink'"
              >QRIS</button>

              <button
                type="button"
                role="tab"
                :aria-selected="paymentMethod === 'KASBON'"
                :disabled="$store.connection.isOffline"
                x-on:click="paymentMethod = 'KASBON'; paymentError = ''"
                class="min-h-[44px] rounded-full text-[14px] font-medium border transition-colors disabled:opacity-50"
                :class="paymentMethod === 'KASBON' ? 'bg-primary-soft border-[1.5px] border-primary text-primary font-semibold' : 'bg-surface-sunken border-transparent text-ink'"
              >Kasbon</button>
            </div>

            <p x-show="$store.connection.isOffline" class="text-[12.5px] text-warning bg-warning-bg px-3.5 py-2 rounded-md">
              QRIS dan Kasbon nonaktif saat offline. Hanya pembayaran Tunai yang tersedia.
            </p>

            {{-- Form Tunai --}}
            <div x-show="paymentMethod === 'TUNAI'" class="space-y-3">
              <div>
                <label for="pay-cash-input" class="block text-[13px] font-medium text-ink mb-1.5">Uang diterima</label>
                <div class="relative flex items-center">
                  <span class="absolute left-3.5 text-[15px] font-semibold text-ink-2 pointer-events-none">Rp</span>
                  <input
                    id="pay-cash-input"
                    type="text"
                    inputmode="numeric"
                    autocomplete="off"
                    x-model="paidDisplay"
                    x-on:input="onPaidInput($event)"
                    class="manggis-input w-full pl-11 pr-4 text-right money text-[22px] font-bold"
                  >
                </div>
              </div>

              <div class="flex flex-wrap gap-2">
                <button type="button" x-on:click="setExactCash()" class="min-h-[40px] px-3.5 rounded-full bg-primary-soft text-primary text-[13px] font-semibold">Uang pas</button>
                <button type="button" x-on:click="setQuickCash(20000)" class="min-h-[40px] px-3.5 rounded-full bg-surface-sunken text-ink text-[13px] font-medium hover:bg-primary-soft hover:text-primary money">20.000</button>
                <button type="button" x-on:click="setQuickCash(50000)" class="min-h-[40px] px-3.5 rounded-full bg-surface-sunken text-ink text-[13px] font-medium hover:bg-primary-soft hover:text-primary money">50.000</button>
                <button type="button" x-on:click="setQuickCash(100000)" class="min-h-[40px] px-3.5 rounded-full bg-surface-sunken text-ink text-[13px] font-medium hover:bg-primary-soft hover:text-primary money">100.000</button>
              </div>

              <div class="p-3.5 rounded-md flex items-center justify-between" :class="changeOrDebt >= 0 ? 'bg-success-bg text-success' : 'bg-danger-bg text-danger'" aria-live="polite">
                <span class="text-[14px] font-semibold" x-text="changeOrDebt >= 0 ? 'Kembalian' : 'Kurang bayar'"></span>
                <span class="text-[26px] leading-8 font-bold money" x-text="window.formatRupiah(Math.abs(changeOrDebt))"></span>
              </div>
            </div>

            {{-- Form QRIS --}}
            <div x-show="paymentMethod === 'QRIS'" class="space-y-3">
              <div class="p-4 rounded-md bg-canvas text-center space-y-1.5">
                <div class="text-[14px] font-semibold text-ink">Cek dana masuk di aplikasi merchant, bukan di layar pelanggan.</div>
                <div class="text-[13px] text-ink-2">Nominal tepat <strong class="money text-ink" x-text="window.formatRupiah(totalAmount)"></strong> &middot; Kembalian Rp0</div>
              </div>
              <div>
                <label for="pay-qris-ref" class="block text-[13px] font-medium text-ink mb-1.5">Nomor referensi QRIS (opsional, direkomendasikan)</label>
                <input id="pay-qris-ref" type="text" x-model="qrisReferenceNo" placeholder="Contoh: QRIS-20261217-001" class="manggis-input w-full font-mono">
                <p class="mt-1 text-[12px] text-ink-3">Nomor referensi unik mencegah bukti bayar dipakai dua kali.</p>
              </div>
            </div>

            {{-- Form Kasbon --}}
            <div x-show="paymentMethod === 'KASBON'" class="space-y-3">
              <div>
                <label for="pay-kasbon-customer" class="block text-[13px] font-medium text-ink mb-1.5">Nama pelanggan <span class="text-danger">*</span></label>
                <input id="pay-kasbon-customer" type="text" x-model="customerName" placeholder="Nama lengkap pelanggan" class="manggis-input w-full">
              </div>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label for="pay-kasbon-dp" class="block text-[13px] font-medium text-ink mb-1.5">Bayar di muka / DP</label>
                  <div class="relative flex items-center">
                    <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
                    <input
                      id="pay-kasbon-dp"
                      type="text"
                      inputmode="numeric"
                      autocomplete="off"
                      x-model="dpDisplay"
                      x-on:input="onDpInput($event)"
                      class="manggis-input w-full pl-11 pr-4 text-right money font-bold text-[18px]"
                    >
                  </div>
                </div>
                <div>
                  <label for="pay-kasbon-due" class="block text-[13px] font-medium text-ink mb-1.5">Jatuh tempo (opsional)</label>
                  <input id="pay-kasbon-due" type="date" x-model="dueDate" class="manggis-input w-full">
                </div>
              </div>
              <div x-show="dpRaw > 0" class="flex items-center gap-2 text-[13px]">
                <span class="text-ink-2">Metode DP:</span>
                <button type="button" x-on:click="dpMethod = 'TUNAI'" class="min-h-[34px] px-3 rounded-full border font-medium" :class="dpMethod === 'TUNAI' ? 'bg-primary-soft border-primary text-primary' : 'bg-surface-sunken border-transparent text-ink'">Tunai</button>
                <button type="button" x-on:click="dpMethod = 'QRIS'" class="min-h-[34px] px-3 rounded-full border font-medium" :class="dpMethod === 'QRIS' ? 'bg-primary-soft border-primary text-primary' : 'bg-surface-sunken border-transparent text-ink'">QRIS</button>
              </div>
              <div class="p-3.5 rounded-md bg-warning-bg text-warning flex items-center justify-between">
                <span class="text-[14px] font-semibold">Sisa utang</span>
                <span class="text-[24px] font-bold money" x-text="window.formatRupiah(changeOrDebt)"></span>
              </div>
            </div>

            <p x-show="paymentError" x-text="paymentError" class="text-[13px] text-danger font-semibold" role="alert"></p>
          </div>

          {{-- Kolom Kanan: Numpad Angka Bersebelahan --}}
          <div class="flex flex-col gap-2.5 md:border-l md:border-line md:pl-5">
            <div class="text-[12px] font-medium text-ink-3">Papan angka</div>
            <div class="grid grid-cols-3 gap-2">
              @foreach(['7','8','9','4','5','6','1','2','3','0','000'] as $key)
                <button
                  type="button"
                  x-on:click="keypadPress('{{ $key }}')"
                  :disabled="paymentMethod === 'QRIS'"
                  class="h-[52px] rounded-md bg-surface-sunken text-[17px] font-semibold text-ink hover:bg-primary-soft hover:text-primary active:scale-[.98] disabled:opacity-40 transition-all money"
                >{{ $key }}</button>
              @endforeach
              <button
                type="button"
                x-on:click="keypadPress('back')"
                :disabled="paymentMethod === 'QRIS'"
                aria-label="Hapus satu digit"
                class="h-[52px] rounded-md bg-danger-bg text-danger text-[13.5px] font-semibold hover:bg-danger hover:text-white active:scale-[.98] disabled:opacity-40 transition-all"
              >Hapus</button>
            </div>
            <button
              type="button"
              x-on:click="keypadPress('clear')"
              :disabled="paymentMethod === 'QRIS'"
              class="min-h-[42px] rounded-full bg-surface-sunken text-[13px] font-medium text-ink-2 hover:bg-primary-soft hover:text-primary disabled:opacity-40 transition-colors"
            >Bersihkan nominal</button>
          </div>
        </div>

        <div class="px-5 py-3.5 border-t border-line flex justify-end gap-2 shrink-0 safe-bottom">
          <x-button variant="secondary" x-on:click="payModalOpen = false">Batal</x-button>
          <x-button variant="primary" class="min-w-[190px]" x-on:click="submitCheckout()" x-bind:disabled="submitting">
            <span x-text="submitting ? 'Menyimpan...' : 'Selesaikan Transaksi'"></span>
          </x-button>
        </div>
      </div>
    </div>

    {{-- Modal Struk Pasca Transaksi --}}
    <div
      x-show="receiptModalOpen"
      x-cloak
      class="fixed inset-0 z-50 flex items-center justify-center xs:p-4 bg-ink/20"
      role="dialog"
      aria-modal="true"
      aria-labelledby="receipt-modal-title"
    >
      <div class="w-full max-w-[400px] max-xs:max-w-none max-xs:h-[100dvh] max-xs:rounded-none bg-surface xs:border border-line xs:rounded-lg shadow-overlay overflow-hidden flex flex-col max-h-[100dvh] xs:max-h-[92dvh]">
        <div class="px-5 py-4 border-b border-line flex items-center justify-between shrink-0">
          <div class="flex items-center gap-2.5">
            <span class="size-9 rounded-full bg-success-bg text-success flex items-center justify-center">
              <x-icon name="check" size="18" />
            </span>
            <div>
              <h2 id="receipt-modal-title" class="text-[16px] font-semibold text-ink">Transaksi Selesai</h2>
              <p class="text-[12.5px] text-success font-semibold money" x-show="(receipt?.change_amount || 0) > 0" x-text="'Kembalian ' + window.formatRupiah(receipt?.change_amount)"></p>
            </div>
          </div>
          <button type="button" x-on:click="startNewTransaction()" aria-label="Tutup struk" class="size-10 rounded-full bg-surface-sunken text-ink-2 flex items-center justify-center">
            <x-icon name="x" size="18" />
          </button>
        </div>

        <div class="p-4 bg-canvas overflow-y-auto flex-1">
          @include('components.receipt-content', ['storeSettings' => $storeSettings, 'isCopy' => false])
        </div>

        <div class="p-4 border-t border-line flex gap-2 shrink-0 safe-bottom">
          <x-button variant="secondary" class="flex-1" x-on:click="printReceipt()">
            <x-icon name="printer" size="18" />
            <span>Cetak Struk</span>
          </x-button>
          <x-button variant="primary" class="flex-1" x-on:click="startNewTransaction()">
            Nota Baru
          </x-button>
        </div>
      </div>
    </div>

    {{-- Modal Perubahan Harga Server (AC-02 / FR-04.5) --}}
    <div
      x-show="priceChangedModalOpen"
      x-cloak
      class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-ink/30"
      role="alertdialog"
      aria-modal="true"
      aria-labelledby="price-changed-title"
    >
      <div class="w-full max-w-[460px] bg-surface border border-line rounded-lg shadow-overlay overflow-hidden">
        <div class="px-5 py-4 border-b border-line">
          <h2 id="price-changed-title" class="text-[17px] font-semibold text-ink">Harga Diperbarui</h2>
          <p class="text-[13px] text-ink-2 mt-0.5">Harga beberapa produk berubah di server sebelum pembayaran dikonfirmasi.</p>
        </div>
        <div class="p-5 space-y-2.5 max-h-64 overflow-y-auto">
          <template x-for="(chg, idx) in priceChanges" :key="idx">
            <div class="p-3 rounded-md bg-warning-bg text-[13px] flex items-center justify-between gap-2">
              <span class="font-medium text-ink" x-text="chg.name + ' (' + chg.unit_name + ')'"></span>
              <span class="money whitespace-nowrap">
                <span class="line-through text-ink-3" x-text="window.formatRupiah(chg.old_price)"></span>
                <span class="font-bold text-warning ml-1" x-text="window.formatRupiah(chg.new_price)"></span>
              </span>
            </div>
          </template>
        </div>
        <div class="px-5 py-4 border-t border-line flex justify-end gap-2">
          <x-button variant="secondary" x-on:click="priceChangedModalOpen = false">Batal</x-button>
          <x-button variant="primary" x-on:click="acceptUpdatedPrices()">Pakai Harga Baru</x-button>
        </div>
      </div>
    </div>
  </div>
@endsection
