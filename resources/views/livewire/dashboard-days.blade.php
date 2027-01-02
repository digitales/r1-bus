@use(App\Enums\DashboardTheme)
@use(App\Support\Pictogram)
@php($picture = $theme === DashboardTheme::Picture)
<section aria-label="Coming up" class="dash-days" wire:poll.300s>
    @foreach ($days as $day)
        <div wire:key="day-{{ $day['date']->format('Y-m-d') }}" class="dash-card" @if ($day['name'] === 'Today') data-today @endif>
            <h2 class="dash-heading">{{ $day['name'] }}</h2>
            <p class="text-base/6 text-neutral-600 sm:text-sm/6">{{ $day['date']->format(in_array($day['name'], ['Today', 'Tomorrow'], true) ? 'l j F' : 'j F') }}{{ $day['starts'] ? '. '.$day['starts'] : '' }}{{ $day['school'] ? '' : '. No school' }}</p>

            @if ($day['weather'])
                <p @class(['mt-2 text-base/6', 'flex items-center gap-3' => $picture])>@if ($picture)<x-pictogram :name="$day['weather']['label']" class="size-12" />@endif<span class="min-w-0"><span class="font-medium">{{ $day['weather']['label'] }}:</span> {{ $day['weather']['text'] }}{{ $day['weather']['detail'] ? ', '.$day['weather']['detail'] : '' }}</span></p>
            @endif

            @if ($day['rows'])
                <ul role="list" class="mt-3 space-y-2">
                    @foreach ($day['rows'] as $row)
                        <li @class([
                            'text-base/6 wrap-break-word',
                            'flex items-center gap-3' => $picture,
                            'border-l-2 border-neutral-950/15 pl-3' => $row['style'] !== 'alert' && ! $picture,
                            'rounded-lg bg-amber-50 px-3 py-2 text-amber-950' => $row['style'] === 'alert',
                        ])>
                            @if ($picture)
                                <x-pictogram :name="$row['style'] === 'alert' ? 'alert' : Pictogram::for($row['text'])" class="size-12" />
                            @endif
                            <div class="min-w-0">
                            <span class="font-medium">{{ $row['text'] }}</span>
                            @if ($row['detail'])
                                <span @class(['block sm:text-sm/6', 'text-neutral-600' => $row['style'] !== 'alert'])>{{ $row['detail'] }}</span>
                            @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @elseif ($day['school'])
                <p class="mt-2 text-base/6 text-neutral-600">Nothing extra to bring or remember.</p>
            @endif

            @if ($day['topics'])
                <dl class="mt-4 grid gap-3 rounded-lg bg-neutral-950/[0.03] p-4">
                    @foreach ($day['topics'] as $topic)
                        <div>
                            <dt class="text-base/6 text-neutral-600 sm:text-sm/6">{{ $topic['label'] }} this week</dt>
                            <dd class="text-base/6 font-medium">{{ $topic['text'] }}
                                @if ($topic['detail'])
                                    <span class="block font-normal text-neutral-600 sm:text-sm/6">{{ $topic['detail'] }}</span>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </div>
    @endforeach

    @if (collect($days)->contains(fn (array $day) => $day['weather'] !== null))
        <p class="text-base/6 text-neutral-600 sm:text-sm/6">{{ App\Weather\MorningWeather::CREDIT }}.</p>
    @endif
</section>
