{{-- Komponen isi struk 58/80mm hitam putih monospasi (design.md §8.K & FR-06) --}}
<div id="struk" class="w-[320px] max-w-full mx-auto bg-white border border-line p-4 font-mono text-[12px] leading-[18px] text-ink">
  <div class="text-center border-b border-dashed border-line-strong pb-3">
    <div class="text-[14px] font-bold uppercase">{{ $storeSettings['store_name'] ?? 'Toko Kasira UMKM' }}</div>
    <div class="text-[11px] text-ink-2">{{ $storeSettings['store_address'] ?? '' }}</div>
    <div class="text-[11px] text-ink-2">Telp: {{ $storeSettings['store_phone'] ?? '' }}</div>
    @if(!empty($isCopy))
      <div class="mt-1.5 inline-block px-2 py-0.5 border border-ink font-bold text-[11px]">SALINAN</div>
    @endif
    <template x-if="receipt?.status === 'VOID'">
      <div class="mt-1.5 inline-block px-2 py-0.5 border border-danger text-danger font-bold text-[11px]">VOID</div>
    </template>
  </div>

  <div class="py-2.5 border-b border-dashed border-line-strong space-y-0.5 text-[11.5px]">
    <div class="flex justify-between">
      <span>Nota</span>
      <span class="font-semibold" x-text="receipt?.invoice_code"></span>
    </div>
    <div class="flex justify-between">
      <span>Waktu</span>
      <span x-text="receipt?.transacted_at"></span>
    </div>
    <div class="flex justify-between">
      <span>Kasir</span>
      <span x-text="receipt?.cashier_name"></span>
    </div>
    <template x-if="receipt?.customer_name">
      <div class="flex justify-between">
        <span>Pelanggan</span>
        <span x-text="receipt?.customer_name"></span>
      </div>
    </template>
    <div class="flex justify-between">
      <span>Mode</span>
      <span class="font-semibold" x-text="receipt?.mode_label || 'ONLINE'"></span>
    </div>
    <template x-if="receipt?.qris_reference_no">
      <div class="flex justify-between">
        <span>Ref QRIS</span>
        <span x-text="receipt?.qris_reference_no"></span>
      </div>
    </template>
  </div>

  <div class="py-2.5 border-b border-dashed border-line-strong space-y-2">
    <template x-for="(item, idx) in (receipt?.items || [])" :key="idx">
      <div>
        <div class="font-medium" x-text="item.name"></div>
        <div class="flex justify-between text-[11.5px] text-ink-2">
          <span x-text="item.qty + (item.unit_name ? ' ' + item.unit_name : '') + ' x ' + window.formatRupiah(item.unit_price)"></span>
          <span class="money text-ink" x-text="window.formatRupiah(item.subtotal)"></span>
        </div>
      </div>
    </template>
  </div>

  <div class="py-2.5 border-b border-dashed border-line-strong space-y-1 text-[12px]">
    <div class="flex justify-between">
      <span>Subtotal</span>
      <span class="money" x-text="window.formatRupiah(receipt?.subtotal)"></span>
    </div>
    <template x-if="(receipt?.discount_amount || 0) > 0">
      <div class="flex justify-between">
        <span>Diskon</span>
        <span class="money" x-text="'-' + window.formatRupiah(receipt?.discount_amount)"></span>
      </div>
    </template>
    <template x-if="(receipt?.tax_amount || 0) > 0">
      <div class="flex justify-between">
        <span>Pajak</span>
        <span class="money" x-text="window.formatRupiah(receipt?.tax_amount)"></span>
      </div>
    </template>
    <div class="flex justify-between text-[14px] font-bold pt-1">
      <span>TOTAL</span>
      <span class="money" x-text="window.formatRupiah(receipt?.total_amount)"></span>
    </div>
    <div class="flex justify-between pt-1">
      <span x-text="'Bayar (' + (receipt?.payment_method || '') + ')'"></span>
      <span class="money" x-text="window.formatRupiah(receipt?.paid_amount)"></span>
    </div>
    <div class="flex justify-between">
      <span>Kembalian</span>
      <span class="money" x-text="window.formatRupiah(receipt?.change_amount)"></span>
    </div>
    <template x-if="receipt?.payment_status === 'BELUM_LUNAS'">
      <div class="pt-1.5 mt-1 border-t border-dashed border-line-strong space-y-0.5 font-semibold">
        <div class="flex justify-between">
          <span>Status</span>
          <span>PIUTANG / BELUM LUNAS</span>
        </div>
        <div class="flex justify-between">
          <span>Sisa utang</span>
          <span class="money" x-text="window.formatRupiah(Math.max(0, (receipt?.total_amount || 0) - (receipt?.paid_amount || 0)))"></span>
        </div>
        <template x-if="receipt?.due_date">
          <div class="flex justify-between font-normal text-[11px]">
            <span>Jatuh tempo</span>
            <span x-text="receipt?.due_date"></span>
          </div>
        </template>
      </div>
    </template>
  </div>

  <div class="pt-3 text-center text-[11px] text-ink-2">
    <p>{{ $storeSettings['receipt_footer'] ?? 'Terima kasih.' }}</p>
  </div>
</div>
