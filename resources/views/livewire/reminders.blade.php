<div class="space-y-12">
    <div>
        <p class="max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Your own reminders, shown on your dashboard with the ones from school emails.
            @if (app(App\Services\Devices::class)->has(App\Enums\Device::Reader))
                The X4 Pro shows a new one the next time it checks, which can take up to an hour. <a href="{{ route('reader.preview') }}" class="font-medium text-neutral-950 underline">See any day on the preview</a>.
            @endif
        </p>

        <form wire:submit="save" class="mt-6 max-w-xl space-y-4">
            <h2 class="text-lg/7 font-semibold sm:text-base/6">{{ $editing ? 'Change a reminder' : 'Add a reminder' }}</h2>
            <x-field label="What to remember" model="title" maxlength="60" autocomplete="off" placeholder="PE kit" />

            <fieldset>
                <legend class="text-base/6 font-medium sm:text-sm/6">When</legend>
                <div class="mt-1 flex gap-6 text-base/6 sm:text-sm/6">
                    <label class="flex items-center gap-2"><input type="radio" name="repeats" value="once" wire:model.live="repeats" class="size-4 accent-neutral-950"> One day</label>
                    <label class="flex items-center gap-2"><input type="radio" name="repeats" value="weekly" wire:model.live="repeats" class="size-4 accent-neutral-950"> Every week</label>
                </div>
            </fieldset>

            <div class="grid items-start gap-4 sm:grid-cols-2">
                @if ($repeats === 'weekly')
                    <div wire:key="weekday">
                        <label for="weekday" class="text-base/6 font-medium sm:text-sm/6">Day</label>
                        <div class="mt-1">
                            <x-select id="weekday" name="weekday" wire:model.live="weekday">
                                @foreach (\App\School\ReminderStore::WEEKDAYS as $day)
                                    <option value="{{ $day }}">{{ ucfirst($day) }}</option>
                                @endforeach
                            </x-select>
                        </div>
                        <x-error for="weekday" />
                    </div>
                @else
                    <x-field wire:key="date" label="Day" model="date" type="date" min="{{ $today }}" />
                @endif
                <x-field label="Time (optional)" model="time" type="time" />
            </div>

            @if ($repeats === 'weekly')
                <x-field class="max-w-xs" label="Last day (optional)" model="lastDay" type="date" min="{{ $today }}" hint="Such as the last day before half term. Leave it empty to keep going." />
            @endif
            @if ($repeats === 'weekly' && ! in_array($weekday, ['saturday', 'sunday'], true))
                <label class="flex items-center gap-2 text-base/6 sm:text-sm/6"><input type="checkbox" name="schoolDays" wire:model="schoolDays" class="size-4 accent-neutral-950"> Only on school days</label>
            @endif

            <div class="flex gap-2">
                <x-button type="submit" variant="primary" size="md" wire:loading.attr="disabled" wire:target="save">{{ $editing ? 'Save' : 'Add reminder' }}</x-button>
                @if ($editing)
                    <x-button variant="ghost" size="md" wire:click="cancel">Cancel</x-button>
                @endif
            </div>
        </form>
        @if ($notice)
            <x-banner class="mt-4 max-w-xl">{{ $notice }}</x-banner>
        @endif
    </div>

    <x-section title="Coming up">
        <ul role="list" class="divide-y divide-neutral-950/5 text-base/6 sm:text-sm/6">
            @forelse ($reminders as $reminder)
                <li class="flex items-center gap-4 py-1.5" wire:key="reminder-{{ $reminder['id'] }}">
                    <div class="min-w-0 flex-1 gap-4 sm:flex sm:items-center">
                        <p class="w-32 shrink-0 font-medium tabular-nums">{{ $reminder['date'] === null ? 'Every '.ucfirst($reminder['weekday']) : \Carbon\CarbonImmutable::parse($reminder['date'])->format('D j M Y') }}</p>
                        <p class="min-w-0 flex-1 wrap-break-word text-neutral-600">
                            {{ $reminder['title'] }} {{ $reminder['time'] }}
                            @if ($reminder['last_day'] ?? null)
                                <span class="block text-neutral-500">Until {{ \Carbon\CarbonImmutable::parse($reminder['last_day'])->format('D j M Y') }}</span>
                            @endif
                            @if ($reminder['school_days'])
                                <span class="block text-neutral-500">School days only</span>
                            @endif
                        </p>
                    </div>
                    <x-button wire:click="edit('{{ $reminder['id'] }}')" aria-label="Change {{ $reminder['title'] }}">Change</x-button>
                    <x-remove label="Remove {{ $reminder['title'] }}" wire:click="remove('{{ $reminder['id'] }}')" wire:confirm="Remove this reminder?" />
                </li>
            @empty
                <li class="py-1.5 text-neutral-600">None yet.</li>
            @endforelse
        </ul>
    </x-section>
</div>
