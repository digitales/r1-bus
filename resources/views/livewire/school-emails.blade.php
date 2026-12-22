<div>
    @if ($problem)
        <p class="error" role="alert">{{ $problem }}</p>
    @endif
    @if ($notice)
        <p class="notice" role="status">{{ $notice }}</p>
    @endif

    @if ($email)
        <section class="card" wire:key="review-{{ $email['id'] }}">
            <h2>Check this email</h2>
            <p class="muted">{{ $email['subject'] }}</p>
            @if ($email['attachments'])
                <p class="error">It had {{ $email['attachments'] }} {{ Str::plural('attachment', $email['attachments']) }}, which {{ $email['attachments'] === 1 ? 'was' : 'were' }} not read.</p>
            @endif

            <form wire:submit="approve">
                <label for="week">Week starting</label>
                <input id="week" type="date" wire:model="form.week_commencing">

                @foreach ($topics as $topic)
                    <label for="{{ $topic }}">{{ $topic === 'book' ? 'Focus book' : ucfirst($topic) }}</label>
                    <input id="{{ $topic }}" type="text" wire:model="form.{{ $topic }}.text">
                    <input type="text" wire:model="form.{{ $topic }}.detail" placeholder="More detail" aria-label="{{ ucfirst($topic) }} detail">
                    @include('livewire.partials.quote', ['quote' => $form[$topic]['quote'], 'text' => $email['text']])
                @endforeach

                <h3 class="gap">Dates</h3>
                @foreach ($form['events'] as $index => $event)
                    <div class="direction" wire:key="event-{{ $index }}">
                        <div class="row">
                            <input type="date" wire:model="form.events.{{ $index }}.date" aria-label="Date">
                            <input type="time" wire:model="form.events.{{ $index }}.time" aria-label="Time">
                        </div>
                        <input type="text" wire:model="form.events.{{ $index }}.title" placeholder="What" aria-label="What">
                        <input type="text" wire:model="form.events.{{ $index }}.detail" placeholder="More detail" aria-label="Detail">
                        <div class="row">
                            <select wire:model="form.events.{{ $index }}.kind" aria-label="Kind">
                                <option value="event">Event</option>
                                <option value="early_finish">Early finish, moves the buses</option>
                                <option value="closed">School closed</option>
                            </select>
                            <button type="button" class="plain" wire:click="dropRow('events', {{ $index }})">Remove</button>
                        </div>
                        @include('livewire.partials.quote', ['quote' => $event['quote'], 'text' => $email['text']])
                    </div>
                @endforeach
                <p class="actions"><button type="button" class="plain" wire:click="addEvent">Add a date</button></p>

                @if ($form['weekly'])
                    <h3 class="gap">New weekly reminders</h3>
                    @foreach ($form['weekly'] as $index => $rule)
                        <div class="direction" wire:key="weekly-{{ $index }}">
                            <p class="current">Every {{ ucfirst($rule['weekday']) }}</p>
                            <div class="row">
                                <input type="text" wire:model="form.weekly.{{ $index }}.title" aria-label="Weekly reminder">
                                <button type="button" class="plain" wire:click="dropRow('weekly', {{ $index }})">Remove</button>
                            </div>
                            @include('livewire.partials.quote', ['quote' => $rule['quote'], 'text' => $email['text']])
                        </div>
                    @endforeach
                @endif

                @foreach ($errors->all() as $error)
                    <p class="error" role="alert">{{ $error }}</p>
                @endforeach

                <details><summary>Read the email</summary><p class="email">{{ $email['text'] }}</p></details>

                <p class="actions">
                    <button type="submit">Approve</button>
                    <button type="button" class="plain" wire:click="close">Later</button>
                    <button type="button" class="plain" wire:click="discard('{{ $email['id'] }}')" wire:confirm="Delete this email?">Delete</button>
                </p>
            </form>
        </section>
    @endif

    <section class="card">
        <h2>School emails</h2>
        @forelse ($emails as $item)
            <div class="direction" wire:key="email-{{ $item['id'] }}">
                <p class="current">
                    {{ $item['subject'] ?: 'No subject' }}
                    <span class="muted">{{ \Carbon\CarbonImmutable::createFromTimestamp($item['sent_at'], config('bus.timezone'))->format('j M') }}</span>
                </p>
                @if ($item['status'] === 'ignored')
                    <p class="muted">From {{ $item['from'] ?: 'an unknown address' }}, which is not an allowed sender, so it was not read.</p>
                    <details><summary>Show it</summary><p class="email">{{ $item['text'] }}</p></details>
                @elseif ($item['status'] === 'failed')
                    <p class="error">{{ $item['problem'] }}</p>
                @endif
                <p class="actions">
                    @if ($item['status'] === 'review')
                        <button type="button" wire:click="open('{{ $item['id'] }}')">Review</button>
                    @elseif ($item['status'] === 'approved')
                        <button type="button" class="plain" wire:click="open('{{ $item['id'] }}')">Approved, open again</button>
                    @else
                        <button type="button" class="plain" wire:click="read('{{ $item['id'] }}')">{{ $item['status'] === 'failed' ? 'Try again' : 'Read it' }}</button>
                    @endif
                    <button type="button" class="plain" wire:click="discard('{{ $item['id'] }}')" wire:confirm="Delete this email?">Delete</button>
                </p>
            </div>
        @empty
            <p class="muted">None yet. Forward one, or paste one below.</p>
        @endforelse
    </section>

    <section class="card">
        <h2>Paste an email</h2>
        <form wire:submit="paste">
            <label for="pasted-date">Sent on</label>
            <input id="pasted-date" type="date" wire:model="pastedDate">
            <label for="pasted">Text</label>
            <textarea id="pasted" wire:model="pasted" rows="6"></textarea>
            @error('pasted') <p class="error" role="alert">{{ $message }}</p> @enderror
            @error('pastedDate') <p class="error" role="alert">{{ $message }}</p> @enderror
            <p class="actions">
                <button type="submit" wire:loading.attr="disabled" wire:target="paste">
                    <span wire:loading.remove wire:target="paste">Read it</span>
                    <span wire:loading wire:target="paste">Reading…</span>
                </button>
            </p>
        </form>
    </section>

    @if ($events->isNotEmpty() || $weekly)
        <section class="card">
            <h2>On the reader</h2>
            @foreach ($events as $event)
                <div class="row item" wire:key="live-{{ $event['id'] }}">
                    <span>{{ \Carbon\CarbonImmutable::parse($event['date'])->format('D j M') }}: {{ $event['title'] }} {{ $event['time'] }}</span>
                    <button type="button" class="plain" wire:click="removeEvent('{{ $event['id'] }}')">Remove</button>
                </div>
            @endforeach
            @foreach ($weekly as $rule)
                <div class="row item" wire:key="live-{{ $rule['id'] }}">
                    <span>Every {{ ucfirst($rule['weekday']) }}: {{ $rule['title'] }}</span>
                    <button type="button" class="plain" wire:click="removeWeekly('{{ $rule['id'] }}')">Remove</button>
                </div>
            @endforeach
        </section>
    @endif
</div>
