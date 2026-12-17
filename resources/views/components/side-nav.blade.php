@props(['items' => [], 'searchAction' => null, 'searchValue' => '', 'searchPlaceholder' => 'Cari...'])
@php
$store = store_settings();
@endphp
<div class="w-full pos:w-[296px] shrink-0 flex flex-col gap-3">
  {{-- Pencarian pill opsional pada desktop/tablet --}}
  @if($searchAction)
    <form method="GET" action="{{ $searchAction }}" class="hidden pos:block relative">
      <label for="sidenav-search" class="sr-only">{{ $searchPlaceholder }}</label>
      <input
        id="sidenav-search"
        name="q"
        type="text"
        value="{{ $searchValue }}"
        placeholder="{{ $searchPlaceholder }}"
        class="w-full h-12 pl-4 pr-11 rounded-full bg-surface border border-line text-[14px] text-ink placeholder:text-ink-3 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
      >
      <button type="submit" aria-label="Cari" class="absolute right-1.5 top-1/2 -translate-y-1/2 size-9 rounded-full bg-surface-sunken text-ink-2 flex items-center justify-center hover:bg-primary-soft hover:text-primary">
        <x-icon name="search" size="17" />
      </button>
    </form>
  @endif

  {{-- Navigasi sekunder: kartu 64px di >=900px, tab horizontal scroll di <900px --}}
  <nav aria-label="Navigasi modul" class="flex pos:flex-col gap-2 overflow-x-auto no-scrollbar pb-1 pos:pb-0">
    @foreach($items as $item)
      @if($item['show'] ?? true)
        <a
          href="{{ $item['href'] }}"
          class="shrink-0 pos:w-full min-h-[44px] pos:min-h-[64px] px-4 rounded-full pos:rounded-md flex items-center justify-between gap-3 text-[14px] pos:text-[15px] font-medium transition-colors border {{ ($item['active'] ?? false) ? 'bg-primary text-white border-primary' : 'bg-surface text-ink border-line hover:border-primary-line hover:bg-primary-soft/50' }}"
          @if($item['active'] ?? false) aria-current="page" @endif
        >
          <span class="flex items-center gap-3 min-w-0">
            @if(!empty($item['icon']))
              <span class="hidden pos:inline-flex size-9 rounded-full items-center justify-center shrink-0 {{ ($item['active'] ?? false) ? 'bg-white/20 text-white' : 'bg-surface-sunken text-ink-2' }}">
                <x-icon :name="$item['icon']" size="18" />
              </span>
            @endif
            <span class="truncate">{{ $item['label'] }}</span>
          </span>
          @if(isset($item['badge']) && $item['badge'] !== null && $item['badge'] !== '')
            <span class="px-2 py-0.5 rounded-sm text-[12px] font-semibold money {{ ($item['active'] ?? false) ? 'bg-white/20 text-white' : 'bg-primary-soft text-primary' }}">
              {{ $item['badge'] }}
            </span>
          @endif
        </a>
      @endif
    @endforeach
  </nav>

  {{-- Kartu brand di bawah sidebar pada layar >=900px --}}
  <div class="hidden pos:block mt-auto bg-surface border border-line rounded-lg p-4 space-y-3">
    <div class="flex items-center gap-3">
      <img src="{{ asset('images/kasira-logo.png') }}" alt="Logo Kasira" width="40" height="40" class="size-10 rounded-sm object-cover shrink-0">
      <div class="min-w-0">
        <div class="text-[14px] font-semibold text-ink truncate">{{ $store['store_name'] }}</div>
        <div class="text-[12px] text-ink-3 truncate">Kasira &middot; Kasir &amp; Stok</div>
      </div>
    </div>
    <p class="text-[12px] leading-4 text-ink-2">{{ $store['store_address'] }}</p>
    <div class="flex items-center gap-2 pt-1">
      <span class="inline-flex items-center h-7 px-3 rounded-full bg-surface-sunken text-[12px] text-ink-2">&copy; {{ date('Y') }} Kasira</span>
      @if(Route::has('settings.index'))
        <a href="{{ route('settings.index') }}" class="inline-flex items-center gap-1 h-7 px-3 rounded-full bg-surface-sunken text-[12px] font-medium text-ink hover:bg-primary-soft hover:text-primary">
          <x-icon name="help-circle" size="14" />
          <span>Info</span>
        </a>
      @endif
    </div>
  </div>
</div>
