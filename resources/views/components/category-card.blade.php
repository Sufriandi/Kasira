@props(['name', 'count' => 0, 'icon' => 'layers', 'active' => false])
<button
  type="button"
  {{ $attributes->merge([
    'class' => 'w-[128px] h-[120px] shrink-0 rounded-md p-3 flex flex-col justify-between text-left transition-all duration-150 border ' .
      ($active
        ? 'border-[1.5px] border-primary bg-primary-soft text-ink'
        : 'border-line bg-surface text-ink hover:border-primary-line'),
  ]) }}
>
  <span class="size-10 rounded-full flex items-center justify-center {{ $active ? 'bg-primary text-white' : 'bg-surface-sunken text-ink-2' }}">
    <x-icon :name="$icon" size="20" />
  </span>
  <div class="min-w-0">
    <div class="text-[15px] leading-5 font-medium truncate">{{ $name }}</div>
    <div class="mt-0.5 text-[12px] leading-4 text-ink-3">{{ $count }} produk</div>
  </div>
</button>
