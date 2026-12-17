@props(['variant' => 'primary', 'type' => 'button', 'href' => null])
@php
$variants = [
    'pay' => 'w-full min-h-[72px] rounded-none bg-primary text-white text-[18px] leading-6 font-semibold hover:bg-primary-hover active:scale-[.99] disabled:bg-line disabled:text-ink-3 btn-pay-focus',
    'primary' => 'min-h-[44px] px-5 rounded-full bg-primary text-white text-[14px] font-semibold hover:bg-primary-hover active:scale-[.98] disabled:bg-line disabled:text-ink-3',
    'secondary' => 'min-h-[44px] px-5 rounded-full bg-surface text-ink border border-ink text-[14px] font-medium hover:bg-surface-sunken active:scale-[.98] disabled:border-line disabled:text-ink-3',
    'ghost' => 'min-h-[44px] px-4 rounded-full bg-surface-sunken text-ink text-[14px] font-medium hover:bg-primary-soft hover:text-primary active:scale-[.98] disabled:bg-line disabled:text-ink-3',
    'icon' => 'size-[44px] rounded-full bg-surface-sunken text-ink hover:bg-primary-soft hover:text-primary active:scale-[.98] disabled:bg-line disabled:text-ink-3 p-0',
    'danger' => 'min-h-[44px] px-5 rounded-full bg-danger text-white text-[14px] font-semibold hover:bg-danger/90 active:scale-[.98] disabled:bg-line disabled:text-ink-3',
    'text' => 'min-h-[44px] px-2 rounded-full bg-transparent text-primary text-[14px] font-medium hover:underline',
];
$classes = 'inline-flex items-center justify-center gap-2 transition-all duration-150 select-none ' . ($variants[$variant] ?? $variants['primary']);
@endphp
@if($href)
  <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
  </a>
@else
  <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
  </button>
@endif
