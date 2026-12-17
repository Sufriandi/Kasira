<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
  <title>@yield('title', 'Kasira') - {{ store_settings()['store_name'] ?? 'Kasira' }}</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <style>[x-cloak]{display:none !important;}</style>
</head>
<body class="bg-canvas text-ink min-h-[100dvh] flex flex-col">
  @php
    $user = auth()->user();
    $activeShift = ($user && class_exists(\App\Models\CashierShift::class))
        ? \App\Models\CashierShift::where('user_id', $user->id)->where('status', 'OPEN')->latest('opened_at')->first()
        : null;
  @endphp

  {{-- Topbar 80px bergaya Manggis (design.md §6.2 & §7.2) --}}
  <header class="min-h-[72px] pos:h-[80px] px-4 lg:px-6 py-2.5 flex items-center justify-between gap-3 sticky top-0 z-20 bg-canvas/95 backdrop-blur-sm border-b border-line/70">
    <div class="min-w-0 flex items-center gap-3">
      <button
        type="button"
        x-data
        x-on:click="$store.drawer.toggle()"
        aria-label="Buka menu navigasi"
        class="size-12 rounded-full bg-surface border border-line text-ink flex items-center justify-center shrink-0 hover:border-primary-line hover:bg-primary-soft hover:text-primary transition-colors"
      >
        <x-icon name="menu" size="20" />
      </button>

      <div class="min-w-0 flex items-baseline gap-2 flex-wrap">
        <h1 class="text-[20px] sm:text-[24px] leading-8 font-semibold text-ink truncate">@yield('page_title', 'Kasira')</h1>
        @hasSection('breadcrumb_sub')
          <span class="text-[14px] text-ink-3 whitespace-nowrap">/ @yield('breadcrumb_sub')</span>
        @endif
      </div>
    </div>

    <div class="flex items-center gap-2 shrink-0" x-data>
      @yield('topbar_actions')

      {{-- Tanggal pill (desktop) --}}
      <div class="hidden xl:flex items-center gap-1.5">
        <x-pill icon="calendar" iconBg="bg-primary-soft text-primary">{{ now()->translatedFormat('D, d M Y') }}</x-pill>
      </div>

      {{-- Koneksi pill + Tombol Sinkron tepat di sebelahnya --}}
      <div class="inline-flex items-center gap-1.5">
        <button
          type="button"
          x-on:click="$store.connection.toggleManualOffline()"
          class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[48px] px-3 sm:px-4 rounded-full bg-surface border border-line text-[13px] sm:text-[14px] font-medium transition-colors hover:border-primary-line"
          :aria-label="$store.connection.isOnline ? 'Status Online. Klik untuk simulasi offline' : 'Status Offline. Klik untuk kembali online'"
        >
          <span class="size-2.5 rounded-full" :class="$store.connection.isOnline ? 'bg-success' : 'bg-warning'" aria-hidden="true"></span>
          <span :class="$store.connection.isOnline ? 'text-success' : 'text-warning'" x-text="$store.connection.isOnline ? 'Online' : 'Offline'">Online</span>
        </button>

        @if(Route::has('pos.sync'))
          <button
            type="button"
            x-on:click="$store.offlineQueue.syncAll('{{ route('pos.sync') }}')"
            :disabled="$store.offlineQueue.syncing || $store.connection.isOffline || $store.offlineQueue.count === 0"
            class="inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[48px] px-3 sm:px-4 rounded-full border text-[13px] sm:text-[14px] font-medium transition-colors disabled:opacity-50"
            :class="$store.offlineQueue.count > 0 && $store.connection.isOnline
              ? 'bg-primary text-white border-primary hover:bg-primary-hover'
              : 'bg-surface text-ink-2 border-line'"
            aria-label="Sinkronkan antrean transaksi offline"
          >
            <x-icon name="refresh-cw" size="16" x-bind:class="$store.offlineQueue.syncing ? 'animate-spin' : ''" />
            <span class="hidden sm:inline" x-text="$store.offlineQueue.syncing ? 'Menyinkron...' : 'Sinkron'">Sinkron</span>
            <span
              x-show="$store.offlineQueue.count > 0"
              x-cloak
              class="min-w-[20px] h-5 px-1.5 rounded-full text-[11.5px] font-bold flex items-center justify-center money"
              :class="$store.connection.isOnline ? 'bg-white text-primary' : 'bg-warning-bg text-warning'"
              x-text="$store.offlineQueue.count"
            ></span>
          </button>
        @endif
      </div>

      {{-- Shift pill + tombol power --}}
      @if($user && Route::has('shifts.open'))
        <div class="inline-flex items-center bg-surface border border-line rounded-full p-1 pl-3 gap-2">
          @if($activeShift)
            <span class="hidden sm:inline-flex items-center gap-1.5 text-[13px] font-medium text-success whitespace-nowrap">
              <span class="size-2 rounded-full bg-success" aria-hidden="true"></span>
              <span>Shift Buka</span>
            </span>
            <button
              type="button"
              x-on:click="$dispatch('open-close-shift-modal')"
              aria-label="Tutup shift kasir"
              title="Tutup shift"
              class="size-10 rounded-full bg-danger-bg text-danger flex items-center justify-center hover:bg-danger hover:text-white transition-colors"
            >
              <x-icon name="power" size="18" />
            </button>
          @else
            <span class="hidden sm:inline-flex items-center gap-1.5 text-[13px] font-medium text-danger whitespace-nowrap">
              <span class="size-2 rounded-full bg-danger" aria-hidden="true"></span>
              <span>Shift Tutup</span>
            </span>
            <button
              type="button"
              x-on:click="$dispatch('open-modal', 'open-shift-modal')"
              aria-label="Buka shift kasir"
              title="Buka shift"
              class="size-10 rounded-full bg-primary text-white flex items-center justify-center hover:bg-primary-hover transition-colors"
            >
              <x-icon name="power" size="18" />
            </button>
          @endif
        </div>
      @endif
    </div>
  </header>

  {{-- Banner offline tipis --}}
  <div
    x-data
    x-show="$store.connection.isOffline"
    x-cloak
    class="bg-warning-bg border-b border-warning/20 px-4 lg:px-6 py-2 text-[13px] font-medium text-warning flex items-center justify-between gap-2"
  >
    <span>Mode offline aktif. Transaksi tunai disimpan di perangkat ini.</span>
    @if(Route::has('sync.index'))
      <a href="{{ route('sync.index') }}" class="underline font-semibold whitespace-nowrap">Lihat antrean</a>
    @endif
  </div>

  {{-- Flash notifications --}}
  @if(session('success'))
    <div class="mx-4 lg:mx-6 mt-4 p-3.5 rounded-md bg-success-bg text-success text-[14px] font-medium" role="status">
      {{ session('success') }}
    </div>
  @endif
  @if(session('error'))
    <div class="mx-4 lg:mx-6 mt-4 p-3.5 rounded-md bg-danger-bg text-danger text-[14px] font-medium" role="alert">
      {{ session('error') }}
    </div>
  @endif

  {{-- Konten utama: dengan atau tanpa sidebar sekunder 296px --}}
  <main class="flex-1 min-w-0 p-4 lg:p-6 safe-bottom">
    @hasSection('sidebar')
      <div class="flex flex-col pos:flex-row gap-5 items-start">
        @yield('sidebar')
        <div class="flex-1 min-w-0 w-full">
          @yield('content')
        </div>
      </div>
    @else
      @yield('content')
    @endif
  </main>

  @if($user)
    <x-drawer />
    @include('components.shift-modals')
    @include('components.idle-lock-modal')
  @endif

  @stack('modals')
  <x-confirm-modal />
  <x-toast />
  @stack('scripts')
</body>
</html>
