@props(['title' => 'Pelanggan umum', 'invoice' => 'Nota baru'])
<aside {{ $attributes->merge(['class' => 'bg-surface border-l border-line flex flex-col min-h-0 h-full']) }} aria-label="Panel Nota">
  <div class="p-4 border-b border-line space-y-3 shrink-0">
    {{ $header ?? '' }}
  </div>

  <div class="flex-1 min-h-0 overflow-y-auto px-4">
    {{ $items ?? $slot }}
  </div>

  <div class="receipt-tear shrink-0" aria-hidden="true"></div>

  <div class="bg-surface shrink-0">
    <div class="px-4 pb-3 space-y-2.5">
      {{ $summary ?? '' }}
    </div>
    {{ $footer ?? '' }}
  </div>
</aside>
