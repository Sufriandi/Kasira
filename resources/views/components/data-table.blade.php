@props(['columns' => [], 'emptyText' => 'Belum ada data untuk ditampilkan.'])
<div {{ $attributes->merge(['class' => 'bg-surface border border-line rounded-lg overflow-hidden']) }}>
  {{-- Tabel layar >= 600px dengan header pill terpisah (ciri khas referensi design.md §7.12) --}}
  <div class="hidden xs:block overflow-x-auto">
    <table class="w-full text-left border-collapse">
      <thead class="sticky top-0 z-10 bg-surface">
        <tr>
          @foreach($columns as $col)
            @php
              $label = is_array($col) ? $col['label'] : $col;
              $align = is_array($col) ? ($col['align'] ?? 'left') : 'left';
              $alignClass = $align === 'right' ? 'justify-end text-right' : ($align === 'center' ? 'justify-center text-center' : 'justify-start text-left');
            @endphp
            <th class="pt-3 pb-2 px-2 first:pl-4 last:pr-4 font-medium">
              <div class="h-10 px-3 rounded-full bg-surface-sunken text-[12px] leading-4 font-medium text-ink-2 flex items-center {{ $alignClass }} whitespace-nowrap">
                {{ $label }}
              </div>
            </th>
          @endforeach
        </tr>
      </thead>
      <tbody class="divide-y divide-line text-[14px]">
        {{ $slot }}
      </tbody>
    </table>
  </div>

  {{-- Daftar kartu untuk layar ponsel < 600px --}}
  @if(isset($mobile))
    <div class="xs:hidden divide-y divide-line">
      {{ $mobile }}
    </div>
  @else
    <div class="xs:hidden p-4 text-[13px] text-ink-3 text-center">
      {{ $emptyText }}
    </div>
  @endif

  @if(isset($pagination))
    <div class="px-4 py-3 border-t border-line">
      {{ $pagination }}
    </div>
  @endif
</div>
