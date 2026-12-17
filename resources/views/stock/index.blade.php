@extends('layouts.admin')

@section('title', 'Stok & Produk')
@section('page_title', 'Stok')
@section('breadcrumb_sub', match ($tab) {
    'masuk' => 'Stok Masuk',
    'opname' => 'Stock Opname',
    'menipis' => 'Stok Menipis',
    'kartu' => 'Kartu Stok',
    default => 'Produk',
})

@section('sidebar')
  <x-side-nav
    :searchAction="route('stock.index')"
    :searchValue="$search"
    searchPlaceholder="Cari nama produk, SKU, atau barcode..."
    :items="[
      ['label' => 'Produk', 'icon' => 'boxes', 'href' => route('stock.index', ['tab' => 'produk']), 'active' => $tab === 'produk'],
      ['label' => 'Stok Masuk', 'icon' => 'package-plus', 'href' => route('stock.index', ['tab' => 'masuk']), 'active' => $tab === 'masuk'],
      ['label' => 'Stock Opname', 'icon' => 'clipboard-check', 'href' => route('stock.index', ['tab' => 'opname']), 'active' => $tab === 'opname'],
      ['label' => 'Stok Menipis', 'icon' => 'alert-triangle', 'href' => route('stock.index', ['tab' => 'menipis']), 'active' => $tab === 'menipis', 'badge' => $lowStockCount > 0 ? $lowStockCount : null],
      ['label' => 'Kartu Stok', 'icon' => 'receipt-text', 'href' => route('stock.index', ['tab' => 'kartu']), 'active' => $tab === 'kartu'],
    ]"
  />
@endsection

