<div
  x-data
  x-show="$store.confirm.open"
  x-cloak
  x-on:keydown.escape.window="$store.confirm.cancel()"
  class="fixed inset-0 z-[80] flex items-center justify-center p-4 bg-ink/30"
  role="alertdialog"
  aria-modal="true"
  aria-labelledby="confirm-modal-title"
  aria-describedby="confirm-modal-desc"
>
  <div
    x-on:click.outside="$store.confirm.cancel()"
    class="w-full max-w-[420px] bg-surface border border-line rounded-lg shadow-overlay p-6 space-y-4"
  >
    <div class="flex items-start gap-3.5">
      <div
        class="size-11 rounded-full flex items-center justify-center shrink-0"
        :class="{
          'bg-danger-bg text-danger': $store.confirm.variant === 'danger',
          'bg-warning-bg text-warning': $store.confirm.variant === 'warning',
          'bg-primary-soft text-primary': $store.confirm.variant === 'primary'
        }"
      >
        <x-icon name="alert-triangle" size="22" />
      </div>
      <div class="min-w-0 flex-1">
        <h2 id="confirm-modal-title" class="text-[18px] leading-6 font-semibold text-ink" x-text="$store.confirm.title"></h2>
        <p id="confirm-modal-desc" class="mt-1.5 text-[14px] leading-5 text-ink-2" x-text="$store.confirm.message"></p>
      </div>
    </div>

    <div class="flex justify-end gap-2.5 pt-2">
      <x-button variant="secondary" x-on:click="$store.confirm.cancel()">
        <span x-text="$store.confirm.cancelText"></span>
      </x-button>
      <button
        type="button"
        x-on:click="$store.confirm.accept()"
        class="inline-flex items-center justify-center min-h-[44px] px-5 rounded-full text-[14px] font-semibold text-white transition-all active:scale-[.98]"
        :class="$store.confirm.variant === 'danger' ? 'bg-danger hover:bg-danger/90' : 'bg-primary hover:bg-primary-hover'"
        x-text="$store.confirm.confirmText"
      ></button>
    </div>
  </div>
</div>
