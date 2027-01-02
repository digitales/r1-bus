@php
    $last = App\Livewire\Setup::STEPS;
    $day = fn (string $date) => \Carbon\CarbonImmutable::parse($date)->format('j M Y');
@endphp
<div>
    @if ($step <= $last)
        <p class="text-base/6 text-neutral-600 sm:text-sm/6">Step {{ $step }} of {{ $last }}</p>
        <div class="mt-2 grid grid-cols-3 gap-1.5" aria-hidden="true">
            @for ($part = 1; $part <= $last; $part++)
                <span @class(['h-1 rounded-full', 'bg-night' => $part <= $step, 'bg-neutral-950/10' => $part > $step])></span>
            @endfor
        </div>
    @endif

    @if ($step === 1)
        <form wire:submit="saveSchool" wire:key="step-1" class="mt-8">
            <h1 class="font-display text-2xl font-semibold tracking-tight">Your school</h1>
            <p class="mt-2 text-base/6 text-pretty text-neutral-600">The term dates tell your dashboard which days have school. You can add days off later.</p>
            <div class="mt-6">
                <livewire:term-lookup :in-setup="true" key="term-lookup" />
                @if ($dates)
                    <ul role="list" aria-label="Term dates found" class="mb-8 divide-y divide-neutral-950/5 border-y border-neutral-950/10 text-base/6 tabular-nums">
                        @foreach ($dates['terms'] as $term)
                            <li class="py-2">
                                {{ $day($term['start']) }} to {{ $day($term['end']) }}
                                @if ($term['warning'] ?? null)
                                    <span class="block text-pretty text-amber-800 sm:text-sm/6">{{ $term['warning'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <x-field class="max-w-48" label="School finishes at" model="finish" type="time" />
            <div class="mt-8 flex items-center gap-2">
                <x-button type="submit" variant="primary" size="md" wire:loading.attr="disabled" wire:target="saveSchool">{{ $dates ? 'Save and continue' : 'Continue' }}</x-button>
                <x-button variant="ghost" size="md" wire:click="goTo(2)">Skip</x-button>
            </div>
        </form>
    @elseif ($step === 2)
        <div wire:key="step-2" class="mt-8">
            <h1 class="font-display text-2xl font-semibold tracking-tight">Where you travel from</h1>
            <p class="mt-2 text-base/6 text-pretty text-neutral-600">Add the stop you leave from, then the one you come home from. London buses only.</p>

            <form wire:submit="search" class="mt-6 flex items-center gap-2">
                <input type="search" name="stop-search" wire:model="query" placeholder="Bus stop name" aria-label="Bus stop name" class="control">
                <x-button type="submit" size="md" wire:loading.attr="disabled" wire:target="search">
                    <span wire:loading.remove wire:target="search">Search</span>
                    <span wire:loading wire:target="search">Searching…</span>
                </x-button>
            </form>
            @if ($problem)
                <x-banner kind="error" class="mt-3">{{ $problem }}</x-banner>
            @endif
            @if ($found)
                <p class="mt-4 text-base/6 text-pretty" role="status">Pick the one on your side of the road:</p>
                <ul role="list" class="mt-2 max-h-96 divide-y divide-neutral-950/5 overflow-y-auto rounded-lg ring-1 ring-neutral-950/10 [&.busy]:pointer-events-none [&.busy]:opacity-50" wire:loading.class="busy" wire:target="add">
                    @foreach ($found as $stop)
                        <li wire:key="found-{{ $stop['naptan_id'] }}"><x-stop-choice :stop="$stop" wire:click="add({{ Js::from($stop['naptan_id']) }})" /></li>
                    @endforeach
                </ul>
            @endif

            @if ($stops)
                <h2 class="mt-8 text-base/6 font-medium">Your stops</h2>
                <ul role="list" class="mt-2 divide-y divide-neutral-950/5 border-y border-neutral-950/10 text-base/6">
                    @foreach ($stops as $key => $stop)
                        <li wire:key="stop-{{ $key }}" class="flex items-center justify-between gap-4 py-2">
                            <span class="min-w-0"><span class="font-medium">{{ $stop['name'] }}{{ ($stop['letter'] ?? null) ? ', Stop '.$stop['letter'] : '' }}</span>
                                <span class="block text-neutral-600 sm:text-sm/6">{{ $stop['heading'] }}</span></span>
                            @if (! $hasTrips)
                                <x-remove label="Remove {{ $stop['name'] }}" wire:click="removeStop({{ Js::from((string) $key) }})" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <details class="mt-8 text-base/6" wire:ignore.self>
                <summary class="w-fit cursor-pointer font-medium">We go by train</summary>
                <div class="mt-4"><livewire:train-journeys key="train-journeys" /></div>
            </details>

            <div class="mt-8 flex items-center gap-2">
                <x-button variant="ghost" size="md" wire:click="goTo(1)">Back</x-button>
                <x-button variant="primary" size="md" wire:click="goTo(3)">Continue</x-button>
            </div>
        </div>
    @elseif ($step === 3)
        <form wire:submit="saveTrips" wire:key="step-3" class="mt-8">
            <h1 class="font-display text-2xl font-semibold tracking-tight">When you travel</h1>
            @if ($hasTrips)
                <p class="mt-2 text-base/6 text-pretty text-neutral-600">Your times are already set. You can change them under Your day.</p>
            @elseif (! $stops && ! $journeys)
                <p class="mt-2 text-base/6 text-pretty text-neutral-600">This needs a bus stop or a train journey. Go back to add one, or finish without.</p>
            @else
                <p class="mt-2 text-base/6 text-pretty text-neutral-600">At these times on a school day, your dashboard puts this stop or train first.</p>
                @foreach (['out' => 'To school', 'home' => 'Home again'] as $name => $label)
                    <fieldset class="mt-6 rounded-lg p-4 ring-1 ring-neutral-950/10">
                        <legend class="float-left mb-3 w-full text-base/6 font-medium">{{ $label }}</legend>
                        <div class="clear-both">
                            <label for="trip-{{ $name }}" class="text-base/6 sm:text-sm/6">Which one</label>
                            <div class="mt-1">
                                <x-select id="trip-{{ $name }}" name="trip-{{ $name }}" wire:model="trips.{{ $name }}.travel">
                                    <option value="">Not set</option>
                                    @foreach ($stops as $key => $stop)
                                        <option value="stop:{{ $key }}">{{ $stop['heading'] }}, from {{ $stop['name'] }}{{ ($stop['letter'] ?? null) ? ' '.$stop['letter'] : '' }}</option>
                                    @endforeach
                                    @foreach ($journeys as $id => $journey)
                                        <option value="journey:{{ $id }}">Train, {{ $journey->from->name }} to {{ $journey->to->name }}</option>
                                    @endforeach
                                </x-select>
                            </div>
                            <x-error for="trips.{{ $name }}.travel" />
                        </div>
                        <div class="mt-4 grid grid-cols-2 items-start gap-4">
                            <x-field label="From" model="trips.{{ $name }}.start" type="time" />
                            <x-field label="Until" model="trips.{{ $name }}.end" type="time" />
                        </div>
                    </fieldset>
                @endforeach
            @endif
            <div class="mt-8 flex items-center gap-2">
                <x-button variant="ghost" size="md" wire:click="goTo(2)">Back</x-button>
                <x-button type="submit" variant="primary" size="md" wire:loading.attr="disabled" wire:target="saveTrips">Finish</x-button>
            </div>
        </form>
    @else
        <div wire:key="done" class="mt-8">
            <h1 class="font-display text-2xl font-semibold tracking-tight">Your dashboard is ready</h1>
            <p class="mt-2 text-base/6 text-pretty text-neutral-600">You can change any of this later with "Change things" at the top of it.</p>
            <x-button :href="route('dashboard')" variant="primary" size="md" class="mt-6">Open your dashboard</x-button>

            <h2 class="mt-10 text-lg/7 font-semibold">Good to do next</h2>
            <ul role="list" class="mt-3 divide-y divide-neutral-950/5 border-y border-neutral-950/10 text-base/6">
                <li class="py-3"><span class="font-medium">Put it on your home screen.</span> <span class="text-neutral-600">Open your dashboard first. On an iPhone, press Share, then Add to Home Screen. On Android, open the browser menu and press Add to home screen.</span></li>
                <li class="py-3"><a href="{{ route('emails') }}" class="font-medium underline underline-offset-2">Forward a school email.</a> <span class="text-neutral-600">The dates and what to bring are picked out for you to check.</span></li>
                @if (auth()->user()->organiser)
                    <li class="py-3"><a href="{{ route('people') }}" class="font-medium underline underline-offset-2">Invite your family.</a> <span class="text-neutral-600">Each person signs in for themselves and sees the same dashboard.</span></li>
                @endif
                <li class="py-3"><a href="{{ route('devices') }}" class="font-medium underline underline-offset-2">Add a device.</a> <span class="text-neutral-600">Only if you have an Xteink X4 Pro or a Rabbit R1.</span></li>
            </ul>
        </div>
    @endif
</div>
