<div class="space-y-12">
    @if ($problem)
        <x-banner kind="error">{{ $problem }}</x-banner>
    @endif
    @if ($notice)
        <x-banner>{{ $notice }}</x-banner>
    @endif

    @if ($email)
        <div wire:key="review-{{ $email['id'] }}">
            <x-button variant="ghost" icon="arrow-left" wire:click="close" class="-ml-1.5">All emails</x-button>
            <h2 class="mt-4 text-lg/7 font-semibold">Check this email</h2>
            <p class="mt-1 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Under each item are the words it came from. Correct anything that is wrong. Empty items are left out.</p>
            @if ($email['attachments'])
                <x-banner kind="error" class="mt-4">{{ $email['attachments'] }} {{ Str::plural('attachment', $email['attachments']) }} could not be read, so look at the original email too.</x-banner>
            @endif

            <div class="mt-6 grid items-start gap-12 lg:grid-cols-[3fr_2fr]">
                <form wire:submit="approve" class="min-w-0 space-y-8">
                    <x-field class="max-w-xs" label="Week starting" model="form.week_commencing" type="date" hint="The week the email is about, not when it came. Leave it empty if it only gives dates." />

                    @foreach ($topics as $topic)
                        @php($label = $topic === 'book' ? 'Focus book' : ucfirst($topic))
                        <div>
                            <label for="{{ $topic }}" class="text-base/6 font-medium sm:text-sm/6">{{ $label }}</label>
                            <div class="mt-1 grid gap-2 sm:grid-cols-2">
                                <input id="{{ $topic }}" name="{{ $topic }}" type="text" wire:model="form.{{ $topic }}.text" class="control">
                                <input name="{{ $topic }}-detail" type="text" wire:model="form.{{ $topic }}.detail" placeholder="More detail" aria-label="{{ $label }} detail" class="control">
                            </div>
                            @include('livewire.partials.quote', ['quote' => $form[$topic]['quote'], 'text' => $email['text']])
                        </div>
                    @endforeach

                    <div>
                        <div class="flex items-center justify-between gap-4">
                            <h3 class="text-base/6 font-semibold">Dates</h3>
                            <x-button icon="plus" wire:click="addEvent">Add a date</x-button>
                        </div>
                        <div class="mt-3 space-y-4">
                            @foreach ($form['events'] as $index => $event)
                                <div wire:key="event-{{ $index }}" class="rounded-lg p-4 ring-1 ring-neutral-950/10">
                                    <div class="grid grid-cols-2 gap-2">
                                        <input type="text" name="event-title-{{ $index }}" wire:model="form.events.{{ $index }}.title" placeholder="What" aria-label="What" @error("form.events.{$index}.title") aria-invalid="true" @enderror class="control col-span-2">
                                        <input type="date" name="event-date-{{ $index }}" wire:model="form.events.{{ $index }}.date" aria-label="Date" @error("form.events.{$index}.date") aria-invalid="true" @enderror class="control">
                                        <input type="time" name="event-time-{{ $index }}" wire:model="form.events.{{ $index }}.time" aria-label="Time" @error("form.events.{$index}.time") aria-invalid="true" @enderror class="control">
                                        <input type="text" name="event-detail-{{ $index }}" wire:model="form.events.{{ $index }}.detail" placeholder="More detail" aria-label="Detail" class="control col-span-2">
                                    </div>
                                    <div class="mt-2 flex items-center gap-2">
                                        <x-select name="event-kind-{{ $index }}" wire:model="form.events.{{ $index }}.kind" aria-label="Kind">
                                            <option value="event">Event</option>
                                            <option value="early_finish">Early finish, moves the buses</option>
                                            <option value="closed">School closed</option>
                                        </x-select>
                                        <x-button wire:click="makeWeekly({{ $index }})">Every week</x-button>
                                        <x-remove label="Remove this date" wire:click="dropRow('events', {{ $index }})" />
                                    </div>
                                    @include('livewire.partials.quote', ['quote' => $event['quote'], 'text' => $email['text']])
                                </div>
                            @endforeach
                        </div>
                    </div>

                    @if ($form['weekly'])
                        <div>
                            <h3 class="text-base/6 font-semibold">Weekly reminders</h3>
                            <p class="mt-1 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Shown on school days. {{ $email['status'] === 'approved' ? 'Changes start today, and past weeks stay as they were.' : 'They keep going until the last day, or until you remove them.' }}</p>
                            <div class="mt-3 space-y-4">
                                @foreach ($form['weekly'] as $index => $rule)
                                    <div wire:key="weekly-{{ $index }}" class="rounded-lg p-4 ring-1 ring-neutral-950/10">
                                        <div class="grid grid-cols-2 items-end gap-2">
                                            <input type="text" name="weekly-title-{{ $index }}" wire:model="form.weekly.{{ $index }}.title" placeholder="What" aria-label="What" @error("form.weekly.{$index}.title") aria-invalid="true" @enderror class="control col-span-2">
                                            <x-select name="weekly-weekday-{{ $index }}" wire:model="form.weekly.{{ $index }}.weekday" aria-label="Weekday">
                                                @foreach (\App\School\WeekExtraction::WEEKDAYS as $weekday)
                                                    <option value="{{ $weekday }}">{{ ucfirst($weekday) }}</option>
                                                @endforeach
                                            </x-select>
                                            <input type="time" name="weekly-time-{{ $index }}" wire:model="form.weekly.{{ $index }}.time" aria-label="Time" @error("form.weekly.{$index}.time") aria-invalid="true" @enderror class="control">
                                            <input type="text" name="weekly-detail-{{ $index }}" wire:model="form.weekly.{{ $index }}.detail" placeholder="More detail" aria-label="Detail" class="control col-span-2">
                                            <label class="col-span-2 text-base/6 sm:text-sm/6">
                                                Last day (optional)
                                                <input type="date" name="weekly-last-day-{{ $index }}" wire:model="form.weekly.{{ $index }}.last_day" @error("form.weekly.{$index}.last_day") aria-invalid="true" @enderror class="control mt-1">
                                            </label>
                                        </div>
                                        <div class="mt-2 flex items-center justify-between gap-2">
                                            <x-button wire:click="makeOnce({{ $index }})">Just one day</x-button>
                                            <x-remove label="Remove this reminder" wire:click="dropRow('weekly', {{ $index }})" />
                                        </div>
                                        @include('livewire.partials.quote', ['quote' => $rule['quote'], 'text' => $email['text']])
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($errors->any())
                        <x-banner kind="error">
                            @foreach ($errors->all() as $error)
                                <p>{{ $error }}</p>
                            @endforeach
                        </x-banner>
                    @endif

                    <div class="sticky bottom-0 flex flex-wrap items-center gap-2 border-t border-neutral-950/10 bg-white py-3">
                        <x-button type="submit" variant="primary" size="md">Approve</x-button>
                        <x-button variant="ghost" size="md" wire:click="close">Later</x-button>
                        <x-button variant="ghost" size="md" class="ml-auto" wire:click="discard('{{ $email['id'] }}')" wire:confirm="Delete this email?">Delete</x-button>
                    </div>
                </form>

                <div class="min-w-0 rounded-lg bg-neutral-50 p-4 lg:sticky lg:top-6 lg:max-h-[calc(100dvh---spacing(12))] lg:overflow-y-auto">
                    <h3 class="text-base/6 font-semibold wrap-break-word">{{ $email['subject'] ?: 'No subject' }}</h3>
                    @include('livewire.partials.email-sender')
                    <p class="mt-3 text-base/7 wrap-break-word whitespace-pre-wrap text-neutral-700 sm:text-sm/6">{{ $email['text'] }}</p>
                    @if ($email['cut'] ?? false)
                        <p class="mt-3 text-base/6 font-medium sm:text-sm/6">The rest was too long to keep.</p>
                    @endif
                </div>
            </div>
        </div>
    @else
        <div>
            <p class="max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Forwarded emails arrive here. The AI reads each one, you check it, and what you approve goes on {{ $hasReader ? 'your dashboard and the X4 Pro' : 'your dashboard' }}.</p>
            <div class="mt-5 divide-y divide-neutral-950/5 border-y border-neutral-950/10">
                @forelse ($emails as $item)
                    <div wire:key="email-{{ $item['id'] }}" class="py-4">
                        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                            <div class="min-w-0">
                                <p class="text-base/6 font-medium wrap-break-word">{{ $item['subject'] ?: 'No subject' }}</p>
                                <p class="flex flex-wrap items-center gap-x-2 text-base/6 text-neutral-600 sm:text-sm/6">
                                    @php([$status, $colour] = [
                                        'review' => ['Ready to check', 'bg-amber-100 text-amber-900'],
                                        'approved' => ['Approved', 'bg-green-100 text-green-900'],
                                        'failed' => ['Could not be read', 'bg-red-100 text-red-900'],
                                        'ignored' => ['Not read', 'bg-neutral-100 text-neutral-700'],
                                    ][$item['status']])
                                    <span class="rounded-full px-2 {{ $colour }}">{{ $status }}</span>
                                    <span>{{ \Carbon\CarbonImmutable::createFromTimestamp($item['sent_at'], config('bus.timezone'))->format('D j M') }}</span>
                                    @if ($about = $sources[$item['id']]['weeks'] ?? [])
                                        <span>About the week of
                                            @foreach ($about as $monday)
                                                <a href="{{ route('weeks', ['date' => $monday]) }}" class="font-medium text-neutral-950 underline">{{ \Carbon\CarbonImmutable::parse($monday)->format('j M') }}</a>@unless ($loop->last), @endunless
                                            @endforeach
                                        </span>
                                    @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($item['status'] === 'review')
                                    <x-button wire:click="open('{{ $item['id'] }}')">Review</x-button>
                                @elseif ($item['status'] === 'approved')
                                    <x-button wire:click="open('{{ $item['id'] }}')">Open again</x-button>
                                @else
                                    <x-button wire:click="read('{{ $item['id'] }}')" wire:loading.attr="disabled" wire:target="read('{{ $item['id'] }}')">
                                        <span wire:loading.remove wire:target="read('{{ $item['id'] }}')">{{ $item['status'] === 'failed' ? 'Try again' : 'Read it' }}</span>
                                        <span wire:loading wire:target="read('{{ $item['id'] }}')">Reading…</span>
                                    </x-button>
                                @endif
                                <x-remove label="Delete this email" wire:click="discard('{{ $item['id'] }}')" wire:confirm="Delete this email?" />
                            </div>
                        </div>
                        @if ($item['status'] === 'ignored')
                            @if (($item['sender_check'] ?? null) === 'unconfirmed')
                                <p class="mt-2 max-w-[62ch] text-base/6 text-pretty wrap-break-word text-neutral-600 sm:text-sm/6">It says it is from {{ $item['from'] ?: $item['envelope_from'] }}, but that could not be confirmed, so it may be someone pretending. Look at it before you press Read it.</p>
                            @else
                                <p class="mt-2 max-w-[62ch] text-base/6 text-pretty wrap-break-word text-neutral-600 sm:text-sm/6">From {{ $item['from'] ?: 'an unknown address' }}, which is not an <a href="#senders" class="font-medium text-neutral-950 underline">allowed sender</a>.</p>
                            @endif
                            <details class="mt-2 text-base/6 sm:text-sm/6">
                                <summary class="cursor-pointer font-medium">Show it</summary>
                                <p class="mt-2 wrap-break-word whitespace-pre-wrap text-neutral-700">{{ $item['text'] }}</p>
                                @if ($item['cut'] ?? false)
                                    <p class="mt-2 font-medium">The rest was not kept.</p>
                                @endif
                            </details>
                        @elseif ($item['status'] === 'failed')
                            <p class="mt-2 max-w-[62ch] text-base/6 text-pretty text-red-700 sm:text-sm/6">{{ $item['problem'] }}</p>
                        @endif
                    </div>
                @empty
                    <p class="py-6 text-base/6 text-neutral-600 sm:text-sm/6">None yet. Forward one, or paste one below.</p>
                @endforelse
            </div>
        </div>

        <livewire:inbound-address />

        <x-section title="Paste an email" hint="For when forwarding is not set up. Copy the text of the email and the AI reads it straight away.">
            <form wire:submit="paste" class="max-w-xl space-y-4">
                <div>
                    <label for="pasted" class="text-base/6 font-medium sm:text-sm/6">Text</label>
                    <textarea id="pasted" name="pasted" wire:model="pasted" rows="6" class="control mt-1"></textarea>
                    <x-error for="pasted" />
                </div>
                <x-field class="max-w-xs" label="Sent on" model="pastedDate" type="date" />
                <x-button type="submit" wire:loading.attr="disabled" wire:target="paste">
                    <span wire:loading.remove wire:target="paste">Read it</span>
                    <span wire:loading wire:target="paste">Reading…</span>
                </x-button>
            </form>
        </x-section>

        @if ($events->isNotEmpty() || $weekly)
            <x-section title="On your dashboard" :hint="'What you have approved so far.'.($hasReader ? ' Removing something takes it off the X4 Pro at its next refresh.' : '')">
                <dl class="divide-y divide-neutral-950/5 text-base/6 sm:text-sm/6">
                    @foreach ($events as $event)
                        <div class="flex items-center gap-4 py-1.5" wire:key="live-{{ $event['id'] }}">
                            <dt class="w-32 shrink-0 font-medium tabular-nums">{{ \Carbon\CarbonImmutable::parse($event['date'])->format('D j M') }}</dt>
                            <dd class="min-w-0 flex-1 text-neutral-600">{{ $event['title'] }} {{ $event['time'] }}</dd>
                            <dd><x-remove label="Remove {{ $event['title'] }}" wire:click="removeEvent('{{ $event['id'] }}')" /></dd>
                        </div>
                    @endforeach
                    @foreach ($weekly as $rule)
                        <div class="flex items-center gap-4 py-1.5" wire:key="live-{{ $rule['id'] }}">
                            <dt class="w-32 shrink-0 font-medium">Every {{ ucfirst($rule['weekday']) }}</dt>
                            <dd class="min-w-0 flex-1 text-neutral-600">{{ $rule['title'] }}{{ isset($rule['time']) ? ' '.$rule['time'] : '' }}{{ isset($rule['last_day']) ? ', until '.\Carbon\CarbonImmutable::parse($rule['last_day'])->format('D j M') : '' }}</dd>
                            <dd><x-remove label="Remove {{ $rule['title'] }}" wire:click="removeWeekly('{{ $rule['id'] }}')" /></dd>
                        </div>
                    @endforeach
                </dl>
            </x-section>
        @endif

        <livewire:school-senders />
    @endif
</div>
