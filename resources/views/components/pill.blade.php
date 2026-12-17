@props(['icon' => null, 'href' => null, 'as' => 'div', 'iconBg' => 'bg-surface-sunken text-ink'])
@php
$base = 'inline-flex items-center gap-2.5 min-h-[48px] px-2 pr-4 bg-surface rounded-full border border-line text-[14px] font-medium text-ink transition-colors';
@endphp
@if($href)
  <a href="{{ $href }}" {{ $attributes->merge(['class' => $base . ' hover:border-primary-line hover:bg-primary-soft/40']) }}>
    @if($icon)
      <span class="size-9 rounded-full flex items-center justify-center shrink-0 {{ $iconBg }}">
        <x-icon :name="$icon" size="18" />
      </span>
    @endif
    <span class="whitespace-nowrap">{{ $slot }}</span>
  </a>
@elseif($as === 'button')
  <button type="button" {{ $attributes->merge(['class' => $base . ' hover:border-primary-line hover:bg-primary-soft/40']) }}>
    @if($icon)
      <span class="size-9 rounded-full flex items-center justify-center shrink-0 {{ $iconBg }}">
        <x-icon :name="$icon" size="18" />
      </span>
    @endif
    <span class="whitespace-nowrap">{{ $slot }}</span>
  </button>
@else
  <div {{ $attributes->merge(['class' => $base]) }}>
    @if($icon)
      <span class="size-9 rounded-full flex items-center justify-center shrink-0 {{ $iconBg }}">
        <x-icon :name="$icon" size="18" />
      </span>
    @endif
    <span class="whitespace-nowrap">{{ $slot }}</span>
  </div>
@endif
