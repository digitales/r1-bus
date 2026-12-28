<div>
    <p class="max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">You do not need one. Your dashboard has everything, on any phone or computer. Add a device if you have it, and its pages appear in the menu.</p>
    <ul role="list" class="mt-6 divide-y divide-neutral-950/5 border-y border-neutral-950/10">
        @foreach ($devices as $device)
            @php($has = in_array($device, $owned, true))
            <li wire:key="{{ $device->value }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 py-4 text-base/6 sm:text-sm/6">
                <div class="min-w-0 flex-1 basis-60">
                    <p class="font-medium">{{ $device->label() }}</p>
                    <p class="text-pretty text-neutral-600">{{ $device->about() }}</p>
                </div>
                @if ($has)
                    <x-button :href="route($device->route())" aria-label="Set up the {{ $device->label() }}">Set up</x-button>
                    <x-button variant="ghost" wire:click="choose('{{ $device->value }}', false)" aria-label="Hide the {{ $device->label() }}">Hide</x-button>
                @else
                    <x-button wire:click="choose('{{ $device->value }}', true)" aria-label="We have a {{ $device->label() }}">We have one</x-button>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($owned)
        <p class="mt-4 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Hiding one only tidies the menu. It keeps working and its settings are kept, so replace its link or token first if it is lost or sold.</p>
    @endif
</div>
