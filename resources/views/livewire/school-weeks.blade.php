<div class="space-y-12">
    <div>
        <p class="max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">What you approved for each day, the emails it came from, and your own reminders.</p>

        <div class="mt-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
            <h2 class="text-lg/7 font-semibold">Week of {{ $monday->format('j F Y') }}</h2>
            <div class="flex flex-wrap items-center gap-2">
                <x-button wire:click="show('{{ $monday->subWeek()->format('Y-m-d') }}')">Week before</x-button>
                <x-button wire:click="show('')">This week</x-button>
                <x-button wire:click="show('{{ $monday->addWeek()->format('Y-m-d') }}')">Week after</x-button>
                <input type="date" name="date" wire:model.live.debounce.500ms="date" aria-label="Go to a day" class="control w-auto!">
            </div>
        </div>

        <dl class="mt-5 divide-y divide-neutral-950/5 border-y border-neutral-950/10 text-base/6 sm:text-sm/6">
            @foreach ($week['days'] as $day)
                <div wire:key="day-{{ $day['date']->format('Y-m-d') }}" @if ($day['date']->isSameDay($chosen)) aria-current="date" @endif class="flex gap-4 px-3 py-3 aria-[current=date]:bg-neutral-950/5">
                    <dt class="w-28 shrink-0 font-medium tabular-nums">
                        {{ $day['date']->format('D j M') }}
                        @if ($day['date']->isSameDay($today))
                            <span class="block font-normal text-neutral-600">Today</span>
                        @endif
                    </dt>
                    <dd class="min-w-0 flex-1 space-y-2">
                        @foreach ($day['items'] as $item)
                            <div>
                                <p class="wrap-break-word">
                                    <span @class(['font-medium', 'text-red-700' => in_array($item['kind'], ['early_finish', 'closed'], true)])>{{ $item['title'] }} {{ $item['time'] }}</span>
                                    @if ($item['kind'] === 'weekly')
                                        <span class="text-neutral-600">every week</span>
                                    @elseif ($item['kind'] === 'own')
                                        <span class="text-neutral-600">your reminder</span>
                                    @endif
                                </p>
                                @if ($item['detail'])
                                    <p class="wrap-break-word text-neutral-600">{{ $item['detail'] }}</p>
                                @endif
                            </div>
                        @endforeach
                        @if (! $day['school'])
                            <p class="text-neutral-600">No school</p>
                        @elseif ($day['items'] === [])
                            <p class="text-neutral-600">Nothing extra</p>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </div>

    <x-section title="All week">
        @if ($week['topics'])
            <dl class="grid gap-6 text-base/6 sm:grid-cols-3 sm:text-sm/6">
                @foreach ($week['topics'] as $topic)
                    <div class="min-w-0">
                        <dt class="text-neutral-600">{{ $topic['label'] }}</dt>
                        <dd class="font-medium wrap-break-word">{{ $topic['text'] }}</dd>
                        @if ($topic['detail'])
                            <dd class="wrap-break-word text-neutral-600">{{ $topic['detail'] }}</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        @else
            <p class="text-base/6 text-neutral-600 sm:text-sm/6">No focus book, phonics or maths approved for this week.</p>
        @endif
    </x-section>

    <x-section title="Emails about this week" hint="The text of an email is deleted after {{ config('school.keep_emails_days') }} days. What you approved from it stays.">
        <div class="divide-y divide-neutral-950/5 text-base/6 sm:text-sm/6">
            @forelse ($week['emails'] as $email)
                <div class="py-3 first:pt-0">
                    <p class="font-medium wrap-break-word">{{ $email['subject'] ?: 'No subject' }}</p>
                    <p class="text-neutral-600">Sent {{ $email['sent']->format('D j M Y') }}{{ $email['text'] === null ? '. Text deleted.' : '' }}</p>
                    @if ($email['text'] !== null)
                        <details class="mt-1">
                            <summary class="cursor-pointer font-medium">Read it</summary>
                            <p class="mt-2 max-w-[75ch] wrap-break-word whitespace-pre-wrap text-neutral-700">{{ $email['text'] }}</p>
                        </details>
                    @endif
                </div>
            @empty
                <p class="text-neutral-600">None approved.</p>
            @endforelse
        </div>
    </x-section>

    @if ($weeks)
        <x-section title="Every week">
            <ul role="list" class="divide-y divide-neutral-950/5 overflow-hidden rounded-lg text-base/6 ring-1 ring-neutral-950/10 sm:text-sm/6">
                @foreach ($weeks as $item)
                    <li wire:key="week-{{ $item['monday']->format('Y-m-d') }}">
                        <button type="button" wire:click="show('{{ $item['monday']->format('Y-m-d') }}')" @if ($item['monday']->isSameDay($monday)) aria-current="true" @endif
                            class="flex w-full cursor-pointer flex-wrap gap-x-4 px-4 py-2.5 text-left hover:bg-neutral-950/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 aria-[current=true]:bg-neutral-950/5">
                            <span class="w-36 shrink-0 font-medium tabular-nums">{{ $item['monday']->format('j M Y') }}</span>
                            <span class="min-w-0 flex-1 wrap-break-word text-neutral-600 max-sm:order-last max-sm:basis-full">{{ implode(', ', $item['topics']) ?: 'Dates only' }}</span>
                            <span class="text-neutral-600 tabular-nums max-sm:ml-auto">{{ $item['dates'] }} {{ Str::plural('date', $item['dates']) }}, {{ $item['emails'] }} {{ Str::plural('email', $item['emails']) }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </x-section>
    @endif
</div>
