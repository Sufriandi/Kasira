@props(['name', 'title' => '', 'maxWidth' => 'max-w-[480px]', 'persistent' => false])
<div
  x-data="{ open: false }"
  x-on:open-modal.window="if ($event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}') { open = true; $nextTick(() => $refs.dialog?.focus()); }"
  x-on:close-modal.window="if (!$event.detail || $event.detail === '{{ $name }}') { open = false; }"
  x-on:keydown.escape.window="if (open && !{{ $persistent ? 'true' : 'false' }}) { open = false; }"
  x-show="open"
  x-cloak
  class="fixed inset-0 z-50 flex items-center justify-center xs:p-4 bg-ink/20"
  role="dialog"
  aria-modal="true"
  aria-labelledby="modal-title-{{ $name }}"
>
  <div
    @if(!$persistent) x-on:click.outside="open = false" @endif
    x-ref="dialog"
    tabindex="-1"
    class="w-full {{ $maxWidth }} max-xs:max-w-none max-xs:h-[100dvh] max-xs:rounded-none bg-surface xs:border border-line xs:rounded-lg shadow-overlay flex flex-col max-h-[100dvh] xs:max-h-[92dvh] overflow-hidden focus:outline-none"
  >
    @if($title)
      <div class="flex items-center justify-between px-5 py-4 border-b border-line shrink-0">
        <h2 id="modal-title-{{ $name }}" class="text-[18px] leading-6 font-semibold text-ink">{{ $title }}</h2>
        @if(!$persistent)
          <button type="button" x-on:click="open = false" aria-label="Tutup dialog" class="inline-flex items-center justify-center size-11 -mr-2 rounded-full bg-surface-sunken text-ink-2 hover:bg-danger-bg hover:text-danger">
            <x-icon name="x" size="18" />
          </button>
        @endif
      </div>
    @endif
    <div class="p-5 overflow-y-auto flex-1 safe-bottom">
      {{ $slot }}
    </div>
  </div>
</div>
