<div class="space-y-12" @if ($live) wire:poll.60s.visible @endif>
    @if ($todo)
        <ul role="list" class="divide-y divide-amber-900/10 rounded-lg bg-amber-50 px-4 text-base/6 text-amber-950 sm:text-sm/6">
            @foreach ($todo as $item)
                <li class="flex items-center justify-between gap-4 py-3">
                    <span class="min-w-0 text-pretty">{{ $item['text'] }}.</span>
                    <x-button :href="route($item['route'])">{{ $item['action'] }}</x-button>
                </li>
            @endforeach
        </ul>
    @else
        <x-banner>All set. Nothing needs you.</x-banner>
    @endif

    @if ($hasReader || $hasR1)
    <x-section :title="$live ? 'On your devices now' : 'On your devices, '.$at->format('l j F Y, H:i')" :hint="'Pick a date and time to see what would show then.'.($hasR1 ? ' You can tap the R1 to use it.' : '')">
        <x-moment-picker :at="$at" :live="$live" />
        <div class="mt-8 grid items-start gap-x-12 gap-y-10 sm:grid-cols-2" wire:loading.class="opacity-60" wire:target="show,step,now">
            @php($moment = $live ? null : $at->format('Y-m-d H:i'))
            @if ($hasReader)
            <div>
                <h3 class="mb-4 flex items-center justify-between gap-4 text-base/6 font-medium sm:text-sm/6">Xteink X4 Pro <x-button :href="route('reader.preview', $live ? [] : ['date' => $date, 'time' => $time])">Open preview</x-button></h3>
                <div class="max-w-64"><livewire:reader-preview :$moment :key="'reader-'.($moment ?? 'now')" /></div>
            </div>
            @endif
            @if ($hasR1)
            <div>
                <h3 class="mb-4 flex items-center justify-between gap-4 text-base/6 font-medium sm:text-sm/6">Rabbit R1 <x-button :href="route('r1.preview', $live ? [] : ['date' => $date, 'time' => $time])">Open preview</x-button></h3>
                <x-r1-moment :at="$at" :live="$live" />
            </div>
            @endif
        </div>
    </x-section>
    @endif

    <x-section :title="$schoolDay === null ? 'Next school day' : ($schoolDay->isSameDay($today) ? 'Today, ' : 'Next school day, ').$schoolDay->format('l j F')">
        <x-slot:actions><x-button :href="route('day')">Change times</x-button></x-slot:actions>
        <dl class="divide-y divide-neutral-950/5 text-base/6 sm:text-sm/6">
            @forelse ($periods as $period)
                <div class="grid grid-cols-[--spacing(32)_1fr] gap-4 py-2.5 first:pt-0">
                    <dt class="font-medium tabular-nums">{{ $period['start']->format('H:i') }} to {{ $period['end']->format('H:i') }}</dt>
                    <dd class="text-neutral-600">{{ $period['stop'] === null ? $period['view']->label() : $schoolStops[$period['stop']]['heading'].', from '.$schoolStops[$period['stop']]['name'] }}</dd>
                </div>
            @empty
                <div class="text-neutral-600">{{ $schoolDay === null ? 'None in the term dates you have added.' : 'Nothing set for the day.' }}</div>
            @endforelse
        </dl>
    </x-section>

    @if (auth()->user()?->owner)
    <x-section title="Connections">
        <dl class="divide-y divide-neutral-950/5 text-base/6 sm:text-sm/6">
            @foreach ($services as [$name, $ready, $on, $off])
                <div class="grid gap-x-4 py-2.5 first:pt-0 sm:grid-cols-[--spacing(48)_1fr]">
                    <dt class="font-medium">{{ $name }}</dt>
                    <dd class="flex min-w-0 gap-2 text-neutral-600">
                        <x-icon :name="$ready ? 'check' : 'exclamation-triangle'" @class(['h-lh', 'text-green-700' => $ready, 'text-amber-700' => ! $ready]) />
                        <span class="min-w-0 wrap-break-word">{{ $ready ? $on : $off }}</span>
                    </dd>
                </div>
            @endforeach
        </dl>
    </x-section>
    @endif
</div>
