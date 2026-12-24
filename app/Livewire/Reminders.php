<?php

namespace App\Livewire;

use App\School\ReminderStore;
use App\School\WeekExtraction;
use App\Support\NearbyDates;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Reminders added by hand, for one day or for every week.
 */
class Reminders extends Component
{
    public string $title = '';

    /** "once" or "weekly" */
    public string $repeats = 'once';

    public string $date = '';

    public string $weekday = 'monday';

    public string $time = '';

    public bool $schoolDays = true;

    /** Only for a weekly one. Empty means it keeps going. */
    public string $lastDay = '';

    /** The reminder being changed, or null when adding one. */
    public ?string $editing = null;

    public ?string $notice = null;

    public function save(ReminderStore $store): void
    {
        $this->notice = null;
        // The reader's font has no curly quotes or long dashes.
        $this->title = WeekExtraction::text($this->title, 1000) ?? '';
        $once = $this->repeats === 'once';

        $this->validate([
            'title' => ['required', 'max:60'],
            'repeats' => [Rule::in(['once', 'weekly'])],
            'date' => $once ? ['required', ...NearbyDates::rules(), 'after_or_equal:'.$this->today()] : [],
            'weekday' => $once ? [] : [Rule::in(ReminderStore::WEEKDAYS)],
            'time' => ['nullable', 'date_format:H:i'],
            'lastDay' => $once ? [] : ['nullable', ...NearbyDates::rules(), 'after_or_equal:'.$this->today()],
        ], [
            'title.required' => 'Say what to remember.',
            'title.max' => 'Keep it to 60 characters so it fits the screen.',
            'date.required' => 'Pick a day.',
            'lastDay.after_or_equal' => 'That day has gone. Pick today or later, or remove the reminder.',
            'date.after_or_equal' => 'That day has gone. Pick today or later.',
        ]);

        // Taken away on another screen since: saving would bring it back.
        if ($this->editing !== null && $store->find($this->editing) === null) {
            $this->cancel();
            $this->addError('title', 'That reminder was removed. Add it again if you still want it.');

            return;
        }

        $store->save($this->title, $this->time ?: null, $once ? $this->date : null, $once ? null : $this->weekday, $this->schoolDays, $this->editing, $once ? null : ($this->lastDay ?: null));
        $notice = ($this->editing === null ? 'Added ' : 'Saved ').$this->title.'.';
        $this->cancel();
        $this->notice = $notice;
    }

    public function edit(ReminderStore $store, string $id): void
    {
        $reminder = $store->find($id);
        $this->cancel();

        if ($reminder === null) {
            return;
        }

        $this->editing = $id;
        $this->title = $reminder['title'];
        $this->repeats = $reminder['date'] === null ? 'weekly' : 'once';
        $this->date = $reminder['date'] ?? '';
        $this->weekday = $reminder['weekday'] ?? 'monday';
        $this->time = $reminder['time'] ?? '';
        $this->lastDay = $reminder['last_day'] ?? '';
        $this->schoolDays = $reminder['date'] !== null || $reminder['school_days'];
    }

    public function cancel(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function remove(ReminderStore $store, string $id): void
    {
        $store->remove($id);
        $this->notice = null;

        if ($this->editing === $id) {
            $this->cancel();
        }
    }

    public function render(ReminderStore $store): View
    {
        return view('livewire.reminders', ['reminders' => $store->current(), 'today' => $this->today()]);
    }

    private function today(): string
    {
        return CarbonImmutable::now(config('bus.timezone'))->format('Y-m-d');
    }
}
