<?php

namespace App\Livewire;

use App\School\BankHolidays;
use App\School\SchoolSettings;
use App\School\SchoolStore;
use App\School\SchoolYear;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The class, its finish time and when school is open.
 */
class SchoolDetails extends Component
{
    /** The settings in the shape the form edits, see fromSettings(). */
    public array $form = [];

    public ?string $notice = null;

    /** The school year on show, by the year it starts in. */
    public int $year;

    /** The place in the list of the term whose dates are open. */
    #[Locked]
    public ?int $editing = null;

    public string $dayOff = '';

    /** @var array<string, string> what to check about looked-up terms, by their dates */
    #[Locked]
    public array $warnings = [];

    public function mount(SchoolStore $store): void
    {
        $this->form = $this->saved($store);
        $this->year = $this->currentYear();
    }

    public function save(SchoolStore $store): void
    {
        $this->notice = null;
        $this->resetValidation();

        try {
            $store->changeSettings($this->toSettings($this->form));
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('form.'.$field.(str_starts_with($field, 'closed.') ? '.date' : ''), $messages[0]);

                // A closed row would hide its problem.
                if (preg_match('/^terms\.(\d+)\./', $field, $place)) {
                    $this->open((int) $place[1]);
                }
            }

            return;
        }

        $this->form = $this->saved($store);
        $this->reset('editing', 'warnings');
        $this->notice = 'Saved. The X4 Pro uses this at its next refresh.';
    }

    /**
     * Throw away every change since the last save.
     */
    public function revert(SchoolStore $store): void
    {
        $this->form = $this->saved($store);
        $this->reset('editing', 'warnings', 'dayOff');
        $this->changed();
    }

    /**
     * Put looked-up dates on the calendar, to be checked and saved. They
     * replace the terms in the time they cover. Days off are only ever added.
     *
     * @param  list<array{start: string, end: string, warning?: ?string}>  $terms
     * @param  list<string>  $closed
     */
    #[On('term-dates-found')]
    public function useTermDates(array $terms, array $closed): void
    {
        if ($terms === []) {
            return;
        }

        $from = min(array_column($terms, 'start'));
        $until = max(array_column($terms, 'end'));
        $others = array_filter($this->form['terms'], fn (array $term) => $term['end'] !== '' && ($term['end'] < $from || $term['start'] > $until));

        $this->warnings = [];

        foreach ($terms as $term) {
            if (is_string($term['warning'] ?? null)) {
                $this->warnings[$term['start'].' '.$term['end']] = $term['warning'];
            }
        }

        $this->form['terms'] = collect([...$others, ...$terms])
            ->map(fn (array $term) => ['start' => $term['start'], 'end' => $term['end']])
            ->sortBy('start')->values()->all();
        $this->setClosed([...array_column($this->form['closed'], 'date'), ...$closed]);
        $this->editing = null;
        $this->year = $this->currentYear();
        $this->changed();
    }

    public function edit(int $index): void
    {
        $this->editing = $this->editing === $index ? null : $index;
    }

    public function addTerm(): void
    {
        $this->form['terms'][] = ['start' => '', 'end' => ''];
        $this->editing = array_key_last($this->form['terms']);
        $this->changed();
    }

    public function removeTerm(int $index): void
    {
        unset($this->form['terms'][$index]);
        $this->form['terms'] = array_values($this->form['terms']);
        $this->editing = null;
        $this->changed();
    }

    /**
     * Turn a school day into a day off, or back.
     */
    public function toggleDay(string $date): void
    {
        $closed = array_column($this->form['closed'], 'date');

        if (in_array($date, $closed, true)) {
            $this->removeDayOff($date);
        } elseif (SchoolYear::date($date)?->isWeekday() && $this->schoolYear()->inTerm($date)) {
            $this->setClosed([...$closed, $date]);
            $this->changed();
        }
    }

    public function addDayOff(): void
    {
        $day = SchoolYear::date($this->dayOff);

        $problem = match (true) {
            $day === null => 'Pick a date.',
            $day->isWeekend() => 'That is a weekend already.',
            ! $this->schoolYear()->inTerm($this->dayOff) => 'That is not in a term, so it is off already.',
            default => null,
        };

        if ($problem !== null) {
            $this->addError('dayOff', $problem);

            return;
        }

        $this->setClosed([...array_column($this->form['closed'], 'date'), $this->dayOff]);
        $this->year = SchoolYear::of($day);
        $this->dayOff = '';
        $this->changed();
    }

    public function removeDayOff(string $date): void
    {
        $this->setClosed(array_diff(array_column($this->form['closed'], 'date'), [$date]));
        $this->changed();
    }

    /**
     * Follow a term to the year it was moved to.
     */
    public function updatedForm(mixed $value, string $key): void
    {
        $day = str_starts_with($key, 'terms.') && str_ends_with($key, '.start') && is_string($value) ? SchoolYear::date($value) : null;

        if ($day !== null) {
            $this->year = SchoolYear::of($day);
        }

        $this->notice = null;
    }

    public function render(SchoolStore $store, BankHolidays $bankHolidays): View
    {
        $saved = $this->saved($store);
        $year = $this->schoolYear($bankHolidays->names());
        $years = array_filter(array_map(fn (array $term) => SchoolYear::date($term['start']), $this->form['terms']));
        $years = array_unique([$this->currentYear(), $this->year, ...array_map(SchoolYear::of(...), $years)]);
        sort($years);

        return view('livewire.school-details', [
            'schoolYear' => $year,
            'years' => $years,
            'terms' => $year->terms(),
            'today' => CarbonImmutable::now(config('bus.timezone'))->format('Y-m-d'),
            // Not on the calendar: dates still being typed, or days off outside every term.
            'unplaced' => array_filter($this->form['terms'], fn (array $term) => ! $this->placed($term)),
            'strays' => array_filter($this->form['closed'], fn (array $day) => ! SchoolYear::date($day['date'])?->isWeekday() || ! $year->inTerm($day['date'])),
            'savedTerms' => $saved['terms'],
            'unsaved' => $this->form != $saved,
        ]);
    }

    private function open(int $index): void
    {
        $this->editing = $index;
        $start = SchoolYear::date($this->form['terms'][$index]['start']);

        if ($start !== null) {
            $this->year = SchoolYear::of($start);
        }
    }

    private function changed(): void
    {
        $this->notice = null;
        // Errors belong to a row by its place in the list, which may have changed.
        $this->resetValidation();
    }

    private function placed(array $term): bool
    {
        $start = SchoolYear::date($term['start']);
        $end = SchoolYear::date($term['end']);

        return $start !== null && $end !== null && $end >= $start;
    }

    private function setClosed(array $dates): void
    {
        $this->form['closed'] = collect($dates)->filter()->unique()->sort()
            ->map(fn (string $date) => ['date' => $date])->values()->all();
    }

    private function currentYear(): int
    {
        return SchoolYear::of(CarbonImmutable::now(config('bus.timezone')));
    }

    /**
     * @param  array<string, string>  $bankHolidays
     */
    private function schoolYear(array $bankHolidays = []): SchoolYear
    {
        return new SchoolYear($this->year, $this->form['terms'], array_column($this->form['closed'], 'date'), $bankHolidays);
    }

    private function saved(SchoolStore $store): array
    {
        return $this->fromSettings($store->rawSettings() ?? SchoolSettings::blank());
    }

    private function fromSettings(array $settings): array
    {
        return [
            'class' => $settings['class'] ?? '',
            'normal_finish' => $settings['normal_finish'],
            'terms' => array_map(fn (array $term) => ['start' => $term['start'], 'end' => $term['end']], $settings['terms']),
            'closed' => array_map(fn (string $date) => ['date' => $date], $settings['closed'] ?? []),
        ];
    }

    private function toSettings(array $form): array
    {
        return [
            'class' => trim($form['class']),
            'normal_finish' => $form['normal_finish'],
            'terms' => $form['terms'],
            'closed' => array_column($form['closed'], 'date'),
        ];
    }
}
