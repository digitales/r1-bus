<div class="space-y-12">
    <form wire:submit="save" class="space-y-12">
        <x-section title="School" class="border-t-0 pt-0">
            <div class="grid max-w-xl items-start gap-6 sm:grid-cols-2">
                <x-field label="Class" model="form.class" hint="Shown above the week." />
                <x-field label="Normal finish time" model="form.normal_finish" type="time" />
            </div>
        </x-section>

        <x-section title="Term dates" hint="Out of term the reader only says when school is back. Give a half term by adding the two halves separately.">
            <x-slot:actions><x-button icon="plus" wire:click="addRow('terms')">Add term</x-button></x-slot:actions>
            <div class="max-w-xl space-y-4">
                @forelse ($form['terms'] as $index => $term)
                    <div wire:key="term-{{ $index }}" class="flex items-start gap-3">
                        <x-field class="flex-1" label="First day" model="form.terms.{{ $index }}.start" type="date" />
                        <x-field class="flex-1" label="Last day" model="form.terms.{{ $index }}.end" type="date" />
                        <x-remove label="Remove this term" wire:click="removeRow('terms', {{ $index }})" class="mt-7" />
                    </div>
                @empty
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">No terms yet. The reader stays blank until you add one.</p>
                @endforelse
            </div>

            <div class="mt-8 flex max-w-xl items-center justify-between gap-4">
                <h3 class="text-base/6 font-medium sm:text-sm/6">Days off in term time</h3>
                <x-button icon="plus" wire:click="addRow('closed')">Add day off</x-button>
            </div>
            <div class="mt-3 grid max-w-xl gap-x-6 gap-y-3 sm:grid-cols-2">
                @forelse ($form['closed'] as $index => $day)
                    <div wire:key="closed-{{ $index }}">
                        <div class="flex items-center gap-1">
                            <input type="date" name="closed-{{ $index }}" wire:model="form.closed.{{ $index }}.date" aria-label="Day off" @error("form.closed.{$index}.date") aria-invalid="true" @enderror class="control">
                            <x-remove label="Remove this day off" wire:click="removeRow('closed', {{ $index }})" />
                        </div>
                        <x-error for="form.closed.{{ $index }}.date" />
                    </div>
                @empty
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">None added.</p>
                @endforelse
            </div>
        </x-section>

        <x-section title="Stops" hint="The stops the reader can show. Search for a new one below.">
            <div class="space-y-6">
                @foreach ($form['stops'] as $index => $stop)
                    <div wire:key="stop-{{ $stop['key'] }}" class="rounded-lg p-4 ring-1 ring-neutral-950/10">
                        <div class="flex items-center justify-between gap-4">
                            <p class="min-w-0 text-base/6 text-neutral-600 sm:text-sm/6">{{ $stop['letter'] ? 'Stop '.$stop['letter'].', ' : '' }}TfL number {{ $stop['naptan_id'] }}</p>
                            <x-remove label="Remove {{ $stop['name'] }}" wire:click="removeRow('stops', {{ $index }})" />
                        </div>
                        <div class="mt-2 grid items-start gap-x-6 gap-y-4 sm:grid-cols-3">
                            <x-field label="Title on the reader" model="form.stops.{{ $index }}.heading" placeholder="To Holborn" />
                            <x-field label="Stop name" model="form.stops.{{ $index }}.name" />
                            <x-field label="Only these routes" model="form.stops.{{ $index }}.routes" placeholder="Every route" />
                        </div>
                    </div>
                @endforeach

                <div class="max-w-xl">
                    <div class="flex items-center gap-2">
                        {{-- Not a form of its own: Enter here searches instead of saving. --}}
                        <input type="search" name="stop-search" wire:model="stopQuery" wire:keydown.enter.prevent="searchStops" placeholder="Find a stop by name" aria-label="Find a stop by name" class="control">
                        <x-button wire:click="searchStops" wire:loading.attr="disabled" wire:target="searchStops">
                            <span wire:loading.remove wire:target="searchStops">Search</span>
                            <span wire:loading wire:target="searchStops">Searching…</span>
                        </x-button>
                    </div>
                    @if ($stopProblem)
                        <x-banner kind="error" class="mt-3">{{ $stopProblem }}</x-banner>
                    @endif
                    @if ($foundStops)
                        <div class="mt-4 flex items-start justify-between gap-4">
                            <p class="text-base/6 sm:text-sm/6" role="status">Pick the one on your side of the road:</p>
                            <x-button variant="ghost" wire:click="clearSearch">Clear</x-button>
                        </div>
                        <ul role="list" class="mt-2 max-h-96 divide-y divide-neutral-950/5 overflow-y-auto rounded-lg ring-1 ring-neutral-950/10">
                            @foreach ($foundStops as $stop)
                                <li wire:key="found-{{ $stop['naptan_id'] }}">
                                    <x-stop-choice :stop="$stop" wire:click="addStop({{ Js::from($stop['naptan_id']) }})" />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </x-section>

        <x-section title="Bus times" hint="When to show buses on a school day. The rest of the day shows the school week.">
            @if ($form['stops'])
                <x-slot:actions><x-button icon="plus" wire:click="addRow('periods')">Add times</x-button></x-slot:actions>
            @endif
            <div class="divide-y divide-neutral-950/5">
                @forelse ($form['periods'] as $index => $period)
                    <div wire:key="period-{{ $index }}" class="flex items-start gap-3 py-4 first:pt-0">
                        <div class="grid min-w-0 flex-1 grid-cols-2 items-start gap-x-4 gap-y-3 md:grid-cols-[--spacing(34)_--spacing(34)_1fr_auto]">
                            <x-field label="From" model="form.periods.{{ $index }}.start" type="time" />
                            <x-field label="Until" model="form.periods.{{ $index }}.end" type="time" />
                            <div class="min-w-0 max-md:col-span-2">
                                <label for="period-stop-{{ $index }}" class="text-base/6 font-medium sm:text-sm/6">Show</label>
                                <div class="mt-1">
                                    <x-select id="period-stop-{{ $index }}" name="period-stop-{{ $index }}" wire:model="form.periods.{{ $index }}.stop">
                                        <option value="">Pick a stop</option>
                                        @foreach ($form['stops'] as $stop)
                                            <option value="{{ $stop['key'] }}">{{ $stop['heading'] ?: 'No title' }}, from {{ $stop['name'] }}</option>
                                        @endforeach
                                    </x-select>
                                </div>
                                <x-error for="form.periods.{{ $index }}.stop" />
                            </div>
                            <label class="flex items-center gap-2 text-base/6 max-md:col-span-2 sm:text-sm/6 md:mt-8.5">
                                <input type="checkbox" name="period-follows-{{ $index }}" wire:model="form.periods.{{ $index }}.follows_finish" class="size-5 accent-neutral-950 sm:size-4">
                                Moves with an early finish
                            </label>
                        </div>
                        <x-remove label="Remove these times" wire:click="removeRow('periods', {{ $index }})" class="mt-7" />
                    </div>
                @empty
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">{{ $form['stops'] ? 'None yet.' : 'Add a stop first.' }}</p>
                @endforelse
            </div>
        </x-section>

        <x-section title="Who can send school emails" hint="One address or domain per line. Emails from anyone else are kept for you to look at, but the AI does not read them.">
            <textarea name="allowed-senders" wire:model="form.allowed_senders" rows="4" spellcheck="false" placeholder="school.example" aria-label="Allowed senders" class="control max-w-xl"></textarea>
            <x-error for="form.allowed_senders" />
        </x-section>

        <div class="sticky bottom-0 -mx-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-neutral-950/10 bg-white px-4 py-3 sm:-mx-6 sm:px-6">
            <x-button type="submit" variant="primary" size="md" wire:loading.attr="disabled" wire:target="save">Save</x-button>
            <div class="min-w-0 text-base/6 sm:text-sm/6">
                @if ($errors->any())
                    <p class="text-red-700" role="alert">Not saved. Fix what is marked in red.</p>
                @elseif ($notice)
                    <p class="text-green-700" role="status" wire:dirty.remove wire:target="form">{{ $notice }}</p>
                @elseif ($unsaved)
                    <p class="text-neutral-600">You have changes to save.</p>
                @endif
            </div>
        </div>
    </form>

    <x-section title="Install on the reader" hint="The app file has this site's address and your private token inside, so don't share it.">
        <ol class="max-w-[62ch] list-decimal space-y-1 pl-5 text-base/6 text-neutral-600 sm:text-sm/6">
            <li>Copy <strong class="font-medium text-neutral-950">howsmycommute.xtapp</strong> to the top folder of the reader's SD card.</li>
            <li>On the reader, open it from All Files to install it.</li>
            <li>In Settings, Display, set Off wallpaper to Default.</li>
            <li>Open the app and tap "Use as lock screen".</li>
        </ol>
        <div class="mt-5 flex flex-wrap gap-2">
            <x-button :href="route('reader.app')" icon="arrow-down-tray">Download the app</x-button>
            <x-button wire:click="regenerateToken" wire:confirm="The reader will stop updating until you download and install the app again. Continue?">Replace the token</x-button>
        </div>
    </x-section>

    <details class="border-t border-neutral-950/10 pt-8" wire:ignore.self @if ($problems) open @endif>
        <summary class="cursor-pointer text-lg/7 font-semibold sm:text-base/6">Edit as JSON</summary>
        <p class="mt-1 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">The same settings as text, for pasting a whole set at once. Saving here replaces everything above.</p>
        <form wire:submit="saveJson" class="mt-5">
            <textarea name="json" wire:model="json" rows="18" spellcheck="false" aria-label="Reader settings as JSON" class="control font-mono"></textarea>
            @foreach ($problems as $problem)
                <x-banner kind="error" class="mt-2">{{ $problem }}</x-banner>
            @endforeach
            <x-button type="submit" class="mt-3">Save JSON</x-button>
        </form>
    </details>
</div>
