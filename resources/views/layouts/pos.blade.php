<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
  <title>@yield('title', 'Kasir') - {{ store_settings()['store_name'] ?? 'Kasira' }}</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <style>[x-cloak]{display:none !important;}</style>
</head>
<body class="bg-canvas text-ink min-h-[100dvh]">
  @yield('content')

  @if(auth()->check())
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
