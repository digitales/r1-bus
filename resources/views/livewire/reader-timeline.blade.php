<div class="flex flex-wrap items-start gap-x-16 gap-y-10" @if ($live) wire:poll.60s.visible @endif>
    <div class="min-w-0 flex-1 basis-80 space-y-8">
        <div>
            <h2 class="text-lg/7 font-semibold sm:text-base/6">{{ $live ? 'Now, ' : '' }}{{ $at->format('l j F Y, H:i') }}</h2>
            <p class="mt-1 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Uses your saved settings, layout and approved school emails. Nothing you do here changes the X4 Pro. The morning weather is <a href="https://www.met.no/en" class="underline">MET Norway’s</a> forecast for the day’s first bus stop.</p>
        </div>

        <x-moment-picker :at="$at" :live="$live">
            @if ($nextSchoolDay)
                <x-button wire:click="show('{{ $nextSchoolDay->format('Y-m-d') }}', '{{ $at->format('H:i') }}')">Next school day, {{ $nextSchoolDay->format('D j M') }}</x-button>
            @endif
        </x-moment-picker>

        <x-moment-list :at="$at" :moments="$moments">None. This is not a school day, or nothing is set for it.</x-moment-list>
    </div>

    <div class="w-full max-w-sm" wire:loading.class="opacity-60" wire:target="show,step,now">
        <x-reader-moment :screen="$screen" :at="$at" :live="$live" />
    </div>
</div>
