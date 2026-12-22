<div class="space-y-12">
    @foreach ($cases as $case)
        @php($key = $case->value)
        @php($window = config("bus.windows.{$key}"))
        <x-section wire:key="card-{{ $key }}" :title="$case->label().' stops'" :hint="'The R1 shows these on weekdays from '.$window['start'].' to '.$window['end'].'.'">
            <div class="grid items-start gap-x-12 gap-y-10 md:grid-cols-2">
                @foreach ($directions as $direction)
                    @php($dir = $direction->value)
                    @php($current = $saved[$key][$dir] ?? null)
                    <div wire:key="direction-{{ $key }}-{{ $dir }}" class="min-w-0">
                        <h3 class="text-base/6 text-neutral-600 sm:text-sm/6">{{ $direction->label() }}</h3>

                        @if ($current)
                            <p class="mt-1 text-lg/7 font-medium">{{ $current->name }}@if ($current->stopLetter), Stop {{ $current->stopLetter }}@endif</p>
                            <p class="text-base/6 text-neutral-600 sm:text-sm/6">@if ($current->towards)towards {{ $current->towards }}@endif</p>
                        @else
                            <p class="mt-1 text-lg/7 text-neutral-500">No stop set</p>
                        @endif

                        <form wire:submit="search('{{ $key }}', '{{ $dir }}')" class="mt-4 flex items-center gap-2">
                            <input type="search" name="query-{{ $key }}-{{ $dir }}" wire:model="query.{{ $key }}.{{ $dir }}" placeholder="{{ $current ? 'Change stop' : 'Find a stop' }}" aria-label="Search {{ $key }} {{ $dir }} stop" class="control">
                            <x-button type="submit">
                                <span wire:loading.remove wire:target="search('{{ $key }}', '{{ $dir }}')">Search</span>
                                <span wire:loading wire:target="search('{{ $key }}', '{{ $dir }}')">Searching…</span>
                            </x-button>
                        </form>

                        @if ($problem[$key][$dir])
                            <x-banner kind="error" class="mt-3">{{ $problem[$key][$dir] }}</x-banner>
                        @endif

                        @if ($notice[$key][$dir])
                            <x-banner class="mt-3">{{ $notice[$key][$dir] }}</x-banner>
                        @endif

                        @if ($stops[$key][$dir])
                            <div class="mt-4 flex items-start justify-between gap-4">
                                <p class="text-base/6 text-pretty sm:text-sm/6" role="status">Found {{ count($stops[$key][$dir]) }} {{ Str::plural('stop', count($stops[$key][$dir])) }} for "{{ $searched[$key][$dir] }}". Pick the one you wait at:</p>
                                <x-button variant="ghost" wire:click="cancel('{{ $key }}', '{{ $dir }}')">Clear</x-button>
                            </div>
                            <ul role="list" class="mt-2 max-h-96 divide-y divide-neutral-950/5 overflow-y-auto rounded-lg ring-1 ring-neutral-950/10 [&.busy]:pointer-events-none [&.busy]:opacity-50" wire:loading.class="busy" wire:target="chooseStop">
                                @foreach ($stops[$key][$dir] as $stop)
                                    <li wire:key="stop-{{ $key }}-{{ $dir }}-{{ $stop['naptan_id'] }}">
                                        <x-stop-choice :stop="$stop" wire:click="chooseStop('{{ $key }}', '{{ $dir }}', {{ Js::from($stop['naptan_id']) }})" />
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-section>
    @endforeach

    <x-section title="R1 link" hint="Turn this into a QR code and scan it with the R1. Anyone with the link can see your bus times, so keep it private.">
        <div class="flex flex-wrap items-center gap-2">
            <code id="r1-link" class="min-w-0 flex-1 basis-64 rounded-md bg-neutral-100 px-3 py-2 font-mono text-base/6 break-all sm:text-sm/6">{{ $deviceUrl }}</code>
            <x-button icon="clipboard-document" data-copy="#r1-link"><span data-label>Copy</span></x-button>
            <x-button wire:click="regenerateToken" wire:confirm="The current R1 link will stop working. Continue?">Replace link</x-button>
        </div>
    </x-section>
</div>
