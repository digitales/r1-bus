<section aria-label="Coming up" class="space-y-8" wire:poll.300s>
    @foreach ($days as $day)
        <div wire:key="day-{{ $day['date']->format('Y-m-d') }}">
            <h2 class="font-display text-xl/7 font-semibold tracking-tight">{{ $day['name'] }}</h2>
            <p class="text-base/6 text-neutral-600 sm:text-sm/6">{{ $day['date']->format(in_array($day['name'], ['Today', 'Tomorrow'], true) ? 'l j F' : 'j F') }}{{ $day['starts'] ? '. '.$day['starts'] : '' }}{{ $day['school'] ? '' : '. No school' }}</p>

            @if ($day['weather'])
                <p class="mt-2 text-base/6"><span class="font-medium">{{ $day['weather']['label'] }}:</span> {{ $day['weather']['text'] }}{{ $day['weather']['detail'] ? ', '.$day['weather']['detail'] : '' }}</p>
            @endif

            @if ($day['rows'])
                <ul role="list" class="mt-3 space-y-2">
                    @foreach ($day['rows'] as $row)
                        <li @class(['text-base/6 wrap-break-word', 'border-l-2 border-neutral-950/15 pl-3' => $row['style'] !== 'alert', 'rounded-lg bg-amber-50 px-3 py-2 text-amber-950' => $row['style'] === 'alert'])>
                            <span class="font-medium">{{ $row['text'] }}</span>
                            @if ($row['detail'])
                                <span class="block text-neutral-600 sm:text-sm/6">{{ $row['detail'] }}</span>
                            @endif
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
