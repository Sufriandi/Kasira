<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
  <title>@yield('title', 'Masuk') - {{ store_settings()['store_name'] ?? 'Kasira' }}</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-canvas text-ink min-h-[100dvh] flex flex-col">
  <main class="flex-1 flex items-center justify-center p-4 safe-bottom">
    @yield('content')
  </main>
  <x-toast />
</body>
</html>
