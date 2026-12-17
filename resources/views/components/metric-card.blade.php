@props(['title', 'value', 'unit' => '', 'icon' => 'wallet', 'deltaAmount' => null, 'deltaPercent' => null, 'positive' => true])
<div {{ $attributes->merge(['class' => 'bg-surface border border-line rounded-lg p-4 flex flex-col justify-between gap-3']) }}>
  <div class="flex items-center gap-2.5">
    <span class="size-10 rounded-full bg-surface-sunken text-primary flex items-center justify-center shrink-0">
      <x-icon :name="$icon" size="20" />
    </span>
    <span class="text-[14px] font-medium text-ink-2 leading-5">{{ $title }}</span>
  </div>

  <div class="flex items-baseline justify-between gap-2">
    <div class="text-[28px] xl:text-[32px] leading-[38px] font-semibold text-ink money truncate">{{ $value }}</div>
    @if($unit !== '')
      <span class="text-[12px] font-medium text-ink-3 shrink-0">{{ $unit }}</span>
    @endif
  </div>

  @if($deltaAmount !== null || $deltaPercent !== null)
    <div class="flex flex-wrap items-center gap-2">
      @if($deltaAmount !== null)
        <span class="inline-flex items-center gap-1 h-6 px-2.5 rounded-sm text-[12px] font-medium money {{ $positive ? 'bg-success-bg text-success' : 'bg-danger-bg text-danger' }}">
          <span>{{ $positive ? '↑' : '↓' }}</span>
          <span>{{ $deltaAmount }}</span>
        </span>
      @endif
      @if($deltaPercent !== null)
        <span class="inline-flex items-center gap-1 h-6 px-2.5 rounded-sm text-[12px] font-medium money {{ $positive ? 'bg-success-bg text-success' : 'bg-danger-bg text-danger' }}">
          <span>{{ $deltaPercent }}</span>
        </span>
      @endif
    </div>
  @endif
</div>
