<?php

namespace App\Livewire;

use App\Enums\Device;
use App\School\SchoolInbox;
use App\School\SchoolStore;
use App\School\WeekExtraction;
use App\Services\Devices;
use App\Support\NearbyDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SchoolEmails extends Component
{
    public string $pasted = '';

    public string $pastedDate = '';

    #[Locked]
    public ?string $reviewing = null;

    public array $form = [];

    public ?string $problem = null;

    public ?string $notice = null;

    public function mount(SchoolStore $store): void
    {
        $store->pruneEmails();
        $this->pastedDate = $this->today();
    }

    public function paste(SchoolInbox $inbox, SchoolStore $store): void
    {
        $this->validate([
            'pasted' => ['required', 'string', 'max:200000'],
            'pastedDate' => ['required', ...NearbyDates::rules()],
        ], attributes: ['pasted' => 'email text', 'pastedDate' => 'sent date']);

        // Pasting here is its own permission, so the sender list does not apply.
        $email = $inbox->receive([
            'message_id' => 'pasted:'.sha1($this->pastedDate.$this->pasted),
            'from' => '',
            'envelope_from' => '',
            'verified' => null,
            'subject' => 'Pasted email',
            'text' => $this->pasted,
            'sent_at' => CarbonImmutable::parse($this->pastedDate.' 12:00', config('bus.timezone'))->getTimestamp(),
            'attachments' => 0,
        ], trusted: true);

        $this->pasted = '';
        $this->pastedDate = $this->today();
        $this->open($store, $email['id']);
    }

    public function read(SchoolInbox $inbox, SchoolStore $store, string $id): void
    {
        if ($email = $store->email($id)) {
            $inbox->read($email);
            $this->open($store, $id);
        }
    }

    public function open(SchoolStore $store, string $id): void
    {
        $this->close();
        $email = $store->email($id);

        if ($email === null || $email['extraction'] === null) {
            $this->problem = $email['problem'] ?? null;

            return;
        }

        $this->reviewing = $id;
        $this->form = $email['extraction'];

        // One read before weekly reminders had these.
        $this->form['weekly'] = array_map(fn (array $rule) => $rule + ['time' => null, 'detail' => null, 'last_day' => null], $this->form['weekly']);

        foreach (WeekExtraction::TOPICS as $topic) {
            $this->form[$topic] ??= ['text' => '', 'detail' => '', 'quote' => null];
        }
    }

    public function close(): void
    {
        $this->reset('reviewing', 'form', 'problem', 'notice');
        $this->resetValidation();
    }

    public function addEvent(): void
    {
        $this->form['events'][] = ['date' => '', 'title' => '', 'time' => '', 'detail' => '', 'kind' => 'event', 'quote' => null];
    }

    /**
     * Turn a date into a weekly reminder on the same weekday.
     */
    public function makeWeekly(int $index): void
    {
        $event = $this->form['events'][$index] ?? null;

        if ($event === null) {
            return;
        }

        $weekday = strtolower($this->parsed($event['date'])?->format('l') ?? '');
        $this->form['weekly'][] = [
            'weekday' => in_array($weekday, WeekExtraction::WEEKDAYS, true) ? $weekday : 'monday',
            'last_day' => null,
        ] + Arr::only($event, ['title', 'time', 'detail', 'quote']);
        $this->dropRow('events', $index);
    }

    /**
     * Turn a weekly reminder into one date: its day in the week the email is
     * about, or the first one after it was sent.
     */
    public function makeOnce(SchoolStore $store, int $index): void
    {
        $rule = $this->form['weekly'][$index] ?? null;
        $email = $this->reviewing === null ? null : $store->email($this->reviewing);

        if ($rule === null || $email === null) {
            return;
        }

        $from = $this->parsed($this->form['week_commencing'])
            ?? CarbonImmutable::createFromTimestamp($email['sent_at'], config('bus.timezone'))->startOfDay()->addDay();
        $offset = array_search($rule['weekday'], WeekExtraction::WEEKDAYS, true) + 1 - $from->dayOfWeekIso;
        $this->form['events'][] = [
            'date' => $from->addDays(($offset + 7) % 7)->format('Y-m-d'),
            'kind' => 'event',
        ] + Arr::only($rule, ['title', 'time', 'detail', 'quote']);
        $this->dropRow('weekly', $index);
    }

    public function dropRow(string $list, int $index): void
    {
        if (in_array($list, ['events', 'weekly'], true)) {
            unset($this->form[$list][$index]);
            $this->form[$list] = array_values($this->form[$list]);
        }
    }

    public function approve(SchoolStore $store, Devices $devices): void
    {
        if ($this->reviewing === null) {
            return;
        }

        $this->validate([
            'form.week_commencing' => ['nullable', ...NearbyDates::rules()],
            'form.events.*.date' => ['required', ...NearbyDates::rules()],
            'form.events.*.title' => ['required', 'string', 'max:60'],
            'form.events.*.time' => ['nullable', 'date_format:H:i', 'required_if:form.events.*.kind,early_finish'],
            'form.weekly.*.title' => ['required', 'string', 'max:60'],
            'form.weekly.*.weekday' => [Rule::in(WeekExtraction::WEEKDAYS)],
            'form.weekly.*.time' => ['nullable', 'date_format:H:i'],
            'form.weekly.*.last_day' => ['nullable', ...NearbyDates::rules()],
        ], [
            'form.events.*.time.required_if' => 'An early finish needs a time.',
        ], [
            'form.week_commencing' => 'week',
            'form.events.*.date' => 'event date',
            'form.events.*.title' => 'event title',
            'form.events.*.time' => 'event time',
            'form.weekly.*.title' => 'weekly reminder',
            'form.weekly.*.weekday' => 'weekday',
            'form.weekly.*.time' => 'weekly reminder time',
            'form.weekly.*.last_day' => 'last day',
        ]);

        $extraction = WeekExtraction::clean($this->form);

        if ($extraction['week_commencing'] === null && array_filter(array_intersect_key($extraction, array_flip(WeekExtraction::TOPICS)))) {
            $this->addError('form.week_commencing', 'Say which week the book, phonics and maths are for.');

            return;
        }

        $store->publish($extraction, $this->reviewing);
        $this->close();
        $this->notice = $devices->savedNotice('Approved.');
    }

    public function discard(SchoolStore $store, string $id): void
    {
        $store->deleteEmail($id);
        $this->close();
    }

    public function removeEvent(SchoolStore $store, string $id): void
    {
        $store->removeEvent($id);
    }

    public function removeWeekly(SchoolStore $store, string $id): void
    {
        $store->removeWeekly($id);
    }

    public function render(SchoolStore $store, Devices $devices): View
    {
        return view('livewire.school-emails', [
            'hasReader' => $devices->has(Device::Reader),
            'emails' => $store->emails(),
            'sources' => $store->sources(),
            'email' => $this->reviewing === null ? null : $store->email($this->reviewing),
            'events' => collect($store->events())->where('date', '>=', $this->today())->sortBy('date')->values(),
            'weekly' => $store->weekly(),
            'topics' => WeekExtraction::TOPICS,
        ]);
    }

    private function parsed(?string $date): ?CarbonImmutable
    {
        return Validator::make(['date' => $date], ['date' => ['required', ...NearbyDates::rules()]])->passes()
            ? CarbonImmutable::parse($date, config('bus.timezone'))
            : null;
    }

    private function today(): string
    {
        return CarbonImmutable::now(config('bus.timezone'))->format('Y-m-d');
    }
}
