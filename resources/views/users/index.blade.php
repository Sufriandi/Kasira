@extends('layouts.admin')

@section('title', 'Pengguna & Perangkat')
@section('page_title', 'Pengguna')
@section('breadcrumb_sub', $tab === 'perangkat' ? 'Perangkat Kasir' : ($tab === 'shift' ? 'Shift & Serah Terima' : 'Akun Pengguna'))

@section('sidebar')
  <x-side-nav
    :items="[
      ['label' => 'Akun Pengguna', 'icon' => 'users', 'href' => route('users.index', ['tab' => 'pengguna']), 'active' => $tab === 'pengguna'],
      ['label' => 'Perangkat Kasir', 'icon' => 'monitor-smartphone', 'href' => route('users.index', ['tab' => 'perangkat']), 'active' => $tab === 'perangkat', 'badge' => $devices->whereNull('revoked_at')->count()],
      ['label' => 'Shift & Serah Terima', 'icon' => 'clock', 'href' => route('users.index', ['tab' => 'shift']), 'active' => $tab === 'shift', 'badge' => $openShifts->count() > 0 ? $openShifts->count() : null],
    ]"
  />
@endsection

@section('content')
  <div class="space-y-4" x-data="{
    editUser: { id: null, name: '', email: '', role: 'cashier' },
    editDevice: { id: null, device_code: '', name: '' },
    forceShift: null,
    openEdit(user) {
      this.editUser = { ...user };
      this.$dispatch('open-modal', 'edit-user-modal');
    },
    openEditDevice(dev) {
      this.editDevice = { ...dev };
      this.$dispatch('open-modal', 'edit-device-modal');
    },
    openForceClose(shift) {
      this.forceShift = shift;
      this.$dispatch('open-modal', 'force-close-shift-modal');
    }
  }">
    @if($errors->any())
      <div class="p-3.5 rounded-md bg-danger-bg text-danger text-[13.5px]" role="alert">
        <ul class="list-disc list-inside space-y-0.5">
          @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    @if($tab === 'pengguna')
      <div class="bg-surface border border-line rounded-lg p-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-[14px] text-ink-2">Kelola akun Owner dan Kasir. Akun tidak dihapus permanen agar riwayat transaksi tetap utuh.</p>
        <x-button variant="primary" x-on:click="$dispatch('open-modal', 'create-user-modal')">
          <x-icon name="plus" size="18" />
          <span>Tambah Pengguna</span>
        </x-button>
      </div>

      <x-data-table
        :columns="[
          ['label' => 'Nama', 'align' => 'left'],
          ['label' => 'Email', 'align' => 'left'],
          ['label' => 'Peran', 'align' => 'center'],
          ['label' => 'Status', 'align' => 'center'],
          ['label' => 'Shift / Tx', 'align' => 'right'],
          ['label' => 'Aksi', 'align' => 'center'],
        ]"
      >
        @forelse($users as $u)
          <tr class="h-[52px] hover:bg-primary-soft/50 {{ !$u->is_active ? 'opacity-60' : '' }}">
            <td class="px-4 font-semibold text-ink">{{ $u->name }}</td>
            <td class="px-3 text-ink-2">{{ $u->email }}</td>
            <td class="px-3 text-center"><x-chip :status="$u->role" /></td>
            <td class="px-3 text-center">
              <x-chip :variant="$u->is_active ? 'success' : 'neutral'" :label="$u->is_active ? 'Aktif' : 'Nonaktif'" />
            </td>
            <td class="px-3 text-right money text-[13px] text-ink-2">{{ $u->shifts_count }} / {{ $u->transactions_count }}</td>
            <td class="px-4 text-center whitespace-nowrap">
              <div class="inline-flex items-center gap-1.5">
                <button
                  type="button"
                  x-on:click="openEdit(@js(['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role]))"
                  class="min-h-[36px] px-3 rounded-full bg-surface-sunken text-ink text-[12.5px] font-medium hover:bg-primary-soft hover:text-primary"
                >Ubah</button>

                @if($u->id !== auth()->id())
                  <form method="POST" action="{{ route('users.toggle', $u) }}" x-ref="toggleUser{{ $u->id }}" x-on:submit.prevent="$store.confirm.ask({
                    title: '{{ $u->is_active ? 'Nonaktifkan Pengguna' : 'Aktifkan Pengguna' }}',
                    message: '{{ $u->is_active ? 'Akun ' . e($u->name) . ' tidak akan bisa masuk lagi, tetapi seluruh riwayat transaksinya tetap aman.' : 'Aktifkan kembali akses masuk untuk ' . e($u->name) . '?' }}',
                    confirmText: '{{ $u->is_active ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan' }}',
                    variant: '{{ $u->is_active ? 'danger' : 'primary' }}',
                    onConfirm: () => $refs.toggleUser{{ $u->id }}.submit()
                  })">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="min-h-[36px] px-3 rounded-full text-[12.5px] font-medium {{ $u->is_active ? 'bg-danger-bg text-danger hover:bg-danger hover:text-white' : 'bg-success-bg text-success hover:bg-success hover:text-white' }}">
                      {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                    </button>
                  </form>
                @endif
              </div>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="6" class="py-8 text-center text-ink-2">Belum ada pengguna terdaftar.</td>
          </tr>
        @endforelse

        <x-slot:mobile>
          @foreach($users as $u)
            <div class="p-4 space-y-2 {{ !$u->is_active ? 'opacity-65' : '' }}">
              <div class="flex items-center justify-between gap-2">
                <div class="font-semibold text-ink">{{ $u->name }}</div>
                <div class="flex items-center gap-1.5">
                  <x-chip :status="$u->role" />
                  <x-chip :variant="$u->is_active ? 'success' : 'neutral'" :label="$u->is_active ? 'Aktif' : 'Nonaktif'" />
                </div>
              </div>
              <div class="text-[13px] text-ink-2">{{ $u->email }}</div>
              <div class="flex items-center justify-between pt-1 text-[12.5px] text-ink-3">
                <span>Shift: {{ $u->shifts_count }} &middot; Tx: {{ $u->transactions_count }}</span>
                <div class="flex gap-1.5">
                  <button type="button" x-on:click="openEdit(@js(['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role]))" class="min-h-[36px] px-3 rounded-full bg-surface-sunken text-ink font-medium">Ubah</button>
                </div>
              </div>
            </div>
          @endforeach
        </x-slot:mobile>
      </x-data-table>
    @elseif($tab === 'perangkat')
      <div class="bg-surface border border-line rounded-lg p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <p class="text-[14px] text-ink-2">Setiap komputer/tablet kasir terdaftar dengan kode unik untuk memisahkan shift dan antrean offline.</p>
          @if($currentDevice)
            <p class="text-[12.5px] text-primary font-medium mt-1">Browser ini terhubung ke: {{ $currentDevice->device_code }} ({{ $currentDevice->name }})</p>
          @endif
        </div>
        <x-button variant="primary" x-on:click="$dispatch('open-modal', 'create-device-modal')">
          <x-icon name="plus" size="18" />
          <span>Tambah Perangkat</span>
        </x-button>
      </div>

      <x-data-table
        :columns="[
          ['label' => 'Kode', 'align' => 'left'],
          ['label' => 'Nama Perangkat', 'align' => 'left'],
          ['label' => 'Shift Aktif', 'align' => 'left'],
          ['label' => 'Status', 'align' => 'center'],
          ['label' => 'Aksi', 'align' => 'center'],
        ]"
      >
        @foreach($devices as $dev)
          @php
            $openShift = $dev->shifts->first();
            $isCurrent = $currentDevice && $currentDevice->id === $dev->id;
          @endphp
          <tr class="h-[52px] hover:bg-primary-soft/50 {{ $dev->isRevoked() ? 'opacity-60' : '' }}">
            <td class="px-4 font-mono font-semibold text-ink">
              {{ $dev->device_code }}
              @if($isCurrent)
                <span class="ml-1.5 inline-flex px-2 py-0.5 rounded-sm bg-primary-soft text-primary font-sans text-[11px] font-semibold">Browser Ini</span>
              @endif
            </td>
            <td class="px-3 font-medium text-ink">{{ $dev->name }}</td>
            <td class="px-3 text-[13px] text-ink-2">
              @if($openShift)
                <span class="text-success font-medium">{{ $openShift->user?->name }}</span>
                <span class="text-ink-3 text-[12px]">({{ $openShift->opened_at->format('d/m H.i') }})</span>
              @else
                <span class="text-ink-3">Tidak ada shift aktif</span>
              @endif
            </td>
            <td class="px-3 text-center">
              <x-chip :variant="$dev->isRevoked() ? 'danger' : 'success'" :label="$dev->isRevoked() ? 'Dicabut' : 'Aktif'" />
            </td>
            <td class="px-4 text-center whitespace-nowrap">
              <div class="inline-flex items-center gap-1.5">
                @if(!$dev->isRevoked() && !$isCurrent)
                  <form method="POST" action="{{ route('devices.select', $dev) }}">
                    @csrf
                    <button type="submit" class="min-h-[36px] px-3 rounded-full bg-primary-soft text-primary text-[12.5px] font-medium hover:bg-primary hover:text-white">Pakai di Sini</button>
                  </form>
                @endif
                <button type="button" x-on:click="openEditDevice(@js(['id' => $dev->id, 'device_code' => $dev->device_code, 'name' => $dev->name]))" class="min-h-[36px] px-3 rounded-full bg-surface-sunken text-ink text-[12.5px] font-medium hover:bg-primary-soft hover:text-primary">Ubah</button>
                <form method="POST" action="{{ route('devices.revoke', $dev) }}" x-ref="revokeDev{{ $dev->id }}" x-on:submit.prevent="$store.confirm.ask({
                  title: '{{ $dev->isRevoked() ? 'Aktifkan Perangkat' : 'Cabut Akses Perangkat' }}',
                  message: '{{ $dev->isRevoked() ? 'Aktifkan kembali perangkat ' . e($dev->device_code) . '?' : 'Cabut akses perangkat ' . e($dev->device_code) . '? Kasir tidak akan dapat masuk atau bertransaksi di perangkat ini.' }}',
                  confirmText: '{{ $dev->isRevoked() ? 'Aktifkan' : 'Ya, Cabut' }}',
                  variant: '{{ $dev->isRevoked() ? 'primary' : 'danger' }}',
                  onConfirm: () => $refs.revokeDev{{ $dev->id }}.submit()
                })">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="min-h-[36px] px-3 rounded-full text-[12.5px] font-medium {{ $dev->isRevoked() ? 'bg-success-bg text-success' : 'bg-danger-bg text-danger' }}">
                    {{ $dev->isRevoked() ? 'Aktifkan' : 'Cabut' }}
                  </button>
                </form>
              </div>
            </td>
          </tr>
        @endforeach

        <x-slot:mobile>
          @foreach($devices as $dev)
            <div class="p-4 space-y-2">
              <div class="flex items-center justify-between">
                <div class="font-semibold text-ink">{{ $dev->device_code }} - {{ $dev->name }}</div>
                <x-chip :variant="$dev->isRevoked() ? 'danger' : 'success'" :label="$dev->isRevoked() ? 'Dicabut' : 'Aktif'" />
              </div>
              <div class="flex gap-2">
                <button type="button" x-on:click="openEditDevice(@js(['id' => $dev->id, 'device_code' => $dev->device_code, 'name' => $dev->name]))" class="min-h-[36px] px-3 rounded-full bg-surface-sunken text-[12.5px] font-medium">Ubah</button>
              </div>
            </div>
          @endforeach
        </x-slot:mobile>
      </x-data-table>
    @else
      {{-- Tab Shift & Serah Terima --}}
      <div class="bg-surface border border-line rounded-lg p-4 space-y-2">
        <h2 class="text-[16px] font-semibold text-ink">Shift Aktif Saat Ini ({{ $openShifts->count() }})</h2>
        <p class="text-[13.5px] text-ink-2">Owner dapat menutup paksa shift kasir yang lupa ditutup agar perangkat dapat dipakai kasir berikutnya.</p>
      </div>

      @if($openShifts->count() > 0)
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          @foreach($openShifts as $os)
            <div class="bg-surface border border-line rounded-lg p-4 flex items-center justify-between gap-3">
              <div class="min-w-0">
                <div class="font-semibold text-ink">{{ $os->user?->name ?? '-' }}</div>
                <div class="text-[12.5px] text-ink-2">{{ $os->device?->device_code ?? 'DEV-01' }} &middot; Buka {{ $os->opened_at->format('d/m/Y H.i') }}</div>
                <div class="text-[12.5px] text-ink-3 money">Modal awal: {{ rupiah($os->opening_cash) }}</div>
              </div>
              <button
                type="button"
                x-on:click="openForceClose(@js(['id' => $os->id, 'user' => $os->user?->name, 'device' => $os->device?->device_code ?? 'DEV-01', 'opened_at' => $os->opened_at->format('d/m/Y H.i')]))"
                class="inline-flex items-center justify-center gap-2 rounded-full bg-danger text-white hover:bg-danger/90 font-medium px-4 shrink-0 min-h-[40px] text-[13px] transition-colors"
              >
                Tutup Paksa
              </button>
            </div>
          @endforeach
        </div>
      @endif

      <x-data-table
        :columns="[
          ['label' => 'Kasir / Perangkat', 'align' => 'left'],
          ['label' => 'Buka / Tutup', 'align' => 'left'],
          ['label' => 'Modal Awal', 'align' => 'right'],
          ['label' => 'Ekspektasi / Aktual', 'align' => 'right'],
          ['label' => 'Selisih', 'align' => 'right'],
          ['label' => 'Setor / Sisa Laci', 'align' => 'right'],
          ['label' => 'Catatan', 'align' => 'left'],
        ]"
      >
        @foreach($recentShifts as $sh)
          @php $diff = (int) round((float) ($sh->cash_difference ?? 0)); @endphp
          <tr class="h-[54px] hover:bg-primary-soft/50 text-[13px]">
            <td class="px-4">
              <div class="font-semibold text-ink">{{ $sh->user?->name ?? '-' }}</div>
              <div class="font-mono text-[11.5px] text-ink-3">{{ $sh->device?->device_code ?? 'DEV-01' }} &middot; {{ $sh->status }}</div>
            </td>
            <td class="px-3 money text-ink-2 whitespace-nowrap">
              <div>{{ $sh->opened_at->format('d/m H.i') }}</div>
              <div class="text-[11.5px] text-ink-3">{{ $sh->closed_at ? $sh->closed_at->format('d/m H.i') : 'Masih buka' }}</div>
            </td>
            <td class="px-3 text-right money">{{ rupiah($sh->opening_cash) }}</td>
            <td class="px-3 text-right money">
              @if($sh->status === 'CLOSED')
                <div class="text-ink-2">{{ rupiah($sh->expected_cash) }}</div>
                <div class="font-semibold text-ink">{{ rupiah($sh->actual_cash) }}</div>
              @else
                <span class="text-ink-3">Hitung buta</span>
              @endif
            </td>
            <td class="px-3 text-right money font-semibold {{ $sh->status === 'CLOSED' ? ($diff === 0 ? 'text-success' : 'text-danger') : 'text-ink-3' }}">
              {{ $sh->status === 'CLOSED' ? rupiah($diff) : '-' }}
            </td>
            <td class="px-3 text-right money">
              @if($sh->status === 'CLOSED')
                <div class="text-ink-2">Setor: {{ rupiah($sh->cash_deposited ?? 0) }}</div>
                <div class="font-semibold text-primary">Sisa: {{ rupiah($sh->closing_float ?? 0) }}</div>
              @else
                <span class="text-ink-3">-</span>
              @endif
            </td>
            <td class="px-4 text-[12px] text-ink-2 max-w-[200px]">
              @if($sh->handover_note)
                <div><strong class="text-ink">Serah terima:</strong> {{ $sh->handover_note }}</div>
              @endif
              @if($sh->difference_note)
                <div><strong class="text-danger">Selisih:</strong> {{ $sh->difference_note }}</div>
              @endif
              @if(!$sh->handover_note && !$sh->difference_note)
                <span class="text-ink-3">-</span>
              @endif
            </td>
          </tr>
        @endforeach

        <x-slot:mobile>
          @foreach($recentShifts as $sh)
            <div class="p-4 space-y-1.5 text-[13px]">
              <div class="flex justify-between font-semibold text-ink">
                <span>{{ $sh->user?->name }} ({{ $sh->device?->device_code ?? 'DEV-01' }})</span>
                <span>{{ $sh->status }}</span>
              </div>
              <div class="text-ink-2 money">Modal: {{ rupiah($sh->opening_cash) }} &middot; Sisa laci: {{ $sh->status === 'CLOSED' ? rupiah($sh->closing_float ?? 0) : '-' }}</div>
              @if($sh->difference_note)
                <div class="text-danger text-[12px]">{{ $sh->difference_note }}</div>
              @endif
            </div>
          @endforeach
        </x-slot:mobile>
      </x-data-table>
    @endif

    {{-- Modal Tambah Pengguna --}}
    <x-modal name="create-user-modal" title="Tambah Pengguna Baru">
      <form method="POST" action="{{ route('users.store') }}" class="space-y-4">
        @csrf
        <div>
          <label for="create-name" class="block text-[13px] font-medium text-ink mb-1.5">Nama lengkap</label>
          <input id="create-name" name="name" type="text" required class="manggis-input w-full" value="{{ old('name') }}">
        </div>
        <div>
          <label for="create-email" class="block text-[13px] font-medium text-ink mb-1.5">Email</label>
          <input id="create-email" name="email" type="email" required class="manggis-input w-full" value="{{ old('email') }}">
        </div>
        <div class="grid grid-cols-1 xs:grid-cols-2 gap-3">
          <div>
            <label for="create-role" class="block text-[13px] font-medium text-ink mb-1.5">Peran</label>
            <select id="create-role" name="role" class="manggis-input w-full">
              <option value="cashier">Kasir</option>
              <option value="owner">Owner</option>
            </select>
          </div>
          <div>
            <label for="create-pin" class="block text-[13px] font-medium text-ink mb-1.5">PIN Owner 6 digit (opsional)</label>
            <input id="create-pin" name="pin" type="password" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="6 digit angka" class="manggis-input w-full font-mono">
          </div>
        </div>
        <div>
          <label for="create-password" class="block text-[13px] font-medium text-ink mb-1.5">Kata sandi</label>
          <input id="create-password" name="password" type="password" required minlength="6" class="manggis-input w-full">
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'create-user-modal')">Batal</x-button>
          <x-button type="submit" variant="primary">Simpan Pengguna</x-button>
        </div>
      </form>
    </x-modal>

    {{-- Modal Ubah Pengguna --}}
    <x-modal name="edit-user-modal" title="Ubah Data Pengguna">
      <form method="POST" :action="'/pengguna/' + editUser.id" class="space-y-4">
        @csrf
        @method('PUT')
        <div>
          <label for="edit-name" class="block text-[13px] font-medium text-ink mb-1.5">Nama lengkap</label>
          <input id="edit-name" name="name" type="text" required class="manggis-input w-full" x-model="editUser.name">
        </div>
        <div>
          <label for="edit-email" class="block text-[13px] font-medium text-ink mb-1.5">Email</label>
          <input id="edit-email" name="email" type="email" required class="manggis-input w-full" x-model="editUser.email">
        </div>
        <div class="grid grid-cols-1 xs:grid-cols-2 gap-3">
          <div>
            <label for="edit-role" class="block text-[13px] font-medium text-ink mb-1.5">Peran</label>
            <select id="edit-role" name="role" class="manggis-input w-full" x-model="editUser.role">
              <option value="cashier">Kasir</option>
              <option value="owner">Owner</option>
            </select>
          </div>
          <div>
            <label for="edit-pin" class="block text-[13px] font-medium text-ink mb-1.5">PIN baru 6 digit (opsional)</label>
            <input id="edit-pin" name="pin" type="password" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="Kosongkan jika tetap" class="manggis-input w-full font-mono">
          </div>
        </div>
        <div>
          <label for="edit-password" class="block text-[13px] font-medium text-ink mb-1.5">Kata sandi baru (opsional)</label>
          <input id="edit-password" name="password" type="password" minlength="6" placeholder="Kosongkan jika tidak diganti" class="manggis-input w-full">
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'edit-user-modal')">Batal</x-button>
          <x-button type="submit" variant="primary">Simpan Perubahan</x-button>
        </div>
      </form>
    </x-modal>

    {{-- Modal Tambah Perangkat --}}
    <x-modal name="create-device-modal" title="Tambah Perangkat Kasir">
      <form method="POST" action="{{ route('devices.store') }}" class="space-y-4">
        @csrf
        <div>
          <label for="dev-name" class="block text-[13px] font-medium text-ink mb-1.5">Nama perangkat</label>
          <input id="dev-name" name="name" type="text" required placeholder="Contoh: Tablet Kasir 2" class="manggis-input w-full">
        </div>
        <div>
          <label for="dev-code" class="block text-[13px] font-medium text-ink mb-1.5">Kode perangkat (opsional, otomatis jika kosong)</label>
          <input id="dev-code" name="device_code" type="text" placeholder="DEV-02" class="manggis-input w-full font-mono uppercase">
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'create-device-modal')">Batal</x-button>
          <x-button type="submit" variant="primary">Tambah Perangkat</x-button>
        </div>
      </form>
    </x-modal>

    {{-- Modal Ubah Perangkat --}}
    <x-modal name="edit-device-modal" title="Ubah Nama Perangkat">
      <form method="POST" :action="'/perangkat/' + editDevice.id" class="space-y-4">
        @csrf
        @method('PUT')
        <div class="p-3 rounded-md bg-canvas font-mono text-[13px] text-ink-2" x-text="'Kode: ' + editDevice.device_code"></div>
        <div>
          <label for="edit-dev-name" class="block text-[13px] font-medium text-ink mb-1.5">Nama perangkat</label>
          <input id="edit-dev-name" name="name" type="text" required x-model="editDevice.name" class="manggis-input w-full">
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'edit-device-modal')">Batal</x-button>
          <x-button type="submit" variant="primary">Simpan</x-button>
        </div>
      </form>
    </x-modal>

    {{-- Modal Tutup Paksa Shift oleh Owner --}}
    <x-modal name="force-close-shift-modal" title="Tutup Paksa Shift Kasir">
      <template x-if="forceShift">
        <form method="POST" :action="'/shift/' + forceShift.id + '/tutup-paksa'" class="space-y-4">
          @csrf
          <div class="p-3.5 rounded-md bg-warning-bg text-warning text-[13.5px]">
            Anda akan menutup paksa shift milik <strong x-text="forceShift.user"></strong> di perangkat <strong x-text="forceShift.device"></strong> (dibuka <span x-text="forceShift.opened_at"></span>).
          </div>
          <div>
            <label for="force-reason" class="block text-[13px] font-medium text-ink mb-1.5">Alasan tutup paksa <span class="text-danger">*</span></label>
            <textarea id="force-reason" name="difference_note" rows="2" required minlength="5" placeholder="Contoh: Kasir lupa menutup shift saat pulang" class="manggis-input w-full py-2 min-h-[72px]"></textarea>
          </div>
          <div class="flex justify-end gap-2 pt-2">
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'force-close-shift-modal')">Batal</x-button>
            <x-button type="submit" variant="danger">Ya, Tutup Paksa</x-button>
          </div>
        </form>
      </template>
    </x-modal>
  </div>
@endsection
