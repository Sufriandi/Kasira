{{-- Layar Kunci Otomatis setelah tidak aktif (FR-01.5) tanpa menghapus keranjang POS --}}
@php
  $idleMinutes = max(1, (int) (store_settings()['idle_lock_minutes'] ?? 15));
@endphp
<div
  x-data="{
    locked: false,
    password: '',
    error: '',
    unlocking: false,
    idleMs: {{ $idleMinutes }} * 60 * 1000,
    timer: null,
    init() {
      const reset = () => {
        if (this.locked) return;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
          this.locked = true;
          this.password = '';
          this.error = '';
          this.$nextTick(() => this.$refs.unlockPass?.focus());
        }, this.idleMs);
      };
      ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach((ev) => {
        window.addEventListener(ev, reset, { passive: true });
      });
      window.addEventListener('kasira:lock-screen', () => {
        this.locked = true;
        this.password = '';
        this.error = '';
        this.$nextTick(() => this.$refs.unlockPass?.focus());
      });
      reset();
    },
    async unlock() {
      this.error = '';
      if (!this.password) {
        this.error = 'Masukkan kata sandi Anda.';
        return;
      }
      this.unlocking = true;
      try {
        const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content');
        const res = await fetch('{{ route('lock.unlock') }}', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token || '',
          },
          body: JSON.stringify({ password: this.password }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
          this.error = data.message || 'Kata sandi tidak sesuai.';
          return;
        }
        this.locked = false;
        this.password = '';
        this.error = '';
        this.$store.toast.show('Layar dibuka kembali.', 'success');
      } catch {
        this.error = 'Gagal memeriksa kata sandi. Periksa koneksi.';
      } finally {
        this.unlocking = false;
      }
    }
  }"
  x-show="locked"
  x-cloak
  class="fixed inset-0 z-[70] bg-ink/60 backdrop-blur-sm flex items-center justify-center p-4"
  role="dialog"
  aria-modal="true"
  aria-labelledby="idle-lock-title"
>
  <div class="w-full max-w-[380px] bg-surface border border-line rounded-lg shadow-overlay p-6 space-y-4">
    <div class="flex items-center gap-3">
      <img src="{{ asset('images/kasira-logo.png') }}" alt="Kasira" width="44" height="44" class="size-11 rounded-md object-cover shrink-0">
      <div class="min-w-0">
        <h2 id="idle-lock-title" class="text-[17px] font-semibold text-ink">Layar Terkunci</h2>
        <p class="text-[12.5px] text-ink-2 truncate">{{ auth()->user()?->name }} &middot; Keranjang Anda tetap aman</p>
      </div>
    </div>

    <form x-on:submit.prevent="unlock()" class="space-y-3">
      <div>
        <label for="idle-unlock-password" class="block text-[13px] font-medium text-ink mb-1.5">Masukkan kata sandi</label>
        <input
          id="idle-unlock-password"
          x-ref="unlockPass"
          type="password"
          x-model="password"
          autocomplete="current-password"
          class="manggis-input w-full"
          placeholder="Kata sandi akun aktif"
        >
        <p x-show="error" x-text="error" class="mt-1.5 text-[12.5px] text-danger font-medium" role="alert"></p>
      </div>

      <x-button type="submit" variant="primary" class="w-full min-h-[46px]" x-bind:disabled="unlocking">
        <span x-text="unlocking ? 'Memeriksa...' : 'Buka Kunci'"></span>
      </x-button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="pt-2 border-t border-line text-center">
      @csrf
      <button type="submit" class="text-[13px] text-ink-2 hover:text-danger font-medium min-h-[36px] px-3">
        Ganti akun / Keluar
      </button>
    </form>
  </div>
</div>
