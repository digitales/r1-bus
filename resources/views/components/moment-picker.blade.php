@props(['at', 'live'])
{{-- Picks the time to preview, for a component that uses PicksMoment. --}}
<div {{ $attributes->class('space-y-4') }}>
    <div class="flex max-w-md flex-wrap items-end gap-4">
        <label class="min-w-36 flex-1 text-base/6 font-medium sm:text-sm/6">Date
            <input type="date" name="date" value="{{ $at->format('Y-m-d') }}" wire:key="date-{{ $at->format('Ymd') }}" wire:change="show($event.target.value, '{{ $at->format('H:i') }}')" class="control mt-1 font-normal">
        </label>
        <label class="min-w-28 flex-1 text-base/6 font-medium sm:text-sm/6">Time
            <input type="time" name="time" value="{{ $at->format('H:i') }}" wire:key="time-{{ $at->format('Hi') }}" wire:change="show('{{ $at->format('Y-m-d') }}', $event.target.value)" class="control mt-1 font-normal">
        </label>
    </div>
    <div class="flex flex-wrap gap-2">
        <x-button wire:click="now" :disabled="$live">Now</x-button>
        <x-button wire:click="step(-15)">15 min earlier</x-button>
        <x-button wire:click="step(15)">15 min later</x-button>
        {{ $slot }}
    </div>
</div>
