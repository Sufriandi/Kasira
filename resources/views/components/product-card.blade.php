@props(['product', 'categoryIndex' => 0, 'qtyInCart' => 0])
@php
$isOut = ((int) $product->stock) <= 0;
$isLow = ! $isOut && ((int) $product->stock) <= ((int) $product->min_stock);
@endphp
<button
  type="button"
  @disabled($isOut)
  {{ $attributes->merge([
    'class' => 'relative flex flex-col text-left bg-surface rounded-lg p-2 transition-all duration-150 border ' .
      ($qtyInCart > 0 ? 'border-2 border-primary' : 'border-line hover:border-primary-line') .
      ($isOut ? ' opacity-70' : ' active:scale-[.98]'),
  ]) }}
>
  <div class="relative w-full aspect-[4/3] rounded-md bg-surface-sunken overflow-hidden flex items-center justify-center p-2 {{ $isOut ? 'opacity-40' : '' }}">
    @if($product->image_path)
      <img src="{{ asset('storage/' . $product->image_path) }}" alt="{{ $product->name }}" width="160" height="120" class="w-full h-full object-contain">
    @else
      <span class="size-14 rounded-md flex items-center justify-center text-[18px] font-semibold {{ category_chip_classes($categoryIndex) }}">
        {{ $product->initials() }}
      </span>
    @endif

    @if($qtyInCart > 0)
      <span class="absolute top-2 right-2 min-w-[26px] h-[26px] px-1.5 rounded-full bg-primary text-white text-[12px] font-semibold flex items-center justify-center money">
        {{ $qtyInCart }}
      </span>
    @endif
  </div>

  <div class="mt-2.5 px-1 flex-1 flex flex-col justify-between gap-2">
    <div class="text-[15px] leading-[21px] font-medium text-ink line-clamp-2">{{ $product->name }}</div>
    <div class="space-y-1.5">
      <div class="flex items-center justify-between gap-1.5">
        @if($isOut)
          <x-chip status="OUT_OF_STOCK" />
        @elseif($isLow)
          <x-chip variant="warning" :label="'Sisa ' . $product->stock" />
        @else
          <x-chip :categoryIndex="$categoryIndex" :label="$product->category?->name ?? 'Umum'" class="max-w-[96px] truncate" />
        @endif
        <span class="money text-[15px] font-semibold text-ink shrink-0">{{ rupiah($product->sell_price) }}</span>
      </div>
      <div class="text-[12px] leading-4 text-ink-3">Stok {{ $product->stock }} {{ $product->unit }}</div>
    </div>
  </div>
</button>
