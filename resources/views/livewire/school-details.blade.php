@php
    $span = fn ($start, $end) => $start->format('D j M').' to '.$end->format('D j M');
    $count = fn (int $days, string $noun) => $days.' '.Str::plural($noun, $days);
    $length = fn (int $days) => implode(', ', array_filter([$days >= 5 ? $count(intdiv($days, 5), 'week') : '', $days % 5 ? $count($days % 5, 'day') : '']));
    $months = $schoolYear->months();
    $firstDay = collect($months)->pluck('days')->flatten(1)->first(fn (array $day) => in_array($day['kind'], ['term', 'off', 'bank'], true))['date'] ?? null;
@endphp
<form wire:submit="save" class="space-y-12">
    <x-section title="School" class="border-t-0! pt-0!">
        <div class="grid max-w-xl items-start gap-6 sm:grid-cols-2">
            <x-field label="Class" model="form.class" hint="Shown above the week on the X4 Pro." />
            <x-field label="Normal finish time" model="form.normal_finish" type="time" />
        </div>
    </x-section>

    <x-section title="Term dates" hint="Out of term the X4 Pro only says when school is back. Leave past terms in, so School weeks knows which days had school.">
        <livewire:term-lookup key="term-lookup" />

        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <div class="flex flex-wrap items-baseline gap-x-3">
                <h3 class="text-lg/7 font-semibold">{{ $schoolYear->name() }}</h3>
                @if ($terms)
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">{{ $count($schoolYear->schoolDays(), 'school day') }}</p>
                @endif
            </div>
            @if (count($years) > 1)
                <div role="group" aria-label="School year" class="flex gap-1">
                    @foreach ($years as $option)
                        <button type="button" wire:key="year-{{ $option }}" wire:click="$set('year', {{ $option }})" aria-pressed="{{ $option === $schoolYear->year ? 'true' : 'false' }}"
                            class="cursor-pointer rounded-md px-2.5 py-1 text-base/6 font-medium text-neutral-600 hover:bg-neutral-950/5 focus-visible:outline-2 focus-visible:outline-blue-600 aria-pressed:bg-neutral-950/5 aria-pressed:text-neutral-950 sm:text-sm/5">{{ $option }}/{{ substr($option + 1, 2) }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        <ul role="list" class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-base/6 text-neutral-600 sm:text-sm/6">
            @foreach (['term' => 'School day', 'holiday' => 'Holiday', 'off' => 'Day off', 'bank' => 'Bank holiday'] as $kind => $label)
                <li class="flex items-center gap-2"><span class="school-day size-4!" data-kind="{{ $kind }}" aria-hidden="true"></span>{{ $label }}</li>
            @endforeach
            <li class="flex items-center gap-2"><span class="school-day size-4!" aria-current="date" aria-hidden="true"></span>Today</li>
        </ul>

        <div x-data="schoolYear" x-on:click="press" x-on:keydown="move" role="group" aria-label="Calendar for {{ $schoolYear->name() }}" class="mt-5 grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 sm:gap-x-8 xl:grid-cols-4">
            @foreach ($months as $month)
                <div wire:key="month-{{ $month['name'] }}" role="group" aria-label="{{ $month['name'] }}" class="min-w-0">
                    <p class="text-base/6 font-medium sm:text-sm/6">{{ $month['name'] }}</p>
                    <div class="mt-1 grid grid-cols-7 gap-px">
                        @foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $letter)
                            <span class="pb-1 text-center text-xs text-neutral-500" aria-hidden="true">{{ $letter }}</span>
                        @endforeach
                        @for ($blank = 0; $blank < $month['blanks']; $blank++)
                            <span></span>
                        @endfor
                        @foreach ($month['days'] as $day)
                            @if (in_array($day['kind'], ['term', 'off', 'bank'], true))
                                <button type="button" class="school-day" data-date="{{ $day['date'] }}" data-kind="{{ $day['kind'] }}" title="{{ $day['label'] }}" aria-label="{{ $day['label'] }}" aria-pressed="{{ $day['kind'] === 'term' ? 'false' : 'true' }}" tabindex="{{ $day['date'] === $firstDay ? 0 : -1 }}" @if ($day['date'] === $today) aria-current="date" @endif>{{ $day['number'] }}</button>
                            @else
                                <span class="school-day" @if ($day['kind']) data-kind="{{ $day['kind'] }}" title="{{ $day['label'] }}" @endif @if ($day['date'] === $today) aria-current="date" @endif>{{ $day['number'] }}</span>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        @if ($terms)
            <p class="mt-4 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Press a school day to make it a day off, and again to undo it. With a keyboard, the arrow keys move between days.</p>
        @endif

        <div class="mt-8 flex flex-wrap items-center justify-between gap-4">
            <h3 class="text-base/6 font-medium sm:text-sm/6">Terms and holidays</h3>
            <x-button icon="plus" wire:click="addTerm">Add term</x-button>
        </div>
        <ul role="list" class="mt-3 border-y border-neutral-950/10 text-base/6 sm:text-sm/6">
            @foreach ($terms as $term)
                @php($warning = $warnings[$term['start']->format('Y-m-d').' '.$term['end']->format('Y-m-d')] ?? null)
                <li wire:key="term-{{ $term['index'] }}" class="border-b border-neutral-950/5 last:border-b-0">
                    <div class="flex items-start gap-3 py-2.5">
                        <span class="school-day mt-1 h-4! w-4! shrink-0" data-kind="term" aria-hidden="true"></span>
                        <div class="min-w-0 flex-1 gap-x-4 sm:grid sm:grid-cols-[--spacing(36)_1fr_auto]">
                            <p class="font-medium">{{ $term['name'] }}</p>
                            <p class="tabular-nums">{{ $span($term['start'], $term['end']) }}
                                @if (! in_array($form['terms'][$term['index']], $savedTerms))
                                    <span class="ml-1 rounded-sm bg-neutral-950/5 px-1.5 py-0.5 text-xs font-medium text-neutral-700">Not saved</span>
                                @endif
                            </p>
                            <p class="text-neutral-600">{{ $count($term['days'], 'school day') }}</p>
                            @if ($warning)
                                <p class="text-amber-800 sm:col-span-3">{{ $warning }}</p>
                            @endif
                            @if ($term['off'])
                                <ul role="list" aria-label="Days off" class="mt-1.5 flex flex-wrap gap-1.5 sm:col-span-3">
                                    @foreach ($term['off'] as $off)
                                        <li wire:key="off-{{ $off['date'] }}" class="flex items-center rounded-md bg-violet-100 pl-2 text-violet-950">
                                            {{ $off['label'] }}
                                            <button type="button" wire:click="removeDayOff('{{ $off['date'] }}')" aria-label="Remove day off {{ $off['label'] }}" class="cursor-pointer rounded-md p-1.5 hover:bg-violet-200 focus-visible:outline-2 focus-visible:outline-blue-600"><x-icon name="x-mark" /></button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                        <x-button variant="ghost" class="-my-0.5" wire:click="edit({{ $term['index'] }})" aria-expanded="{{ $editing === $term['index'] ? 'true' : 'false' }}" aria-label="{{ $editing === $term['index'] ? 'Close' : 'Edit' }} {{ $term['name'] }}">{{ $editing === $term['index'] ? 'Close' : 'Edit' }}</x-button>
                    </div>
                    @if ($editing === $term['index'])
                        @include('livewire.partials.term-dates', ['index' => $term['index']])
                    @endif
                    @if ($term['holiday'])
                        <div class="flex items-start gap-3 border-t border-neutral-950/5 py-2.5 text-neutral-600">
                            <span class="school-day mt-1 h-4! w-4! shrink-0" data-kind="holiday" aria-hidden="true"></span>
                            <div class="min-w-0 flex-1 gap-x-4 sm:grid sm:grid-cols-[--spacing(36)_1fr_auto]">
                                <p>{{ $term['holiday']['name'] }}</p>
                                <p class="tabular-nums">{{ $span($term['holiday']['start'], $term['holiday']['end']) }}</p>
                                <p>{{ $length($term['holiday']['days']) }}</p>
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach
            @foreach ($unplaced as $index => $term)
                <li wire:key="term-{{ $index }}" class="border-b border-neutral-950/5 py-2.5 last:border-b-0">
                    <p class="font-medium">Term without both dates yet</p>
                    @include('livewire.partials.term-dates', ['index' => $index])
                </li>
            @endforeach
            @if (! $terms && ! $unplaced)
                <li class="py-2.5 text-neutral-600">No terms in this school year yet. {{ $form['terms'] ? '' : 'The X4 Pro stays blank until you add one.' }}</li>
            @endif
        </ul>

        @if ($form['terms'])
            <div class="mt-6 max-w-xs">
                <label for="day-off" class="text-base/6 font-medium sm:text-sm/6">Add a day off by date</label>
                <div class="mt-1 flex items-center gap-2">
                    <input id="day-off" type="date" name="day-off" wire:model="dayOff" wire:keydown.enter.prevent="addDayOff" @error('dayOff') aria-invalid="true" aria-describedby="dayOff-error" @enderror class="control">
                    <x-button wire:click="addDayOff">Add</x-button>
                </div>
                <x-error for="dayOff" />
            </div>
        @endif

        @if ($strays)
            <div class="mt-6 text-base/6 sm:text-sm/6">
                <p class="font-medium">Days off outside every term</p>
                <p class="text-neutral-600">These change nothing, so you can remove them.</p>
                <ul role="list" class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($strays as $index => $stray)
                        <li wire:key="stray-{{ $index }}">
                            <span class="flex items-center rounded-md bg-neutral-950/5 pl-2">
                                {{ App\School\SchoolYear::date($stray['date'])?->format('D j M Y') ?? $stray['date'] }}
                                <button type="button" wire:click="removeDayOff({{ Js::from($stray['date']) }})" aria-label="Remove day off {{ $stray['date'] }}" class="cursor-pointer rounded-md p-1.5 hover:bg-neutral-950/5 focus-visible:outline-2 focus-visible:outline-blue-600"><x-icon name="x-mark" /></button>
                            </span>
                            <x-error for="form.closed.{{ $index }}.date" />
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </x-section>

    <x-save-bar :notice="$notice" :unsaved="$unsaved">
        @if ($unsaved)
            <x-button variant="ghost" class="ml-auto" wire:click="revert" wire:confirm="Go back to what was last saved?">Undo all changes</x-button>
        @endif
    </x-save-bar>
</form>
