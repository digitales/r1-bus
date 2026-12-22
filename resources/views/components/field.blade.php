@props(['label', 'model', 'hint' => null, 'type' => 'text'])
<div {{ $attributes->only('class')->class('min-w-0') }}>
    <label for="{{ $model }}" class="text-base/6 font-medium sm:text-sm/6">{{ $label }}</label>
    <input id="{{ $model }}" name="{{ $model }}" type="{{ $type }}" wire:model="{{ $model }}"
        @error($model) aria-invalid="true" aria-describedby="{{ $model }}-error" @enderror {{ $attributes->except('class')->class('control mt-1') }}>
    @if ($hint)
        <p class="mt-1 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">{{ $hint }}</p>
    @endif
    <x-error :for="$model" />
</div>
