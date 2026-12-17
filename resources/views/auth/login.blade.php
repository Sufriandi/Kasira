@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
  <div class="w-full max-w-[400px] bg-surface border border-line rounded-lg p-6 sm:p-7">
    <div class="flex items-center gap-3 pb-5 border-b border-line">
      <img src="{{ asset('images/kasira-logo.png') }}" alt="Logo Kasira" width="48" height="48" class="size-12 rounded-md object-cover shrink-0">
      <div>
        <h1 class="text-[22px] leading-7 font-semibold text-ink">Kasira</h1>
        <p class="text-[13px] text-ink-2">{{ store_settings()['store_name'] }}</p>
      </div>
    </div>

    <form method="POST" action="{{ route('login.attempt') }}" class="mt-5 space-y-4">
      @csrf
      <div>
        <label for="email" class="block text-[13px] font-medium text-ink mb-1.5">Email</label>
        <input
          id="email"
          name="email"
          type="email"
          value="{{ old('email') }}"
          required
          autofocus
          autocomplete="username"
          aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
          placeholder="nama@toko.id"
          class="manggis-input w-full"
        >
        @error('email')
          <p class="mt-1 text-[12.5px] text-danger">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label for="password" class="block text-[13px] font-medium text-ink mb-1.5">Kata sandi</label>
        <input
          id="password"
          name="password"
          type="password"
          required
          autocomplete="current-password"
          aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
          class="manggis-input w-full"
        >
        @error('password')
          <p class="mt-1 text-[12.5px] text-danger">{{ $message }}</p>
        @enderror
      </div>

      @if(isset($devices) && $devices->count() > 1)
        <div>
          <label for="device_code" class="block text-[13px] font-medium text-ink mb-1.5">Perangkat kasir</label>
          <select id="device_code" name="device_code" class="manggis-input w-full">
            @foreach($devices as $dev)
              <option value="{{ $dev->device_code }}" @selected(($selectedDeviceCode ?? '') === $dev->device_code)>
                {{ $dev->device_code }} - {{ $dev->name }}
              </option>
            @endforeach
          </select>
          @error('device_code')
            <p class="mt-1 text-[12.5px] text-danger">{{ $message }}</p>
          @enderror
        </div>
      @elseif(isset($devices) && $devices->count() === 1)
        <input type="hidden" name="device_code" value="{{ $devices->first()->device_code }}">
        @error('device_code')
          <p class="text-[12.5px] text-danger">{{ $message }}</p>
        @enderror
      @endif

      @if(session('success'))
        <div class="p-3 rounded-md bg-success-bg text-success text-[13px] font-medium" role="status">
          {{ session('success') }}
        </div>
      @endif

      <label for="remember" class="inline-flex items-center gap-2 text-[13.5px] text-ink-2 select-none">
        <input id="remember" name="remember" type="checkbox" value="1" class="size-4 rounded border-line-strong text-primary focus:ring-primary">
        <span>Ingat sesi di perangkat ini</span>
      </label>

      <x-button type="submit" variant="primary" class="w-full min-h-[48px] text-[15px]">
        Masuk
      </x-button>
    </form>
  </div>
@endsection
