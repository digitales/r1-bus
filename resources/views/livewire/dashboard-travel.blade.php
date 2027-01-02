@use(App\Enums\DashboardTheme)
@php($picture = $theme === DashboardTheme::Picture)
@php($clock = fn (?int $time) => $time === null ? '' : \Carbon\CarbonImmutable::createFromTimestamp($time, config('bus.timezone'))->format('H:i'))
@php($details = fn (App\Trains\Train $train) => implode(', ', array_filter([$train->platform === null ? null : 'Platform '.$train->platform, $train->arrivesAt === null ? null : 'arrives '.$clock($train->arrivesAt)])))
@php($status = fn (App\Trains\Train $train) => $train->status() === 'Late' ? 'Expected '.$clock($train->expectedAt) : $train->status())
<div>
{{-- Old times are worse than none, so they fade when the page has not heard back for a while.
     This is inside the root because that element is there before the times load, too early for its attributes to count. --}}
<div class="flex flex-col gap-10 theme-cards:gap-4" wire:poll.30s x-data="freshness" data-at="{{ $now->getTimestamp() }}">
    <p x-cloak x-show="old" role="status" class="rounded-lg bg-amber-50 px-3 py-2.5 text-base/6 text-amber-950 sm:text-sm/6">These times are old. Trying again.</p>

    @if ($stops)
        <section aria-labelledby="buses" class="dash-places" :class="old && 'opacity-40'">
            <h2 id="buses" class="sr-only">Buses</h2>
            @foreach ($stops as $key => ['stop' => $place, 'buses' => $buses, 'warnings' => $warnings, 'stale' => $stale])
                <div wire:key="stop-{{ $key }}" class="dash-card">
                    <h3 class="dash-heading">{{ $place['heading'] }}</h3>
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
                    @elseif ($picture)
                        <ul role="list" class="mt-3 space-y-4">
                            @foreach ($buses as $bus)
                                <li>
                                    <x-way-here :minutes="$bus['minutes']" :longest="20" :number="$bus['route']" />
                                    <p class="mt-1.5 flex items-baseline gap-4 text-base/6">
                                        <span class="min-w-0 flex-1 truncate"><span class="font-semibold">{{ $bus['route'] }}</span> to {{ $bus['destination'] }}</span>
                                        <span class="dash-minutes">{{ $bus['minutes'] < 1 ? 'due' : $bus['minutes'].' min' }}</span>
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <ul role="list" class="mt-2 divide-y divide-neutral-950/5 theme-board:divide-neutral-950/20">
                            @foreach ($buses as $bus)
                                <li class="flex items-center gap-4 py-2">
                                    <span class="dash-route">{{ $bus['route'] }}</span>
                                    <span class="min-w-0 flex-1 truncate text-base/6 theme-large:text-lg/7 theme-large:whitespace-normal theme-board:text-xl/7 theme-board:whitespace-normal">{{ $bus['destination'] }}</span>
                                    <span class="dash-minutes">{{ $bus['minutes'] < 1 ? 'due' : $bus['minutes'].' min' }}</span>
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
        <section aria-labelledby="trains" @class(['dash-places', 'order-first' => $trainsFirst]) :class="old && 'opacity-40'">
            <h2 id="trains" class="sr-only">Trains</h2>
            @foreach ($journeys as $id => ['journey' => $trip, 'trains' => $trains, 'problem' => $problem, 'stale' => $stale])
                <div wire:key="journey-{{ $id }}" class="dash-card" data-trains>
                    <h3 class="dash-heading">{{ $trip->heading() }}</h3>
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">Trains from {{ $trip->from->name }}</p>
                    @if ($problem)
                        <p class="mt-2 text-base/6 text-neutral-600">{{ $problem }}</p>
                    @elseif ($trains === [])
                        <p class="mt-2 text-base/6 text-neutral-600">No direct trains in the next {{ config('trains.look_ahead_minutes') / 60 }} hours.</p>
                    @elseif ($picture)
                        <ul role="list" class="mt-3 space-y-4">
                            @foreach ($trains as $train)
                                <li>
                                    <x-way-here train :minutes="max(0, intdiv(($train->expectedAt ?? $train->scheduledAt) - $now->getTimestamp(), 60))" :longest="60" :stopped="$train->cancelled" />
                                    <p class="mt-1.5 flex flex-wrap items-baseline gap-x-4 text-base/6">
                                        <span @class(['dash-minutes', 'line-through' => $train->cancelled])>{{ $clock($train->scheduledAt) }}</span>
                                        <span class="min-w-0 flex-1 text-neutral-600 max-sm:order-last max-sm:basis-full">{{ $details($train) }}</span>
                                        <span @class(['ml-auto font-medium theme-board:text-lg/7', 'text-red-700' => $train->status() !== 'On time'])>{{ $status($train) }}</span>
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <ul role="list" class="mt-2 divide-y divide-neutral-950/5 theme-board:divide-neutral-950/20">
                            @foreach ($trains as $train)
                                <li class="flex items-center gap-x-4 py-2 text-base/6 theme-large:flex-wrap">
                                    <span @class(['dash-minutes min-w-14', 'line-through' => $train->cancelled])>{{ $clock($train->scheduledAt) }}</span>
                                    <span class="min-w-0 flex-1 truncate text-neutral-600 theme-large:max-sm:order-last theme-large:max-sm:basis-full theme-board:text-lg/7 theme-board:whitespace-normal">{{ $details($train) }}</span>
                                    <span @class(['ml-auto font-medium theme-board:text-lg/7', 'text-red-700' => $train->status() !== 'On time'])>{{ $status($train) }}</span>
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
            <h2 class="dash-heading">Add your first stop</h2>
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
