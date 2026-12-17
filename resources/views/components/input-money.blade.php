@props(['name', 'id' => null, 'value' => 0, 'label' => null, 'required' => false, 'error' => null, 'xModelRaw' => null])
@php
$inputId = $id ?? $name;
@endphp
<div x-data="{
  raw: Number(@js((int) round((float) old($name, $value ?? 0)))) || 0,
  display: '',
  init() {
    this.format();
  },
  format() {
    this.display = this.raw > 0 ? this.raw.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '0';
  },
  onInput(e) {
    const digits = e.target.value.replace(/[^0-9]/g, '');
    this.raw = digits ? parseInt(digits, 10) : 0;
    this.format();
    this.$dispatch('money-changed', { name: '{{ $name }}', value: this.raw });
  }
}">
  @if($label)
    <label for="{{ $inputId }}" class="block text-[13px] leading-5 font-medium text-ink mb-1.5">
      {{ $label }} @if($required)<span class="text-danger">*</span>@endif
    </label>
  @endif
  <div class="relative flex items-center">
    <span class="absolute left-3.5 text-[14px] font-semibold text-ink-2 select-none pointer-events-none">Rp</span>
    <input
      id="{{ $inputId }}"
      type="text"
      inputmode="numeric"
      autocomplete="off"
      x-model="display"
      x-on:input="onInput($event)"
      aria-invalid="{{ $error ? 'true' : 'false' }}"
      {{ $attributes->merge(['class' => 'manggis-input w-full pl-11 pr-3.5 text-right money font-semibold']) }}
    />
    <input type="hidden" name="{{ $name }}" x-bind:value="raw" />
  </div>
  @if($error)
    <p class="mt-1 text-[12.5px] text-danger">{{ $error }}</p>
  @endif
</div>
