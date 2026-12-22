@props(['notice', 'unsaved'])
{{-- For a form whose fields are in "form" and that saves with "save". --}}
<div {{ $attributes->class('sticky bottom-0 -mx-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-neutral-950/10 bg-white px-4 py-3 sm:-mx-6 sm:px-6') }}>
    <x-button type="submit" variant="primary" size="md" wire:loading.attr="disabled" wire:target="save">Save</x-button>
    <div class="min-w-0 text-base/6 sm:text-sm/6">
        @if ($errors->any())
            <p class="text-red-700" role="alert">Not saved. Fix what is marked in red.</p>
        @elseif ($notice)
            <p class="text-green-700" role="status" wire:dirty.remove wire:target="form">{{ $notice }}</p>
        @elseif ($unsaved)
            <p class="text-neutral-600">You have changes to save.</p>
        @endif
    </div>
    {{ $slot }}
</div>
