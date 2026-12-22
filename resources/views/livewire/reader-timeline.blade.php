<div class="flex flex-wrap items-start gap-x-16 gap-y-10" @if ($live) wire:poll.60s.visible @endif>
    <div class="min-w-0 flex-1 basis-80 space-y-8">
        <div>
            <h2 class="text-lg/7 font-semibold sm:text-base/6">{{ $live ? 'Now, ' : '' }}{{ $at->format('l j F Y, H:i') }}</h2>
            <p class="mt-1 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Uses your saved settings, layout and approved school emails. Nothing you do here changes the reader.</p>
        </div>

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
            @if ($nextSchoolDay)
                <x-button wire:click="show('{{ $nextSchoolDay->format('Y-m-d') }}', '{{ $at->format('H:i') }}')">Next school day, {{ $nextSchoolDay->format('D j M') }}</x-button>
            @endif
        </div>

        <div>
            <h3 class="text-base/6 font-medium sm:text-sm/6">Changes on this day</h3>
            @if ($moments)
                <ul role="list" class="mt-2 max-w-md divide-y divide-neutral-950/5 overflow-hidden rounded-lg ring-1 ring-neutral-950/10">
                    @foreach ($moments as $moment)
                        <li>
                            <button type="button" wire:click="show('{{ $at->format('Y-m-d') }}', '{{ $moment['time'] }}')" @if ($moment['time'] === $at->format('H:i')) aria-current="time" @endif
                                class="flex w-full cursor-pointer gap-4 px-4 py-2.5 text-left text-base/6 hover:bg-neutral-950/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 aria-[current=time]:bg-neutral-950/5 aria-[current=time]:font-medium sm:text-sm/6">
                                <span class="tabular-nums">{{ $moment['time'] }}</span>
                                <span class="min-w-0">{{ $moment['label'] }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-1 text-base/6 text-neutral-600 sm:text-sm/6">None. This is not a school day, or nothing is set for it.</p>
            @endif
        </div>
    </div>

    <figure class="w-full max-w-sm" wire:loading.class="opacity-60" wire:target="show,step,now">
        <x-reader-device label="The lock screen reader at this time"><x-reader-screen :screen="$screen" /></x-reader-device>
        @if ($source && ! $live)
            <figcaption class="mt-3 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">{{ $source }} only gives live times, so these are the {{ $screen['mode'] }} due now, not at {{ $at->format('H:i') }}.</figcaption>
        @endif
    </figure>
</div>