@section('content')
  @php
    $catalogForReceipt = $allActiveProducts->map(fn ($p) => [
        'id' => $p->id,
        'name' => $p->name,
        'sku' => $p->sku,
        'unit' => $p->unit,
        'buy_price' => (int) round((float) $p->buy_price),
        'units' => $p->activeUnits->map(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'conversion' => (int) $u->conversion,
        ])->values()->all(),
    ])->values()->all();
  @endphp

  <div class="space-y-4" x-data="{
    productForm: { id: null, category_id: @js($categories->first()?->id), sku: '', barcode: '', name: '', buy_price: 0, buy_display: '0', sell_price: 0, sell_display: '0', stock: 0, min_stock: 5, unit: 'pcs', price_reason: '' },
    unitsProduct: null,
    unitSellRaw: 0,
    unitSellDisplay: '0',
    restockForm: { product_id: null, name: '', current_stock: 0, unit: 'pcs', total_cost: 0, total_display: '' },
    adjustForm: { product_id: null, name: '', current_stock: 0, new_stock: 0, unit: 'pcs', note: '' },
    reverseReceipt: null,

    // Form Dokumen Stok Masuk multi-baris (tab=masuk)
    catalog: @js($catalogForReceipt),
    receiptShippingRaw: 0,
    receiptShippingDisplay: '0',
    receiptDiscountRaw: 0,
    receiptDiscountDisplay: '0',
    receiptLines: [
      { product_id: @js($catalogForReceipt[0]['id'] ?? ''), product_unit_id: '', qty: 1, bonus_qty: 0, line_total: 0, line_display: '0' }
    ],

    openCreateProduct() {
      this.productForm = { id: null, category_id: @js($categories->first()?->id), sku: '', barcode: '', name: '', buy_price: 0, buy_display: '0', sell_price: 0, sell_display: '0', stock: 0, min_stock: 5, unit: 'pcs', price_reason: '' };
      this.$dispatch('open-modal', 'product-form-modal');
    },
    openEditProduct(p) {
      this.productForm = {
        ...p,
        barcode: p.barcode || '',
        price_reason: '',
        buy_display: p.buy_price > 0 ? window.formatDots(p.buy_price) : '0',
        sell_display: p.sell_price > 0 ? window.formatDots(p.sell_price) : '0',
      };
      this.$dispatch('open-modal', 'product-form-modal');
    },
    openUnitsModal(p) {
      this.unitsProduct = p;
      this.unitSellRaw = 0;
      this.unitSellDisplay = '0';
      this.$dispatch('open-modal', 'product-units-modal');
    },
    onUnitSellInput(e) {
      this.unitSellRaw = window.parseDots(e.target.value);
      this.unitSellDisplay = this.unitSellRaw > 0 ? window.formatDots(this.unitSellRaw) : '0';
    },
    onBuyInput(e) {
      this.productForm.buy_price = window.parseDots(e.target.value);
      this.productForm.buy_display = this.productForm.buy_price > 0 ? window.formatDots(this.productForm.buy_price) : '0';
    },
    onSellInput(e) {
      this.productForm.sell_price = window.parseDots(e.target.value);
      this.productForm.sell_display = this.productForm.sell_price > 0 ? window.formatDots(this.productForm.sell_price) : '0';
    },
    openRestock(p) {
      this.restockForm = { product_id: p.id, name: p.name, current_stock: p.stock, unit: p.unit, total_cost: '', total_display: '' };
      this.$dispatch('open-modal', 'restock-modal');
    },
    onRestockCostInput(e) {
      const val = window.parseDots(e.target.value);
      this.restockForm.total_cost = val > 0 ? val : '';
      this.restockForm.total_display = val > 0 ? window.formatDots(val) : '';
    },
    openAdjust(p) {
      this.adjustForm = { product_id: p.id, name: p.name, current_stock: p.stock, new_stock: p.stock, unit: p.unit, note: '' };
      this.$dispatch('open-modal', 'adjust-modal');
    },
    openReverseModal(r) {
      this.reverseReceipt = r;
      this.$dispatch('open-modal', 'reverse-receipt-modal');
    },

    // Helper Dokumen Stok Masuk
    addReceiptLine() {
      this.receiptLines.push({
        product_id: this.catalog[0]?.id || '',
        product_unit_id: '',
        qty: 1,
        bonus_qty: 0,
        line_total: 0,
        line_display: '0',
      });
    },
    removeReceiptLine(idx) {
      if (this.receiptLines.length <= 1) return;
      this.receiptLines.splice(idx, 1);
    },
    unitsForProduct(pid) {
      const p = this.catalog.find((c) => String(c.id) === String(pid));
      return p ? (p.units || []) : [];
    },
    baseUnitForProduct(pid) {
      const p = this.catalog.find((c) => String(c.id) === String(pid));
      return p ? p.unit : 'pcs';
    },
    lineBaseQty(line) {
      const units = this.unitsForProduct(line.product_id);
      const u = units.find((x) => String(x.id) === String(line.product_unit_id));
      const conv = u ? Number(u.conversion) : 1;
      return (Number(line.qty || 0) + Number(line.bonus_qty || 0)) * conv;
    },
    onReceiptLineTotal(line, e) {
      line.line_total = window.parseDots(e.target.value);
      line.line_display = line.line_total > 0 ? window.formatDots(line.line_total) : '0';
    },
    onReceiptShipping(e) {
      this.receiptShippingRaw = window.parseDots(e.target.value);
      this.receiptShippingDisplay = this.receiptShippingRaw > 0 ? window.formatDots(this.receiptShippingRaw) : '0';
    },
    onReceiptDiscount(e) {
      this.receiptDiscountRaw = window.parseDots(e.target.value);
      this.receiptDiscountDisplay = this.receiptDiscountRaw > 0 ? window.formatDots(this.receiptDiscountRaw) : '0';
    },
    get receiptGrandTotal() {
      const sum = this.receiptLines.reduce((acc, l) => acc + Number(l.line_total || 0), 0);
      return Math.max(0, sum + Number(this.receiptShippingRaw || 0) - Number(this.receiptDiscountRaw || 0));
    }
  }">
    @if($errors->any())
      <div class="p-3.5 rounded-md bg-danger-bg text-danger text-[13.5px]" role="alert">
        <p class="font-semibold">Periksa kembali isian formulir:</p>
        <ul class="list-disc list-inside mt-1 space-y-0.5">
          @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    {{-- TAB 1 & 4: PRODUK / MENIPIS --}}
    @if(in_array($tab, ['produk', 'menipis'], true))
      <div class="bg-surface border border-line rounded-lg p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('stock.index') }}" class="flex flex-wrap items-center gap-2 flex-1 min-w-[220px]">
          <input type="hidden" name="tab" value="{{ $tab }}">
          <label for="stock-q" class="sr-only">Cari produk</label>
          <input id="stock-q" name="q" type="text" value="{{ $search }}" placeholder="Cari nama, SKU, atau barcode..." class="manggis-input flex-1 min-w-[180px]">
          <select name="category_id" aria-label="Filter kategori" class="manggis-input w-44">
            <option value="">Semua kategori</option>
            @foreach($categories as $cat)
              <option value="{{ $cat->id }}" @selected((string)$categoryId === (string)$cat->id)>{{ $cat->name }}</option>
            @endforeach
          </select>
          <x-button type="submit" variant="secondary">Cari</x-button>
        </form>

        <div class="flex flex-wrap items-center gap-2">
          <x-button variant="ghost" x-on:click="$dispatch('open-modal', 'categories-modal')">
            Kategori ({{ $categories->count() }})
          </x-button>
          <x-button variant="primary" x-on:click="openCreateProduct()">
            <x-icon name="plus" size="18" />
            <span>Tambah Produk</span>
          </x-button>
        </div>
      </div>

      <x-data-table
        :columns="[
          ['label' => 'Produk / SKU', 'align' => 'left'],
          ['label' => 'Kategori', 'align' => 'left'],
          ['label' => 'Stok', 'align' => 'right'],
          ['label' => 'Modal Rata-rata', 'align' => 'right'],
          ['label' => 'Harga Jual', 'align' => 'right'],
          ['label' => 'Status', 'align' => 'center'],
          ['label' => 'Aksi', 'align' => 'center'],
        ]"
      >
        @forelse($products as $p)
          @php
            $productEditPayload = [
                'id' => $p->id,
                'category_id' => $p->category_id,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'name' => $p->name,
                'buy_price' => (int) round((float) $p->buy_price),
                'sell_price' => (int) round((float) $p->sell_price),
                'stock' => (int) $p->stock,
                'min_stock' => (int) $p->min_stock,
                'unit' => $p->unit,
            ];
            $unitsPayload = [
                'id' => $p->id,
                'name' => $p->name,
                'unit' => $p->unit,
                'units' => $p->units->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'conversion' => (int) $u->conversion,
                    'sell_price' => (int) round((float) $u->sell_price),
                    'barcode' => $u->barcode,
                    'is_active' => (bool) $u->is_active,
                ])->values()->all(),
            ];
          @endphp
          <tr class="h-[52px] hover:bg-primary-soft/50 transition-colors {{ !$p->is_active ? 'opacity-60' : '' }}">
            <td class="px-4 py-2">
              <div class="flex items-center gap-3">
                @if($p->image_path)
                  <img src="{{ asset('storage/' . $p->image_path) }}" alt="{{ $p->name }}" width="40" height="40" class="size-10 rounded-md object-contain bg-surface-sunken p-1 shrink-0">
                @else
                  <div class="size-10 rounded-md flex items-center justify-center text-[12px] font-semibold shrink-0 {{ category_chip_classes($p->category_id) }}">{{ $p->initials() }}</div>
                @endif
                <div class="min-w-0">
                  <div class="font-medium text-ink">{{ $p->name }}</div>
                  <div class="font-mono text-[12px] text-ink-3">
                    {{ $p->sku }}
                    @if($p->barcode) &middot; {{ $p->barcode }} @endif
                    @if($p->units->count() > 0)
                      <span class="ml-1 px-1.5 py-0.5 rounded bg-primary-soft text-primary font-sans text-[11px] font-medium">+{{ $p->units->count() }} kemasan</span>
                    @endif
                  </div>
                </div>
              </div>
            </td>
            <td class="px-3">
              <x-chip :categoryIndex="$p->category_id" :label="$p->category?->name ?? 'Umum'" />
            </td>
            <td class="px-3 text-right money">
              <span class="font-semibold text-ink">{{ $p->stock }}</span>
              <span class="text-[12px] text-ink-3">{{ $p->unit }} (min {{ $p->min_stock }})</span>
            </td>
            <td class="px-3 text-right money text-ink-2">{{ rupiah($p->buy_price) }}</td>
            <td class="px-3 text-right money font-semibold text-ink">{{ rupiah($p->sell_price) }}</td>
            <td class="px-3 text-center">
              @if($p->stock < 0)
                <x-chip status="NEGATIVE_STOCK" />
              @elseif($p->stock === 0)
                <x-chip status="OUT_OF_STOCK" />
              @elseif($p->stock <= $p->min_stock)
                <x-chip status="LOW_STOCK" />
              @else
                <x-chip status="SAFE_STOCK" />
              @endif
            </td>
            <td class="px-4 text-center whitespace-nowrap">
              <div class="inline-flex items-center gap-1.5">
                <button type="button" x-on:click="openRestock(@js(['id' => $p->id, 'name' => $p->name, 'stock' => $p->stock, 'unit' => $p->unit]))" class="min-h-[36px] px-3 rounded-full bg-info-bg text-info text-[12.5px] font-medium hover:bg-info hover:text-white">Masuk</button>
                <button type="button" x-on:click="openUnitsModal(@js($unitsPayload))" class="min-h-[36px] px-3 rounded-full bg-primary-soft text-primary text-[12.5px] font-medium hover:bg-primary hover:text-white">Satuan</button>
                <button type="button" x-on:click="openEditProduct(@js($productEditPayload))" class="min-h-[36px] px-3 rounded-full bg-surface-sunken text-ink text-[12.5px] font-medium hover:bg-primary-soft hover:text-primary">Ubah</button>
                <form method="POST" action="{{ route('products.toggle', $p) }}">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="min-h-[36px] px-3 rounded-full bg-surface-sunken text-[12.5px] font-medium {{ $p->is_active ? 'text-ink-2 hover:text-danger' : 'text-success' }}">
                    {{ $p->is_active ? 'Nonaktif' : 'Aktifkan' }}
                  </button>
                </form>
              </div>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="7" class="py-10 px-4 text-center text-ink-2">
              {{ $tab === 'menipis' ? 'Semua produk memiliki stok di atas batas minimum.' : 'Belum ada produk yang cocok dengan pencarian.' }}
            </td>
          </tr>
        @endforelse

        <x-slot:mobile>
          @forelse($products as $p)
            <div class="p-4 space-y-2.5">
              <div class="flex items-start justify-between gap-2">
                <div>
                  <div class="font-semibold text-ink">{{ $p->name }}</div>
                  <div class="font-mono text-[12px] text-ink-3">{{ $p->sku }}</div>
                </div>
                @if($p->stock <= 0)
                  <x-chip status="OUT_OF_STOCK" />
                @elseif($p->stock <= $p->min_stock)
                  <x-chip status="LOW_STOCK" />
                @else
                  <x-chip status="SAFE_STOCK" />
                @endif
              </div>
              <div class="flex justify-between text-[13px] money">
                <span class="text-ink-2">Modal {{ rupiah($p->buy_price) }} &middot; Jual <strong class="text-ink">{{ rupiah($p->sell_price) }}</strong></span>
                <span class="font-semibold text-ink">{{ $p->stock }} {{ $p->unit }}</span>
              </div>
              <div class="flex flex-wrap gap-2">
                <button type="button" x-on:click="openRestock(@js(['id' => $p->id, 'name' => $p->name, 'stock' => $p->stock, 'unit' => $p->unit]))" class="min-h-[38px] px-3.5 rounded-full bg-info-bg text-info text-[12.5px] font-medium">Masuk</button>
                <button type="button" x-on:click="openEditProduct(@js(['id' => $p->id, 'category_id' => $p->category_id, 'sku' => $p->sku, 'barcode' => $p->barcode, 'name' => $p->name, 'buy_price' => (int)round($p->buy_price), 'sell_price' => (int)round($p->sell_price), 'stock' => $p->stock, 'min_stock' => $p->min_stock, 'unit' => $p->unit]))" class="min-h-[38px] px-3.5 rounded-full bg-surface-sunken text-ink text-[12.5px] font-medium">Ubah</button>
              </div>
            </div>
          @empty
            <div class="p-8 text-center text-ink-2">Tidak ada produk.</div>
          @endforelse
        </x-slot:mobile>

        @if($products->hasPages())
          <x-slot:pagination>{{ $products->links() }}</x-slot:pagination>
        @endif
      </x-data-table>

    {{-- TAB 2: DOKUMEN STOK MASUK (MODAL RATA-RATA BERGERAK FR-03.4 & 03.9) --}}
    @elseif($tab === 'masuk')
      <div class="bg-surface border border-line rounded-lg p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-line">
          <div>
            <h2 class="text-[17px] font-semibold text-ink">Catat Penerimaan Barang (Stok Masuk)</h2>
            <p class="text-[13px] text-ink-2">Mendukung satuan kemasan (dus/pak), bonus barang, ongkir, dan potongan pemasok. Harga modal rata-rata bergerak dihitung otomatis.</p>
          </div>
          <x-button variant="secondary" x-on:click="$dispatch('open-modal', 'create-supplier-modal')">
            <x-icon name="plus" size="16" />
            <span>Tambah Pemasok</span>
          </x-button>
        </div>

        <form method="POST" action="{{ route('stock-receipts.store') }}" class="space-y-4">
          @csrf
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
              <label for="rcp-supplier" class="block text-[12.5px] font-medium text-ink mb-1">Pemasok (opsional)</label>
              <select id="rcp-supplier" name="supplier_id" class="manggis-input w-full">
                <option value="">Umum / Tanpa pemasok</option>
                @foreach($suppliers as $sup)
                  <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label for="rcp-ref" class="block text-[12.5px] font-medium text-ink mb-1">Nomor nota pemasok</label>
              <input id="rcp-ref" name="reference_no" type="text" placeholder="Otomatis jika kosong" class="manggis-input w-full font-mono">
            </div>
            <div>
              <label for="rcp-ship" class="block text-[12.5px] font-medium text-ink mb-1">Ongkos kirim</label>
              <div class="relative flex items-center">
                <span class="absolute left-3 text-[13px] font-semibold text-ink-2 pointer-events-none">Rp</span>
                <input id="rcp-ship" type="text" inputmode="numeric" x-model="receiptShippingDisplay" x-on:input="onReceiptShipping($event)" class="manggis-input w-full pl-9 pr-3 text-right money">
                <input type="hidden" name="shipping_cost" :value="receiptShippingRaw">
              </div>
            </div>
            <div>
              <label for="rcp-disc" class="block text-[12.5px] font-medium text-ink mb-1">Potongan pemasok</label>
              <div class="relative flex items-center">
                <span class="absolute left-3 text-[13px] font-semibold text-ink-2 pointer-events-none">Rp</span>
                <input id="rcp-disc" type="text" inputmode="numeric" x-model="receiptDiscountDisplay" x-on:input="onReceiptDiscount($event)" class="manggis-input w-full pl-9 pr-3 text-right money">
                <input type="hidden" name="supplier_discount" :value="receiptDiscountRaw">
              </div>
            </div>
          </div>

          <div class="space-y-2.5">
            <div class="flex items-center justify-between">
              <span class="text-[13px] font-semibold text-ink">Daftar Barang Diterima</span>
              <button type="button" x-on:click="addReceiptLine()" class="min-h-[36px] px-3 rounded-full bg-primary-soft text-primary text-[12.5px] font-semibold hover:bg-primary hover:text-white">+ Tambah Baris</button>
            </div>

            <template x-for="(line, idx) in receiptLines" :key="idx">
              <div class="p-3.5 rounded-md bg-canvas border border-line grid grid-cols-1 md:grid-cols-12 gap-2.5 items-end">
                <div class="md:col-span-4">
                  <label class="block text-[12px] font-medium text-ink-2 mb-1">Produk</label>
                  <select :name="'items[' + idx + '][product_id]'" x-model="line.product_id" x-on:change="line.product_unit_id = ''" class="manggis-input w-full">
                    <template x-for="p in catalog" :key="p.id">
                      <option :value="p.id" x-text="p.name + ' (' + p.sku + ')'"></option>
                    </template>
                  </select>
                </div>
                <div class="md:col-span-2">
                  <label class="block text-[12px] font-medium text-ink-2 mb-1">Satuan beli</label>
                  <select :name="'items[' + idx + '][product_unit_id]'" x-model="line.product_unit_id" class="manggis-input w-full">
                    <option value="" x-text="baseUnitForProduct(line.product_id) + ' (1)'"></option>
                    <template x-for="u in unitsForProduct(line.product_id)" :key="u.id">
                      <option :value="u.id" x-text="u.name + ' (isi ' + u.conversion + ')'"></option>
                    </template>
                  </select>
                </div>
                <div class="md:col-span-1">
                  <label class="block text-[12px] font-medium text-ink-2 mb-1">Qty</label>
                  <input :name="'items[' + idx + '][qty]'" type="number" min="1" step="1" required x-model="line.qty" class="manggis-input w-full text-right money">
                </div>
                <div class="md:col-span-1">
                  <label class="block text-[12px] font-medium text-ink-2 mb-1">Bonus</label>
                  <input :name="'items[' + idx + '][bonus_qty]'" type="number" min="0" step="1" x-model="line.bonus_qty" class="manggis-input w-full text-right money">
                </div>
                <div class="md:col-span-3">
                  <label class="block text-[12px] font-medium text-ink-2 mb-1">Total harga beli baris</label>
                  <div class="relative flex items-center">
                    <span class="absolute left-3 text-[13px] font-semibold text-ink-2 pointer-events-none">Rp</span>
                    <input type="text" inputmode="numeric" x-model="line.line_display" x-on:input="onReceiptLineTotal(line, $event)" class="manggis-input w-full pl-9 pr-3 text-right money font-semibold">
                    <input type="hidden" :name="'items[' + idx + '][line_total]'" :value="line.line_total">
                  </div>
                </div>
                <div class="md:col-span-1 flex items-center justify-between md:justify-end gap-2">
                  <span class="text-[11.5px] text-ink-3 md:hidden" x-text="'Masuk ' + lineBaseQty(line) + ' ' + baseUnitForProduct(line.product_id)"></span>
                  <button type="button" x-on:click="removeReceiptLine(idx)" :disabled="receiptLines.length <= 1" aria-label="Hapus baris" class="size-10 rounded-full bg-danger-bg text-danger flex items-center justify-center disabled:opacity-40">
                    <x-icon name="trash-2" size="16" />
                  </button>
                </div>
                <div class="md:col-span-12 text-[12px] text-ink-3 flex flex-wrap justify-between gap-2 pt-1 border-t border-line/60">
                  <span x-text="'Total masuk: ' + lineBaseQty(line) + ' ' + baseUnitForProduct(line.product_id)"></span>
                  <span class="money" x-show="lineBaseQty(line) > 0" x-text="'Estimasi modal satuan dasar: ' + window.formatRupiah(Math.round((line.line_total || 0) / Math.max(1, lineBaseQty(line)))) + ' / ' + baseUnitForProduct(line.product_id)"></span>
                </div>
              </div>
            </template>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-line">
            <div class="flex-1 min-w-[200px]">
              <label for="rcp-note" class="sr-only">Catatan penerimaan</label>
              <input id="rcp-note" name="note" type="text" placeholder="Catatan penerimaan (opsional)" class="manggis-input w-full">
            </div>
            <div class="flex items-center gap-4">
              <div class="text-right">
                <div class="text-[12px] text-ink-3">Total dokumen bersih</div>
                <div class="text-[18px] font-bold text-ink money" x-text="window.formatRupiah(receiptGrandTotal)"></div>
              </div>
              <x-button type="submit" variant="primary" class="min-h-[46px]">Simpan Stok Masuk</x-button>
            </div>
          </div>
        </form>
      </div>

      {{-- Riwayat Dokumen Stok Masuk --}}
      <x-data-table
        :columns="[
          ['label' => 'Nomor / Waktu', 'align' => 'left'],
          ['label' => 'Pemasok', 'align' => 'left'],
          ['label' => 'Item', 'align' => 'left'],
          ['label' => 'Total Biaya', 'align' => 'right'],
          ['label' => 'Aksi', 'align' => 'center'],
        ]"
      >
        @forelse($receipts as $rcp)
          <tr class="h-[54px] hover:bg-primary-soft/50 text-[13px] {{ $rcp->reversal_of ? 'bg-danger-bg/30' : '' }}">
            <td class="px-4">
              <div class="font-mono font-semibold text-ink">{{ $rcp->reference_no }}</div>
              <div class="text-[12px] text-ink-3 money">{{ $rcp->received_at->format('d/m/Y H.i') }} &middot; {{ $rcp->user?->name }}</div>
            </td>
            <td class="px-3 text-ink-2">{{ $rcp->supplier?->name ?? 'Umum' }}</td>
            <td class="px-3 text-[12.5px] text-ink-2">
              @foreach($rcp->items as $it)
                <div>{{ $it->product?->name }}: <strong>{{ $it->qty }} {{ $it->unit_name }}</strong> ({{ $it->base_qty }} {{ $it->product?->unit }})</div>
              @endforeach
              @if($rcp->reversal_of)
                <span class="text-danger font-medium">Dokumen pembalik</span>
              @endif
            </td>
            <td class="px-3 text-right money font-semibold text-ink">{{ rupiah($rcp->total_cost) }}</td>
            <td class="px-4 text-center">
              @if(!$rcp->reversal_of && $rcp->reversals->isEmpty())
                <button type="button" x-on:click="openReverseModal(@js(['id' => $rcp->id, 'reference_no' => $rcp->reference_no]))" class="min-h-[36px] px-3 rounded-full bg-danger-bg text-danger text-[12.5px] font-medium hover:bg-danger hover:text-white">
                  Balik Dokumen
                </button>
              @elseif($rcp->reversals->isNotEmpty())
                <x-chip variant="neutral" label="Sudah Dibalik" />
              @else
                <x-chip variant="danger" label="Pembalik" />
              @endif
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="5" class="py-8 text-center text-ink-2">Belum ada dokumen stok masuk.</td>
          </tr>
        @endforelse

        <x-slot:mobile>
          @foreach($receipts as $rcp)
            <div class="p-4 space-y-1.5 text-[13px]">
              <div class="flex justify-between font-semibold">
                <span class="font-mono">{{ $rcp->reference_no }}</span>
                <span class="money">{{ rupiah($rcp->total_cost) }}</span>
              </div>
              <div class="text-ink-2">{{ $rcp->supplier?->name ?? 'Umum' }} &middot; {{ $rcp->received_at->format('d/m/Y H.i') }}</div>
            </div>
          @endforeach
        </x-slot:mobile>

        @if($receipts->hasPages())
          <x-slot:pagination>{{ $receipts->links() }}</x-slot:pagination>
        @endif
      </x-data-table>

    {{-- TAB 3: STOCK OPNAME DRAFT -> POSTED (FR-03.5) --}}
    @elseif($tab === 'opname')
      <div class="bg-surface border border-line rounded-lg p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-[16px] font-semibold text-ink">Stock Opname (Draft &amp; Posting)</h2>
          <p class="text-[13px] text-ink-2">Hitung fisik dicatat sebagai draft terlebih dahulu. Jika ada transaksi/mutasi stok baru sebelum posting, sistem menolak dan meminta hitung ulang.</p>
        </div>
        <form method="POST" action="{{ route('stock-opnames.store') }}">
          @csrf
          <x-button type="submit" variant="primary">
            <x-icon name="plus" size="18" />
            <span>Buat Draft Opname Baru</span>
          </x-button>
        </form>
      </div>

      @if($activeOpname)
        <div class="bg-surface border border-line rounded-lg p-5 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-line">
            <div>
              <div class="flex items-center gap-2">
                <h3 class="text-[16px] font-semibold text-ink">Stock Opname #{{ $activeOpname->id }}</h3>
                <x-chip :variant="$activeOpname->status === 'POSTED' ? 'success' : 'warning'" :label="$activeOpname->status" />
              </div>
              <p class="text-[12.5px] text-ink-3">Dibuat oleh {{ $activeOpname->user?->name }} &middot; {{ $activeOpname->created_at->format('d/m/Y H.i') }}</p>
            </div>

            @if($activeOpname->status === 'DRAFT')
              <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('stock-opnames.refresh', $activeOpname) }}">
                  @csrf
                  <x-button type="submit" variant="secondary">Segarkan Snapshot</x-button>
                </form>
                <form method="POST" action="{{ route('stock-opnames.post', $activeOpname) }}" x-ref="postOpnameForm" x-on:submit.prevent="$store.confirm.ask({
                  title: 'Posting Stock Opname',
                  message: 'Posting akan langsung memperbarui stok produk sesuai angka hitung fisik pada draft tersimpan. Pastikan Anda sudah menekan Simpan Draft lebih dulu.',
                  confirmText: 'Ya, Posting Opname',
                  variant: 'primary',
                  onConfirm: () => $refs.postOpnameForm.submit()
                })">
                  @csrf
                  <x-button type="submit" variant="primary">Posting Opname</x-button>
                </form>
              </div>
            @endif
          </div>

          <form method="POST" action="{{ route('stock-opnames.update', $activeOpname) }}" class="space-y-3">
            @csrf
            @method('PUT')
            <div class="overflow-x-auto">
              <table class="w-full text-[13px]">
                <thead>
                  <tr class="text-left text-ink-2 border-b border-line">
                    <th class="py-2 pr-3">Produk</th>
                    <th class="py-2 px-2 text-right">Stok Sistem</th>
                    <th class="py-2 px-2 text-right w-28">Hitung Fisik</th>
                    <th class="py-2 px-2 text-right">Selisih</th>
                    <th class="py-2 px-2 w-40">Alasan Selisih</th>
                    <th class="py-2 pl-2">Catatan</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-line">
                  @foreach($activeOpname->items as $idx => $item)
                    <tr class="h-[52px]">
                      <td class="py-2 pr-3">
                        <div class="font-medium text-ink">{{ $item->product?->name ?? '-' }}</div>
                        <div class="font-mono text-[11.5px] text-ink-3">{{ $item->product?->sku }} ({{ $item->product?->unit }})</div>
                        <input type="hidden" name="items[{{ $idx }}][id]" value="{{ $item->id }}">
                      </td>
                      <td class="py-2 px-2 text-right money font-medium">{{ $item->system_qty }}</td>
                      <td class="py-2 px-2">
                        <input
                          name="items[{{ $idx }}][counted_qty]"
                          type="number"
                          min="0"
                          step="1"
                          value="{{ $item->counted_qty }}"
                          @disabled($activeOpname->status !== 'DRAFT')
                          class="manggis-input min-h-[38px] py-1 w-24 text-right money font-semibold disabled:bg-surface-sunken"
                        >
                      </td>
                      <td class="py-2 px-2 text-right money font-semibold {{ $item->diff_qty === 0 ? 'text-ink-3' : ($item->diff_qty > 0 ? 'text-success' : 'text-danger') }}">
                        {{ $item->diff_qty > 0 ? '+' . $item->diff_qty : $item->diff_qty }}
                      </td>
                      <td class="py-2 px-2">
                        <select name="items[{{ $idx }}][reason]" @disabled($activeOpname->status !== 'DRAFT') class="manggis-input min-h-[38px] py-1 w-full text-[12.5px] disabled:bg-surface-sunken">
                          <option value="">-</option>
                          @foreach(['RUSAK' => 'Rusak', 'HILANG' => 'Hilang', 'KEDALUWARSA' => 'Kedaluwarsa', 'SALAH_CATAT' => 'Salah catat', 'LAINNYA' => 'Lainnya'] as $rk => $rl)
                            <option value="{{ $rk }}" @selected($item->reason === $rk)>{{ $rl }}</option>
                          @endforeach
                        </select>
                      </td>
                      <td class="py-2 pl-2">
                        <input name="items[{{ $idx }}][note]" type="text" value="{{ $item->note }}" @disabled($activeOpname->status !== 'DRAFT') placeholder="Keterangan" class="manggis-input min-h-[38px] py-1 w-full text-[12.5px] disabled:bg-surface-sunken">
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>

            @if($activeOpname->status === 'DRAFT')
              <div class="flex justify-end pt-2">
                <x-button type="submit" variant="secondary">Simpan Draft</x-button>
              </div>
            @endif
          </form>
        </div>
      @endif

      @if($opnames->count() > 0)
        <div class="bg-surface border border-line rounded-lg p-4 space-y-2">
          <div class="text-[14px] font-semibold text-ink">Daftar Sesi Opname</div>
          <div class="divide-y divide-line">
            @foreach($opnames as $op)
              <div class="py-2.5 flex items-center justify-between gap-2 text-[13px]">
                <div>
                  <a href="{{ route('stock.index', ['tab' => 'opname', 'opname_id' => $op->id]) }}" class="font-semibold text-primary hover:underline">Opname #{{ $op->id }}</a>
                  <span class="text-ink-3 ml-2">{{ $op->created_at->format('d/m/Y H.i') }} &middot; {{ $op->items_count }} produk</span>
                </div>
                <x-chip :variant="$op->status === 'POSTED' ? 'success' : 'warning'" :label="$op->status" />
              </div>
            @endforeach
          </div>
        </div>
      @endif

    {{-- TAB 5: KARTU STOK (SIGNED QTY + STOCK_BEFORE -> STOCK_AFTER) --}}
    @else
      <div class="bg-surface border border-line rounded-lg p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('stock.index') }}" class="flex flex-wrap items-center gap-2 flex-1 min-w-[220px]">
          <input type="hidden" name="tab" value="kartu">
          <label for="kartu-q" class="sr-only">Cari mutasi stok</label>
          <input id="kartu-q" name="q" type="text" value="{{ $search }}" placeholder="Cari nama produk, SKU, nomor nota..." class="manggis-input flex-1 min-w-[180px]">
          <x-button type="submit" variant="secondary">Cari</x-button>
        </form>
      </div>

      <x-data-table
        :columns="[
          ['label' => 'Waktu', 'align' => 'left'],
          ['label' => 'Produk', 'align' => 'left'],
          ['label' => 'Tipe', 'align' => 'center'],
          ['label' => 'Mutasi', 'align' => 'right'],
          ['label' => 'Saldo Stok', 'align' => 'right'],
          ['label' => 'Referensi & Catatan', 'align' => 'left'],
          ['label' => 'Pengguna', 'align' => 'left'],
        ]"
      >
        @forelse($movements as $m)
          <tr class="h-[52px] hover:bg-primary-soft/50">
            <td class="px-4 text-[13px] text-ink-2 whitespace-nowrap money">{{ $m->created_at->format('d/m/Y H.i') }}</td>
            <td class="px-3">
              <div class="font-medium text-ink">{{ $m->product?->name ?? '-' }}</div>
              <div class="font-mono text-[12px] text-ink-3">{{ $m->product?->sku }}</div>
            </td>
            <td class="px-3 text-center"><x-chip :status="$m->type" /></td>
            <td class="px-3 text-right money font-semibold {{ $m->qty < 0 ? 'text-danger' : 'text-success' }}">
              {{ $m->qty > 0 ? '+' . $m->qty : $m->qty }}
            </td>
            <td class="px-3 text-right money text-[12.5px] text-ink-2 whitespace-nowrap">
              @if($m->stock_before !== null && $m->stock_after !== null)
                <span>{{ $m->stock_before }} &rarr; <strong class="text-ink">{{ $m->stock_after }}</strong></span>
              @else
                <span>-</span>
              @endif
            </td>
            <td class="px-3 text-[12.5px] text-ink-2">
              @if($m->reference_code)<span class="font-mono text-ink">{{ $m->reference_code }}</span> &middot; @endif
              {{ $m->note ?? '-' }}
            </td>
            <td class="px-4 text-[13px]">{{ $m->user?->name ?? '-' }}</td>
          </tr>
        @empty
          <tr>
            <td colspan="7" class="py-10 px-4 text-center text-ink-2">Belum ada catatan mutasi stok.</td>
          </tr>
        @endforelse

        <x-slot:mobile>
          @forelse($movements as $m)
            <div class="p-4 space-y-1.5">
              <div class="flex items-center justify-between gap-2">
                <span class="font-semibold text-ink">{{ $m->product?->name }}</span>
                <x-chip :status="$m->type" />
              </div>
              <div class="flex justify-between text-[13px]">
                <span class="text-ink-3 money">{{ $m->created_at->format('d/m/Y H.i') }} &middot; {{ $m->user?->name }}</span>
                <span class="font-semibold money {{ $m->qty < 0 ? 'text-danger' : 'text-success' }}">{{ $m->qty > 0 ? '+' . $m->qty : $m->qty }}</span>
              </div>
            </div>
          @empty
            <div class="p-8 text-center text-ink-2">Belum ada mutasi stok.</div>
          @endforelse
        </x-slot:mobile>

        @if($movements->hasPages())
          <x-slot:pagination>{{ $movements->links() }}</x-slot:pagination>
        @endif
      </x-data-table>
    @endif

    {{-- Modal Produk (FR-03.2: stok read-only saat edit, barcode opsional, input harga bertitik) --}}
    <x-modal name="product-form-modal" title="Data Produk" maxWidth="max-w-[540px]">
      <form method="POST" :action="productForm.id ? '/produk/' + productForm.id : '{{ route('products.store') }}'" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <template x-if="productForm.id">
          <input type="hidden" name="_method" value="PUT">
        </template>

        <div class="grid grid-cols-1 xs:grid-cols-2 gap-3.5">
          <div>
            <label for="prod-sku" class="block text-[13px] font-medium text-ink mb-1.5">Kode SKU</label>
            <input id="prod-sku" name="sku" type="text" required x-model="productForm.sku" class="manggis-input w-full font-mono">
          </div>
          <div>
            <label for="prod-barcode" class="block text-[13px] font-medium text-ink mb-1.5">Barcode (opsional)</label>
            <input id="prod-barcode" name="barcode" type="text" x-model="productForm.barcode" placeholder="Scan atau ketik EAN" class="manggis-input w-full font-mono">
          </div>
        </div>

        <div class="grid grid-cols-1 xs:grid-cols-2 gap-3.5">
          <div>
            <label for="prod-name" class="block text-[13px] font-medium text-ink mb-1.5">Nama produk</label>
            <input id="prod-name" name="name" type="text" required x-model="productForm.name" class="manggis-input w-full">
          </div>
          <div>
            <label for="prod-cat" class="block text-[13px] font-medium text-ink mb-1.5">Kategori</label>
            <select id="prod-cat" name="category_id" required x-model="productForm.category_id" class="manggis-input w-full">
              @foreach($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name }}{{ !$cat->is_active ? ' (Nonaktif)' : '' }}</option>
              @endforeach
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 xs:grid-cols-2 gap-3.5">
          <div>
            <label for="prod-buy" class="block text-[13px] font-medium text-ink mb-1.5">Harga modal</label>
            <div class="relative flex items-center">
              <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
              <input id="prod-buy" type="text" inputmode="numeric" autocomplete="off" x-model="productForm.buy_display" x-on:input="onBuyInput($event)" class="manggis-input w-full pl-11 pr-3.5 text-right money font-semibold">
              <input type="hidden" name="buy_price" x-bind:value="productForm.buy_price">
            </div>
          </div>
          <div>
            <label for="prod-sell" class="block text-[13px] font-medium text-ink mb-1.5">Harga jual</label>
            <div class="relative flex items-center">
              <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
              <input id="prod-sell" type="text" inputmode="numeric" autocomplete="off" x-model="productForm.sell_display" x-on:input="onSellInput($event)" class="manggis-input w-full pl-11 pr-3.5 text-right money font-semibold">
              <input type="hidden" name="sell_price" x-bind:value="productForm.sell_price">
            </div>
          </div>
        </div>

        <p x-show="productForm.sell_price > 0 && productForm.sell_price < productForm.buy_price" x-cloak class="p-3 rounded-md bg-warning-bg text-warning text-[13px] font-medium">
          Peringatan: harga jual lebih rendah dari harga modal.
        </p>

        <div class="grid grid-cols-3 gap-3">
          <div>
            <label for="prod-stock" class="block text-[13px] font-medium text-ink mb-1.5" x-text="productForm.id ? 'Stok saat ini' : 'Stok awal'"></label>
            <input id="prod-stock" name="stock" type="number" min="0" step="1" :required="!productForm.id" :disabled="!!productForm.id" x-model="productForm.stock" class="manggis-input w-full text-right money disabled:bg-surface-sunken">
          </div>
          <div>
            <label for="prod-min-stock" class="block text-[13px] font-medium text-ink mb-1.5">Stok min.</label>
            <input id="prod-min-stock" name="min_stock" type="number" min="0" step="1" required x-model="productForm.min_stock" class="manggis-input w-full text-right money">
          </div>
          <div>
            <label for="prod-unit" class="block text-[13px] font-medium text-ink mb-1.5">Satuan dasar</label>
            <input id="prod-unit" name="unit" type="text" required x-model="productForm.unit" placeholder="pcs / botol" class="manggis-input w-full">
          </div>
        </div>
        <p x-show="productForm.id" class="text-[12px] text-ink-3">Stok hanya dapat diubah melalui transaksi, menu Stok Masuk, atau Stock Opname.</p>

        <div x-show="productForm.id">
          <label for="prod-price-reason" class="block text-[13px] font-medium text-ink mb-1.5">Catatan perubahan harga (opsional)</label>
          <input id="prod-price-reason" name="price_reason" type="text" x-model="productForm.price_reason" placeholder="Contoh: Kenaikan harga dari pemasok" class="manggis-input w-full">
        </div>

        <div>
          <label for="prod-image" class="block text-[13px] font-medium text-ink mb-1.5">Foto produk (opsional, maks 2 MB)</label>
          <input id="prod-image" name="image" type="file" accept="image/*" class="block w-full text-[13px] text-ink-2 file:mr-3 file:py-2 file:px-4 file:rounded-full file:border-0 file:bg-surface-sunken file:text-ink file:font-medium">
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'product-form-modal')">Batal</x-button>
          <x-button type="submit" variant="primary">Simpan Produk</x-button>
        </div>
      </form>
    </x-modal>

    {{-- Modal Kelola Satuan Kemasan (FR-03.3) --}}
    <x-modal name="product-units-modal" title="Satuan Kemasan Produk" maxWidth="max-w-[540px]">
      <template x-if="unitsProduct">
        <div class="space-y-4">
          <div class="p-3.5 rounded-md bg-canvas text-[13.5px]">
            <div class="font-semibold text-ink" x-text="unitsProduct.name"></div>
            <div class="text-ink-2">Satuan dasar (konversi 1): <strong x-text="unitsProduct.unit"></strong></div>
          </div>

          <div class="divide-y divide-line border border-line rounded-md" x-show="(unitsProduct.units || []).length > 0">
            <template x-for="u in unitsProduct.units" :key="u.id">
              <div class="p-3 flex items-center justify-between gap-2 text-[13px]">
                <div>
                  <div class="font-semibold text-ink" x-text="u.name + ' (isi ' + u.conversion + ' ' + unitsProduct.unit + ')'"></div>
                  <div class="text-ink-2 money" x-text="'Harga jual: ' + window.formatRupiah(u.sell_price) + (u.barcode ? ' · Barcode: ' + u.barcode : '')"></div>
                </div>
                <form method="POST" :action="'/produk/' + unitsProduct.id + '/satuan/' + u.id + '/toggle'">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="min-h-[34px] px-3 rounded-full text-[12px] font-medium" :class="u.is_active ? 'bg-success-bg text-success' : 'bg-surface-sunken text-ink-3'" x-text="u.is_active ? 'Aktif' : 'Nonaktif'"></button>
                </form>
              </div>
            </template>
          </div>

          <form method="POST" :action="'/produk/' + unitsProduct.id + '/satuan'" class="space-y-3 pt-2 border-t border-line">
            @csrf
            <div class="text-[13.5px] font-semibold text-ink">Tambah Satuan Kemasan Baru</div>
            <div class="grid grid-cols-1 xs:grid-cols-2 gap-3">
              <div>
                <label class="block text-[12.5px] font-medium text-ink mb-1">Nama kemasan</label>
                <input name="name" type="text" required placeholder="dus / pak / renceng" class="manggis-input w-full">
              </div>
              <div>
                <label class="block text-[12.5px] font-medium text-ink mb-1" x-text="'Isi per kemasan (' + unitsProduct.unit + ')'"></label>
                <input name="conversion" type="number" min="2" step="1" required placeholder="24" class="manggis-input w-full text-right money">
              </div>
            </div>
            <div class="grid grid-cols-1 xs:grid-cols-2 gap-3">
              <div>
                <label class="block text-[12.5px] font-medium text-ink mb-1">Harga jual kemasan</label>
                <div class="relative flex items-center">
                  <span class="absolute left-3 text-[13px] font-semibold text-ink-2 pointer-events-none">Rp</span>
                  <input type="text" inputmode="numeric" required x-model="unitSellDisplay" x-on:input="onUnitSellInput($event)" class="manggis-input w-full pl-9 pr-3 text-right money font-semibold">
                  <input type="hidden" name="sell_price" :value="unitSellRaw">
                </div>
              </div>
              <div>
                <label class="block text-[12.5px] font-medium text-ink mb-1">Barcode kemasan (opsional)</label>
                <input name="barcode" type="text" placeholder="Scan barcode dus" class="manggis-input w-full font-mono">
              </div>
            </div>
            <div class="flex justify-end gap-2">
              <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'product-units-modal')">Tutup</x-button>
              <x-button type="submit" variant="primary">Tambah Satuan</x-button>
            </div>
          </form>
        </div>
      </template>
    </x-modal>

    {{-- Modal Stok Masuk Cepat --}}
    <x-modal name="restock-modal" title="Catat Stok Masuk Cepat">
      <form method="POST" action="{{ route('stock.restock') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="product_id" x-model="restockForm.product_id">
        <div class="p-4 rounded-md bg-canvas text-[14px]">
          <div class="font-semibold text-ink" x-text="restockForm.name"></div>
          <div class="text-ink-2">Stok saat ini: <strong class="text-ink money" x-text="restockForm.current_stock + ' ' + restockForm.unit"></strong></div>
        </div>
        <div>
          <label for="restock-qty" class="block text-[13px] font-medium text-ink mb-1.5">Jumlah masuk (satuan dasar)</label>
          <input id="restock-qty" name="qty" type="number" min="1" step="1" required value="1" class="manggis-input w-full text-right money font-semibold">
        </div>
        <div>
          <label for="restock-cost" class="block text-[13px] font-medium text-ink mb-1.5">Total biaya pembelian (opsional, untuk hitung modal rata-rata)</label>
          <div class="relative flex items-center">
            <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 pointer-events-none">Rp</span>
            <input id="restock-cost" type="text" inputmode="numeric" x-model="restockForm.total_display" x-on:input="onRestockCostInput($event)" placeholder="Kosongkan jika modal tetap" class="manggis-input w-full pl-11 pr-3.5 text-right money">
            <input type="hidden" name="total_cost" :value="restockForm.total_cost">
          </div>
        </div>
        <div>
          <label for="restock-ref" class="block text-[13px] font-medium text-ink mb-1.5">Nomor nota pemasok (opsional)</label>
          <input id="restock-ref" name="reference_code" type="text" class="manggis-input w-full font-mono" placeholder="DO-2026-001">
        </div>
        <div>
          <label for="restock-note" class="block text-[13px] font-medium text-ink mb-1.5">Catatan (opsional)</label>
          <input id="restock-note" name="note" type="text" class="manggis-input w-full" placeholder="Pengadaan rutin">
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'restock-modal')">Batal</x-button>
          <x-button type="submit" variant="primary">Simpan Stok Masuk</x-button>
        </div>
      </form>
    </x-modal>

    {{-- Modal Tambah Pemasok --}}
    <x-modal name="create-supplier-modal" title="Tambah Pemasok">
      <form method="POST" action="{{ route('suppliers.store') }}" class="space-y-4">
        @csrf
        <div>
          <label for="sup-name" class="block text-[13px] font-medium text-ink mb-1.5">Nama pemasok</label>
          <input id="sup-name" name="name" type="text" required placeholder="UD Sumber Makmur" class="manggis-input w-full">
        </div>
        <div>
          <label for="sup-phone" class="block text-[13px] font-medium text-ink mb-1.5">Nomor telepon (opsional)</label>
          <input id="sup-phone" name="phone" type="text" class="manggis-input w-full">
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'create-supplier-modal')">Batal</x-button>
          <x-button type="submit" variant="primary">Simpan Pemasok</x-button>
        </div>
      </form>
    </x-modal>

    {{-- Modal Balik Dokumen Stok Masuk --}}
    <x-modal name="reverse-receipt-modal" title="Buat Dokumen Pembalik Stok Masuk">
      <template x-if="reverseReceipt">
        <form method="POST" :action="'/stok/masuk-dokumen/' + reverseReceipt.id + '/balik'" class="space-y-4">
          @csrf
          <div class="p-3.5 rounded-md bg-danger-bg text-danger text-[13.5px]">
            Dokumen <strong class="font-mono" x-text="reverseReceipt.reference_no"></strong> akan dibalik sehingga stok barang dikurangi kembali.
          </div>
          <div>
            <label for="rev-reason" class="block text-[13px] font-medium text-ink mb-1.5">Alasan pembalikan <span class="text-danger">*</span></label>
            <input id="rev-reason" name="reason" type="text" required minlength="3" placeholder="Salah input jumlah / retur ke pemasok" class="manggis-input w-full">
          </div>
          <div class="flex justify-end gap-2 pt-2">
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'reverse-receipt-modal')">Batal</x-button>
            <x-button type="submit" variant="danger">Ya, Balik Dokumen</x-button>
          </div>
        </form>
      </template>
    </x-modal>

    {{-- Modal Kategori --}}
    <x-modal name="categories-modal" title="Kelola Kategori">
      <div class="space-y-4">
        <form method="POST" action="{{ route('categories.store') }}" class="flex gap-2">
          @csrf
          <label for="new-cat-name" class="sr-only">Nama kategori baru</label>
          <input id="new-cat-name" name="name" type="text" required placeholder="Nama kategori baru" class="manggis-input flex-1">
          <x-button type="submit" variant="primary">Tambah</x-button>
        </form>

        <div class="divide-y divide-line border border-line rounded-md max-h-72 overflow-y-auto">
          @foreach($categories as $cat)
            <div class="p-3 flex items-center justify-between gap-2">
              <form method="POST" action="{{ route('categories.update', $cat) }}" class="flex items-center gap-2 flex-1">
                @csrf
                @method('PUT')
                <input name="name" type="text" value="{{ $cat->name }}" required aria-label="Ubah nama kategori {{ $cat->name }}" class="manggis-input min-h-[40px] py-1 flex-1">
                <button type="submit" class="min-h-[38px] px-3 rounded-full bg-surface-sunken text-[12.5px] font-medium text-ink hover:bg-primary-soft hover:text-primary">Simpan</button>
              </form>
              <form method="POST" action="{{ route('categories.toggle', $cat) }}">
                @csrf
                @method('PATCH')
                <button type="submit" class="min-h-[38px] px-3 rounded-full text-[12.5px] font-medium {{ $cat->is_active ? 'bg-success-bg text-success' : 'bg-surface-sunken text-ink-3' }}">
                  {{ $cat->is_active ? 'Aktif' : 'Nonaktif' }}
                </button>
              </form>
            </div>
          @endforeach
        </div>
      </div>
    </x-modal>
  </div>
@endsection
