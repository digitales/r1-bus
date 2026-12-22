<div @if ($live) wire:poll.60s.visible @endif>
    @if ($screen)
        <x-reader-moment :screen="$screen" :at="$at" :live="$live" />
    @else
        <x-reader-device label="The X4 Pro">
            <div class="flex aspect-3/5 items-center justify-center bg-paper text-ink/70">Loading</div>
        </x-reader-device>
    @endif
</div>
