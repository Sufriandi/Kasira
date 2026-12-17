@props(['name', 'price', 'qty' => 1, 'unit' => 'pcs', 'initials' => 'PR', 'imageUrl' => null, 'categoryClass' => 'bg-primary-soft text-primary'])
<div {{ $attributes->merge(['class' => 'py-3 flex gap-3 items-start receipt-dashed first:border-t-0']) }}>
  <div class="w-[84px] h-[64px] rounded-md bg-surface-sunken shrink-0 overflow-hidden flex items-center justify-center p-1.5">
    @if($imageUrl)
      <img src="{{ $imageUrl }}" alt="{{ $name }}" width="84" height="64" class="w-full h-full object-contain">
    @else
      <span class="size-10 rounded-sm flex items-center justify-center text-[13px] font-semibold {{ $categoryClass }}">{{ $initials }}</span>
    @endif
  </div>
  <div class="min-w-0 flex-1 flex flex-col justify-between gap-2">
    <div class="flex items-start justify-between gap-2">
      <div class="min-w-0">
        <div class="text-[14px] leading-5 font-medium text-ink truncate">{{ $name }}</div>
        <div class="text-[12px] text-ink-3 money">{{ rupiah($price) }} / {{ $unit }}</div>
      </div>
      {{ $actions ?? '' }}
    </div>
    <div class="flex items-center justify-between gap-2">
      <span class="text-[14px] font-semibold text-ink money">{{ rupiah($price * $qty) }}</span>
      {{ $stepper ?? '' }}
    </div>
  </div>
</div>
