<div class="space-y-12">
    <x-section title="Install the app" class="border-t-0! pt-0!" hint="The app file has this site's address and your private token inside, so don't share it.">
        <ol class="max-w-[62ch] list-decimal space-y-1 pl-5 text-base/6 text-neutral-600 sm:text-sm/6">
            <li>Copy <strong class="font-medium text-neutral-950">howsmycommute.xtapp</strong> to the top folder of the X4 Pro's SD card.</li>
            <li>On the X4 Pro, open it from All Files to install it.</li>
            <li>In Settings, Display, set Off wallpaper to Default.</li>
            <li>Open the app and tap "Use as lock screen".</li>
        </ol>
        <div class="mt-5 flex flex-wrap gap-2">
            <x-button :href="route('reader.app')" icon="arrow-down-tray">Download the app</x-button>
            <x-button wire:click="regenerateToken" wire:confirm="The X4 Pro will stop updating until you download and install the app again. Continue?">Replace the token</x-button>
        </div>
    </x-section>

    <details class="border-t border-neutral-950/10 pt-8" wire:ignore.self @if ($problems || $notice) open @endif>
        <summary class="cursor-pointer text-lg/7 font-semibold sm:text-base/6">Edit as JSON</summary>
        <p class="mt-1 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">The school details, timeline, stops and allowed senders as text, for copying or pasting a whole set. Saving replaces them all, except that stops are only added or changed, never removed.</p>
        <form wire:submit="saveJson" class="mt-5">
            <textarea name="json" wire:model="json" rows="18" spellcheck="false" aria-label="Settings as JSON" class="control font-mono"></textarea>
            @foreach ($problems as $problem)
                <x-banner kind="error" class="mt-2">{{ $problem }}</x-banner>
            @endforeach
            @if ($notice)
                <x-banner class="mt-2">{{ $notice }}</x-banner>
            @endif
            <x-button type="submit" class="mt-3">Save JSON</x-button>
        </form>
    </details>
</div>
