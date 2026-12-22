<div wire:poll.60s.visible>
    <x-reader-device label="The lock screen reader now">
        @if ($screen)
            <x-reader-screen :screen="$screen" />
        @else
            <div class="flex aspect-3/5 items-center justify-center bg-paper text-ink/70">Loading</div>
        @endif
    </x-reader-device>
</div>
