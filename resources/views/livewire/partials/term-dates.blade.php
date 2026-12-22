{{-- The dates of one term, by its place in the form. --}}
<div class="flex max-w-xl flex-wrap items-start gap-3 pt-1 pb-4">
    @foreach (['start' => 'First day', 'end' => 'Last day'] as $part => $label)
        @php($model = "form.terms.{$index}.{$part}")
        <div class="min-w-36 flex-1" wire:key="{{ $model }}">
            <label for="{{ $model }}" class="text-base/6 font-medium sm:text-sm/6">{{ $label }}</label>
            <input id="{{ $model }}" name="{{ $model }}" type="date" wire:model.live.debounce.500ms="{{ $model }}" @error($model) aria-invalid="true" aria-describedby="{{ $model }}-error" @enderror class="control mt-1">
            <x-error :for="$model" />
        </div>
    @endforeach
    <x-button icon="trash" class="mt-7" wire:click="removeTerm({{ $index }})">Remove term</x-button>
</div>
