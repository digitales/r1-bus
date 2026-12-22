<div class="space-y-12">
    <x-section title="Schedule" hint="What the R1 shows on weekdays. Each choice saves straight away." class="border-t-0! pt-0!">
        <x-slot:actions><x-button :href="route('buses')">Edit stops</x-button></x-slot:actions>
        <div class="space-y-8">
            @foreach ($cases as $slot)
                @php($window = config("bus.windows.{$slot->value}"))
                <div wire:key="slot-{{ $slot->value }}">
                    <h3 class="text-base/6 font-medium sm:text-sm/6">{{ $slot->label() }}, {{ $window['start'] }} to {{ $window['end'] }}</h3>
                    <div class="mt-3 grid items-start gap-x-6 gap-y-4 sm:grid-cols-2">
                        @foreach ($directions as $direction)
                            @php($id = $slot->value.'-'.$direction->value)
                            @php($current = $assigned[$slot->value][$direction->value] ?? '')
                            <div wire:key="direction-{{ $id }}" class="min-w-0">
                                <label for="{{ $id }}" class="text-base/6 text-neutral-600 sm:text-sm/6">{{ $direction->label() }}</label>
                                <div class="mt-1">
                                    <x-select id="{{ $id }}" name="{{ $id }}" wire:change="choose('{{ $slot->value }}', '{{ $direction->value }}', $event.target.value)">
                                        <option value="">{{ $stops ? 'No stop' : 'Add a stop in Bus times first' }}</option>
                                        @foreach ($stops as $key => $stop)
                                            <option value="{{ $key }}" @selected((string) $key === $current)>{{ $stop['name'] }}{{ ($stop['letter'] ?? null) ? ', Stop '.$stop['letter'] : '' }}{{ ($stop['towards'] ?? null) ? ', towards '.$stop['towards'] : '' }}</option>
                                        @endforeach
                                    </x-select>
                                </div>
                                <p role="status" class="mt-1 text-base/6 text-green-700 sm:text-sm/6">{{ $saved === $slot->value.'.'.$direction->value ? 'Saved.' : '' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </x-section>

    <x-section title="R1 link" hint="Turn this into a QR code and scan it with the R1. Anyone with the link can see your bus times, so keep it private.">
        <div class="flex flex-wrap items-center gap-2">
            <code id="r1-link" class="min-w-0 flex-1 basis-64 rounded-md bg-neutral-100 px-3 py-2 font-mono text-base/6 break-all sm:text-sm/6">{{ $deviceUrl }}</code>
            <x-button icon="clipboard-document" data-copy="#r1-link"><span data-label>Copy</span></x-button>
            <x-button wire:click="regenerateToken" wire:confirm="The current R1 link will stop working. Continue?">Replace link</x-button>
        </div>
    </x-section>
</div>
