@php
  $user = auth()->user();
  $isOwner = $user && method_exists($user, 'isOwner') ? $user->isOwner() : (($user->role ?? '') === 'owner');
  $initials = $user ? collect(explode(' ', trim($user->name)))->filter()->take(2)->map(fn($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') : 'KS';
  $drawerItems = [
      ['label' => 'Kasir', 'icon' => 'shopping-basket', 'route' => 'pos.index', 'active' => request()->routeIs('pos.*'), 'show' => true],
      ['label' => 'Aktivitas', 'icon' => 'receipt-text', 'route' => 'history.index', 'active' => request()->routeIs('history.*', 'kasbon.*', 'sync.*'), 'show' => true],
      ['label' => 'Laporan', 'icon' => 'chart-no-axes-column', 'route' => 'reports.index', 'active' => request()->routeIs('reports.*'), 'show' => $isOwner],
      ['label' => 'Stok', 'icon' => 'boxes', 'route' => 'stock.index', 'active' => request()->routeIs('stock.*', 'products.*', 'categories.*'), 'show' => $isOwner],
      ['label' => 'Pengguna', 'icon' => 'user-cog', 'route' => 'users.index', 'active' => request()->routeIs('users.*'), 'show' => $isOwner],
      ['label' => 'Pengaturan', 'icon' => 'sliders-horizontal', 'route' => 'settings.index', 'active' => request()->routeIs('settings.*'), 'show' => true],
  ];
@endphp

<div
  x-data
  x-show="$store.drawer.open"
  x-cloak
  x-on:keydown.escape.window="$store.drawer.close()"
  class="fixed inset-0 z-50 flex"
  role="dialog"
  aria-modal="true"
  aria-label="Menu navigasi utama"
>
  <div
    x-on:click="$store.drawer.close()"
    class="fixed inset-0 bg-ink/20 transition-opacity"
    aria-hidden="true"
  ></div>

  <aside class="relative z-10 w-[min(308px,88vw)] h-[100dvh] bg-surface shadow-overlay flex flex-col justify-between overflow-y-auto">
    <div>
      {{-- Header Logo & Profil + Tombol Tutup --}}
      <div class="p-4 space-y-3 border-b border-line">
        <div class="flex items-center justify-between gap-2">
          <div class="flex items-center gap-2.5 min-w-0">
            <img src="{{ asset('images/kasira-logo.png') }}" alt="Logo Kasira" width="36" height="36" class="size-9 rounded-sm object-cover shrink-0">
            <span class="text-[17px] font-bold text-ink truncate">Kasira</span>
          </div>

          <button
            type="button"
            x-on:click="$store.drawer.close()"
            aria-label="Tutup menu navigasi"
            class="size-11 rounded-full bg-danger-bg text-danger flex items-center justify-center shrink-0 hover:bg-danger hover:text-white transition-colors"
          >
            <x-icon name="x" size="20" />
          </button>
        </div>

        @if($user)
          <div class="flex items-center gap-2.5 min-w-0 bg-surface-sunken rounded-full py-1.5 pl-1.5 pr-4">
            <div class="size-9 rounded-full bg-primary text-white flex items-center justify-center text-[12px] font-semibold shrink-0">
              {{ $initials }}
            </div>
            <div class="min-w-0">
              <div class="text-[14px] font-semibold text-ink truncate">{{ $user->name }}</div>
              <div class="text-[12px] text-ink-3 truncate">{{ $isOwner ? 'Owner' : 'Kasir' }}</div>
            </div>
          </div>
        @endif
      </div>

      {{-- Daftar Menu 72px --}}
      <nav aria-label="Navigasi aplikasi" class="py-2">
        @foreach($drawerItems as $item)
          @if($item['show'] && Route::has($item['route']))
            <a
              href="{{ route($item['route']) }}"
              x-on:click="$store.drawer.close()"
              class="h-[72px] px-4 flex items-center gap-3.5 text-[16px] font-medium transition-colors {{ $item['active'] ? 'bg-primary-soft text-primary font-semibold' : 'text-ink hover:bg-surface-sunken' }}"
              @if($item['active']) aria-current="page" @endif
            >
              <span class="size-11 rounded-full flex items-center justify-center shrink-0 {{ $item['active'] ? 'bg-primary text-white' : 'bg-surface-sunken text-ink-2' }}">
                <x-icon :name="$item['icon']" size="20" />
              </span>
              <span>{{ $item['label'] }}</span>
            </a>
          @endif
        @endforeach
      </nav>
    </div>

    {{-- Bagian Bawah: Keluar (ditolak bila antrean offline belum kosong) --}}
    @if($user && Route::has('logout'))
      <div class="p-4 border-t border-line safe-bottom">
        <form
          method="POST"
          action="{{ route('logout') }}"
          x-on:submit="if ($store.offlineQueue.count > 0) { $event.preventDefault(); $store.toast.show('Sinkronkan seluruh antrean offline sebelum keluar.', 'warning'); }"
        >
          @csrf
          <button
            type="submit"
            class="w-full min-h-[52px] px-2 pr-4 rounded-full bg-surface-sunken hover:bg-danger-bg text-ink hover:text-danger flex items-center justify-between gap-3 text-[15px] font-medium transition-colors"
          >
            <span class="flex items-center gap-3">
              <span class="size-10 rounded-full bg-danger text-white flex items-center justify-center">
                <x-icon name="log-out" size="18" />
              </span>
              <span>Keluar</span>
            </span>
            <span x-show="$store.offlineQueue.count > 0" x-cloak class="px-2.5 py-0.5 rounded-sm bg-warning-bg text-warning text-[12px] font-medium">
              <span x-text="$store.offlineQueue.count"></span> antre
            </span>
          </button>
        </form>
      </div>
    @endif
  </aside>
</div>
