<div
  x-data
  aria-live="polite"
  aria-atomic="true"
  class="fixed top-4 right-4 z-[70] flex flex-col gap-2 w-[min(360px,calc(100vw-2rem))] pointer-events-none"
>
  <template x-for="toast in $store.toast.items" :key="toast.id">
    <div
      class="pointer-events-auto bg-surface border border-line rounded-lg shadow-float p-3.5 pl-4 flex items-start justify-between gap-3 border-l-4"
      :class="{
        'border-l-success': toast.type === 'success',
        'border-l-danger': toast.type === 'danger',
        'border-l-warning': toast.type === 'warning',
        'border-l-info': toast.type === 'info'
      }"
      role="status"
    >
      <div class="text-[13.5px] leading-5 text-ink flex-1">
        <p x-text="toast.message"></p>
        <template x-if="toast.action">
          <button
            type="button"
            x-on:click="toast.action.handler(); $store.toast.dismiss(toast.id)"
            x-text="toast.action.label"
            class="mt-2 inline-flex items-center min-h-[36px] px-3.5 rounded-full bg-danger-bg text-danger text-[12.5px] font-semibold hover:bg-danger hover:text-white"
          ></button>
        </template>
      </div>
      <button
        type="button"
        x-on:click="$store.toast.dismiss(toast.id)"
        aria-label="Tutup pemberitahuan"
        class="inline-flex items-center justify-center size-8 -mr-1 -mt-1 rounded-full text-ink-3 hover:text-ink hover:bg-surface-sunken shrink-0"
      >
        <x-icon name="x" size="16" />
      </button>
    </div>
  </template>
</div>
