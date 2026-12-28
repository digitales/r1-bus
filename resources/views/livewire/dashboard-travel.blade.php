@php($clock = fn (?int $time) => $time === null ? '' : \Carbon\CarbonImmutable::createFromTimestamp($time, config('bus.timezone'))->format('H:i'))
<div>
{{-- Old times are worse than none, so they fade when the page has not heard back for a while.
     This is inside the root because that element is there before the times load, too early for its attributes to count. --}}
<div class="flex flex-col gap-10" wire:poll.30s x-data="freshness" data-at="{{ $now->getTimestamp() }}">
    <p x-cloak x-show="old" role="status" class="rounded-lg bg-amber-50 px-3 py-2.5 text-base/6 text-amber-950 sm:text-sm/6">These times are old. Trying again.</p>

    @if ($stops)
        <section aria-labelledby="buses" class="space-y-8" :class="old && 'opacity-40'">
            <h2 id="buses" class="sr-only">Buses</h2>
            @foreach ($stops as $key => ['stop' => $place, 'buses' => $buses, 'warnings' => $warnings, 'stale' => $stale])
                <div wire:key="stop-{{ $key }}">
                    <h3 class="font-display text-xl/7 font-semibold tracking-tight">{{ $place['heading'] }}</h3>
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">{{ $place['name'] }}{{ ($place['letter'] ?? null) ? ', Stop '.$place['letter'] : '' }}</p>
                    @foreach ($warnings as $warning)
                        <p class="mt-2 flex gap-2 rounded-lg bg-amber-50 px-3 py-2 text-base/6 text-amber-950 sm:text-sm/6">
                            <x-icon name="exclamation-triangle" class="h-lh" />
                            <span class="min-w-0"><span class="font-medium">{{ $warning['label'] }}</span> {{ $warning['text'] }}{{ $warning['detail'] ? '. '.$warning['detail'] : '' }}</span>
                        </p>
                    @endforeach
                    @if ($buses === null)
                        <p class="mt-2 text-base/6 text-neutral-600">TfL is not answering. Trying again shortly.</p>
                    @elseif ($buses === [])
                        <p class="mt-2 text-base/6 text-neutral-600">No buses due.</p>
                    @else
                        <ul role="list" class="mt-2 divide-y divide-neutral-950/5">
                            @foreach ($buses as $bus)
                                <li class="flex items-center gap-4 py-2">
                                    <span class="min-w-14 rounded-md bg-bus px-2 py-1 text-center text-base/6 font-semibold text-white tabular-nums">{{ $bus['route'] }}</span>
                                    <span class="min-w-0 flex-1 truncate text-base/6">{{ $bus['destination'] }}</span>
                                    <span class="text-lg/6 font-semibold tabular-nums">{{ $bus['minutes'] < 1 ? 'due' : $bus['minutes'].' min' }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($stale)
                            <p class="mt-1 text-base/6 text-amber-800 sm:text-sm/6">Old times, TfL is not answering.</p>
                        @endif
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    @if ($journeys)
        <section aria-labelledby="trains" @class(['space-y-8', 'order-first' => $trainsFirst]) :class="old && 'opacity-40'">
            <h2 id="trains" class="sr-only">Trains</h2>
            @foreach ($journeys as $id => ['journey' => $trip, 'trains' => $trains, 'problem' => $problem, 'stale' => $stale])
                <div wire:key="journey-{{ $id }}">
                    <h3 class="font-display text-xl/7 font-semibold tracking-tight">{{ $trip->heading() }}</h3>
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">Trains from {{ $trip->from->name }}</p>
                    @if ($problem)
                        <p class="mt-2 text-base/6 text-neutral-600">{{ $problem }}</p>
                    @elseif ($trains === [])
                        <p class="mt-2 text-base/6 text-neutral-600">No direct trains in the next {{ config('trains.look_ahead_minutes') / 60 }} hours.</p>
                    @else
                        <ul role="list" class="mt-2 divide-y divide-neutral-950/5">
                            @foreach ($trains as $train)
                                <li class="flex items-center gap-4 py-2 text-base/6">
                                    <span @class(['min-w-14 text-lg/6 font-semibold tabular-nums', 'line-through' => $train->cancelled])>{{ $clock($train->scheduledAt) }}</span>
                                    <span class="min-w-0 flex-1 truncate text-neutral-600">{{ implode(', ', array_filter([$train->platform === null ? null : 'Platform '.$train->platform, $train->arrivesAt === null ? null : 'arrives '.$clock($train->arrivesAt)])) }}</span>
                                    <span @class(['font-medium', 'text-red-700' => $train->status() !== 'On time'])>{{ $train->status() === 'Late' ? 'Expected '.$clock($train->expectedAt) : $train->status() }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($stale)
                            <p class="mt-1 text-base/6 text-amber-800 sm:text-sm/6">Old times, National Rail is not answering.</p>
                        @endif
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    @if (! $stops && ! $journeys)
        <div class="rounded-lg p-6 ring-1 ring-neutral-950/10">
            <h2 class="font-display text-xl/7 font-semibold tracking-tight">Add your first stop</h2>
            <p class="mt-1 text-base/6 text-pretty text-neutral-600">Live buses and trains show here once you have picked where you travel from.</p>
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($new)
                    <x-button :href="route('setup')" variant="primary" size="md">Set up in 3 steps</x-button>
                @endif
                <x-button :href="route('buses')" :variant="$new ? 'secondary' : 'primary'" size="md">Add a bus stop</x-button>
                <x-button :href="route('trains')" size="md">Add a train journey</x-button>
            </div>
        </div>
    @else
        <p class="text-base/6 text-neutral-600 sm:text-sm/6">
            Updated {{ $now->format('H:i') }}.
            @if ($journeys)
                Train times powered by <a href="https://www.nationalrail.co.uk" class="underline underline-offset-2">National Rail Enquiries</a>.
            @endif
        </p>
    @endif
</div>
</div>
