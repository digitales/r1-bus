<div class="flex flex-wrap items-start gap-x-16 gap-y-10" @if ($live) wire:poll.60s.visible @endif>
    <div class="min-w-0 flex-1 basis-80 space-y-8">
        <div>
            <h2 class="text-lg/7 font-semibold sm:text-base/6">{{ $live ? 'Now, ' : '' }}{{ $at->format('l j F Y, H:i') }}</h2>
            <p class="mt-1 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">This is the page the R1 opens, with your saved stops. Tap its header to flip between outward and inward. Nothing you do here changes the R1.</p>
        </div>

        <x-moment-picker :at="$at" :live="$live">
            <x-button wire:click="show('{{ $nextStart->format('Y-m-d') }}', '{{ $nextStart->format('H:i') }}')">Next buses, {{ $nextStart->format('D j M, H:i') }}</x-button>
        </x-moment-picker>

        <x-moment-list :at="$at" :moments="$moments">None. The R1 only shows buses on weekdays, unless you tap Check now.</x-moment-list>
    </div>

    <div wire:loading.class="opacity-60" wire:target="show,step,now">
        <x-r1-moment :at="$at" :live="$live" />
    </div>
</div>
