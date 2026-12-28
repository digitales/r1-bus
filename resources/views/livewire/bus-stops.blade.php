<div class="space-y-12">
    <x-section title="Add a stop" :hint="$devices->all() === [] ? 'Stops you add here show on your dashboard.' : 'Stops you add here show on your dashboard, and your devices choose from them.'" class="border-t-0! pt-0!">
        <div class="max-w-xl">
            <form wire:submit="search" class="flex items-center gap-2">
                <input type="search" name="stop-search" wire:model="query" placeholder="Find a stop by name" aria-label="Find a stop by name" class="control">
                <x-button type="submit" wire:loading.attr="disabled" wire:target="search">
                    <span wire:loading.remove wire:target="search">Search</span>
                    <span wire:loading wire:target="search">Searching…</span>
                </x-button>
            </form>
            @if ($problem)
                <x-banner kind="error" class="mt-3">{{ $problem }}</x-banner>
            @endif
            @if ($found)
                <div class="mt-4 flex items-start justify-between gap-4">
                    <p class="text-base/6 text-pretty sm:text-sm/6" role="status">Found {{ count($found) }} {{ Str::plural('stop', count($found)) }} for "{{ $searched }}". Pick the one on your side of the road:</p>
                    <x-button variant="ghost" wire:click="clearSearch">Clear</x-button>
                </div>
                <ul role="list" class="mt-2 max-h-96 divide-y divide-neutral-950/5 overflow-y-auto rounded-lg ring-1 ring-neutral-950/10 [&.busy]:pointer-events-none [&.busy]:opacity-50" wire:loading.class="busy" wire:target="add">
                    @foreach ($found as $stop)
                        <li wire:key="found-{{ $stop['naptan_id'] }}">
                            <x-stop-choice :stop="$stop" wire:click="add({{ Js::from($stop['naptan_id']) }})" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </x-section>

    <form wire:submit="save">
        <x-section title="Your stops" :hint="'The title and routes are what your dashboard shows.'.($devices->has(App\Enums\Device::R1) ? ' The R1 shows every bus at a stop.' : '').' You can remove a stop once nothing uses it.'">
            <div class="space-y-6">
                @forelse ($form as $index => $row)
                    @php($stop = $stops[$row['key']] ?? null)
                    @continue($stop === null)
                    <div wire:key="stop-{{ $row['key'] }}" class="rounded-lg p-4 ring-1 ring-neutral-950/10">
                        <div class="flex min-h-8 items-start justify-between gap-4 text-base/6 sm:text-sm/6">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $stop['name'] }}{{ ($stop['letter'] ?? null) ? ', Stop '.$stop['letter'] : '' }}</p>
                                <p class="text-neutral-600">{{ ($stop['towards'] ?? null) ? 'Towards '.$stop['towards'].'. ' : '' }}TfL number {{ $stop['naptan_id'] }}</p>
                            </div>
                            @empty($uses[$row['key']])
                                <x-remove label="Remove {{ $stop['name'] }}" wire:click="remove({{ Js::from($row['key']) }})" />
                            @endempty
                        </div>
                        <div class="mt-3 grid items-start gap-x-6 gap-y-4 sm:grid-cols-3">
                            <x-field label="Title" model="form.{{ $index }}.heading" placeholder="To Holborn" />
                            <x-field label="Stop name" model="form.{{ $index }}.name" />
                            <x-field label="Only these routes" model="form.{{ $index }}.routes" placeholder="Every route" />
                        </div>
                        <p class="mt-3 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">{{ empty($uses[$row['key']]) ? 'On your dashboard.' : 'On your dashboard. Also used for: '.implode(', ', $uses[$row['key']]).'.' }}</p>
                    </div>
                @empty
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">No stops yet. Search for one above.</p>
                @endforelse
            </div>
        </x-section>

        <x-save-bar :notice="$notice" :unsaved="$unsaved" class="mt-8" />
    </form>
</div>
