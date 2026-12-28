@php
    use App\Enums\ReaderView;
    use App\School\SchoolSettings;

    $clock = fn (int $minutes) => sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    $place = fn (int $start, int $end) => sprintf('top: calc(%d * var(--minute)); height: calc(%d * var(--minute))', $start - $timeline['from'], $end - $start);
    $open = $form['periods'][$selected] ?? null;
@endphp
<form wire:submit="save" class="space-y-8">
    <x-section title="A school day" class="border-t-0! pt-0!" :hint="($hasReader ? 'What comes first on your dashboard, and what the X4 Pro shows.' : 'What comes first on your dashboard, by the time of day.').' Drag a block to move it, or its edges to make it longer. Press a gap to add a block there.'.($hasReader ? ' Gaps fill themselves.' : '')">
        <div class="grid items-start gap-x-10 gap-y-6 md:grid-cols-[1fr_--spacing(72)]">
            <div x-data="dayTimeline" x-on:pointerdown="grab" x-on:keydown="nudge" data-from="{{ $timeline['from'] }}" data-to="{{ $timeline['to'] }}"
                class="timeline relative ml-12" style="height: calc({{ $timeline['to'] - $timeline['from'] }} * var(--minute))">
                @for ($hour = $timeline['from']; $hour <= $timeline['to']; $hour += 60)
                    <div wire:key="hour-{{ $hour }}" class="pointer-events-none absolute inset-x-0 border-t border-neutral-950/5" style="top: calc({{ $hour - $timeline['from'] }} * var(--minute))" aria-hidden="true">
                        <span class="absolute right-full -translate-y-1/2 pr-3 text-xs/4 text-neutral-600 tabular-nums">{{ $clock($hour) }}</span>
                    </div>
                @endfor

                @foreach ($timeline['gaps'] as $gap)
                    <button type="button" wire:key="gap-{{ $gap['start'] }}" x-on:click="add($event, {{ $gap['start'] }}, {{ $gap['end'] }})" style="{{ $place($gap['start'], $gap['end']) }}"
                        aria-label="Add a block between {{ $clock($gap['start']) }} and {{ $clock($gap['end']) }}{{ $hasReader ? ', now '.$gap['label'] : '' }}"
                        class="timeline-gap group">
                        <span class="truncate">{{ $hasReader ? $gap['label'] : '' }}</span>
                        <x-icon name="plus" class="opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100" />
                    </button>
                @endforeach

                @foreach ($timeline['blocks'] as $block)
                    <button type="button" wire:key="block-{{ $block['index'] }}" wire:click="$set('selected', {{ $block['index'] }})" style="{{ $place($block['start'], $block['end']) }}"
                        data-block="{{ $block['index'] }}" data-start="{{ $block['start'] }}" data-end="{{ $block['end'] }}" data-view="{{ $block['view']->value }}" @if ($block['problem']) data-problem @endif
                        aria-pressed="{{ $selected === $block['index'] ? 'true' : 'false' }}" aria-describedby="timeline-keys" class="timeline-block">
                        <span data-edge="start"></span>
                        <span class="shrink-0 font-medium tabular-nums" data-time>{{ $block['time'] }}</span>
                        <span class="min-w-0 truncate">{{ $block['label'] }}{{ $block['every_day'] ? ', every day' : '' }}</span>
                        @if ($hasReader && $block['check'] !== '')
                            <span class="ml-auto shrink-0 max-sm:sr-only">every {{ $block['check'] }} min</span>
                        @endif
                        <span data-edge="end"></span>
                    </button>
                @endforeach
                <p id="timeline-keys" class="sr-only">Up and down arrows move the block by 5 minutes. With Shift they move its end.</p>
            </div>

            <div class="md:sticky md:top-6">
                @if ($open === null)
                    <p class="text-base/6 text-pretty text-neutral-600 sm:text-sm/6">{{ $form['periods'] ? 'Pick a block to change what it shows'.($hasReader ? ', its exact times and how often the X4 Pro checks.' : ' and its exact times.') : 'No blocks yet. Press the timeline to add one.' }}</p>
                @else
                    <div wire:key="editor-{{ $selected }}" class="space-y-4 rounded-lg p-4 ring-1 ring-neutral-950/10">
                        <div>
                            <label for="block-view" class="text-base/6 font-medium sm:text-sm/6">Show</label>
                            <div class="mt-1">
                                <x-select id="block-view" name="block-view" wire:model.live="form.periods.{{ $selected }}.view">
                                    @foreach (ReaderView::cases() as $view)
                                        {{-- The dashboard has the school views all day. --}}
                                        @continue(! $hasReader && ! $view->isTravel() && $open['view'] !== $view->value)
                                        <option value="{{ $view->value }}">{{ $view->label() }}</option>
                                    @endforeach
                                </x-select>
                            </div>
                            <x-error for="form.periods.{{ $selected }}.view" />
                        </div>
                        @if ($open['view'] === ReaderView::Buses->value)
                            <div>
                                <label for="block-stop" class="text-base/6 font-medium sm:text-sm/6">Stop</label>
                                <div class="mt-1">
                                    <x-select id="block-stop" name="block-stop" wire:model.live="form.periods.{{ $selected }}.stop">
                                        <option value="">{{ $stops ? 'Pick a stop' : 'Add a stop in Bus times first' }}</option>
                                        @foreach ($stops as $key => $stop)
                                            <option value="{{ $key }}">{{ $stop['heading'] }}, from {{ $stop['name'] }}</option>
                                        @endforeach
                                    </x-select>
                                </div>
                                <x-error for="form.periods.{{ $selected }}.stop" />
                            </div>
                        @elseif ($open['view'] === ReaderView::Trains->value)
                            <div>
                                <label for="block-journey" class="text-base/6 font-medium sm:text-sm/6">Journey</label>
                                <div class="mt-1">
                                    <x-select id="block-journey" name="block-journey" wire:model.live="form.periods.{{ $selected }}.journey">
                                        <option value="">{{ $journeys ? 'Pick a journey' : 'Add one under Train times first' }}</option>
                                        @foreach ($journeys as $id => $journey)
                                            <option value="{{ $id }}">{{ $journey->from->name }} to {{ $journey->to->name }}</option>
                                        @endforeach
                                    </x-select>
                                </div>
                                <x-error for="form.periods.{{ $selected }}.journey" />
                            </div>
                        @endif
                        <div class="grid grid-cols-2 items-start gap-4">
                            <x-field label="From" model="form.periods.{{ $selected }}.start" type="time" wire:change="$refresh" />
                            <x-field label="Until" model="form.periods.{{ $selected }}.end" type="time" wire:change="$refresh" />
                        </div>
                        @if ($hasReader)
                        <div>
                            <label for="block-check" class="text-base/6 font-medium sm:text-sm/6">Check for changes</label>
                            <div class="mt-1">
                                <x-select id="block-check" name="block-check" wire:model.live="form.periods.{{ $selected }}.check_minutes" aria-describedby="block-check-hint">
                                    <option value="">Automatic, {{ match ($open['view']) { 'buses' => 'every minute', 'trains' => 'up to every 5 minutes', 'tomorrow' => 'up to every hour', default => 'up to every 30 minutes' } }}</option>
                                    @foreach (SchoolSettings::CHECK_MINUTES as $minutes)
                                        <option value="{{ $minutes }}">{{ $minutes === 1 ? 'Every minute' : ($minutes === 60 ? 'Every hour' : "Every {$minutes} minutes") }}</option>
                                    @endforeach
                                </x-select>
                            </div>
                            <p id="block-check-hint" class="mt-1 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">
                                {{ $open['view'] === ReaderView::Buses->value ? 'The minutes to each bus only change when the X4 Pro checks.' : 'Fewer checks save battery.' }}
                                It always checks when a block starts or ends.
                            </p>
                            <x-error for="form.periods.{{ $selected }}.check_minutes" />
                        </div>
                        @endif
                        <label class="flex items-center gap-2 text-base/6 sm:text-sm/6">
                            <input type="checkbox" name="block-follows" wire:model.live="form.periods.{{ $selected }}.follows_finish" class="size-5 accent-neutral-950 sm:size-4">
                            Moves with an early finish
                        </label>
                        @if ($open['view'] === ReaderView::Trains->value)
                            <label class="flex items-center gap-2 text-base/6 sm:text-sm/6">
                                <input type="checkbox" name="block-every-day" wire:model.live="form.periods.{{ $selected }}.every_day" class="size-5 accent-neutral-950 sm:size-4">
                                Also on weekends and holidays
                            </label>
                        @endif
                        <div class="flex justify-between gap-2">
                            <x-button wire:click="$set('selected', null)">Done</x-button>
                            <x-button variant="ghost" icon="trash" wire:click="removeBlock({{ $selected }})">Remove block</x-button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </x-section>

    <x-save-bar :notice="$notice" :unsaved="$unsaved" />
</form>
