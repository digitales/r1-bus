<?php

namespace App\Livewire;

use App\Enums\ReaderView;
use App\Exceptions\TflUnavailable;
use App\School\DayPlan;
use App\School\SchoolSettings;
use App\School\SchoolStore;
use App\Services\TflClient;
use App\Trains\TrainStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The reader's settings as a form, or as the JSON they are kept in.
 */
class ReaderSettings extends Component
{
    /** Lists whose rows can be added and removed one at a time, with a new row. */
    private const ROWS = [
        'terms' => ['start' => '', 'end' => ''],
        'closed' => ['date' => ''],
        'periods' => ['start' => '', 'end' => '', 'view' => ReaderView::Buses->value, 'stop' => '', 'journey' => '', 'follows_finish' => false, 'check_minutes' => ''],
    ];

    /** Hours the timeline covers when no block is outside them. */
    private const TIMELINE = [7, 18];

    /** The settings in the shape the form edits, see fromSettings(). */
    public array $form = [];

    /** The place in form.periods of the block being edited. */
    public ?int $selected = null;

    public string $json = '';

    /** @var list<string> */
    public array $problems = [];

    public ?string $notice = null;

    public string $stopQuery = '';

    public ?string $stopProblem = null;

    /** @var list<array{naptan_id: string, name: string, stop_letter: ?string, towards: ?string}> */
    public array $foundStops = [];

    public function mount(SchoolStore $store): void
    {
        $this->load($store);
    }

    public function save(SchoolStore $store): void
    {
        $this->notice = null;
        $this->problems = [];
        $this->resetValidation();
        $this->findOverlaps();

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $settings = $this->toSettings($this->form) + ($store->rawSettings() ?? []);

        try {
            $store->saveSettings($settings);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($this->formField($field), $messages[0]);
            }

            $this->selectProblem();

            return;
        }

        $this->load($store);
        $this->notice = 'Saved. The reader uses this at its next refresh.';
    }

    public function saveJson(SchoolStore $store): void
    {
        $this->problems = [];
        $this->notice = null;
        $settings = json_decode($this->json, true);

        if (! is_array($settings)) {
            $this->problems = ['That is not valid JSON: '.json_last_error_msg().'.'];

            return;
        }

        try {
            $store->saveSettings($settings);
        } catch (ValidationException $exception) {
            $this->problems = $exception->validator->errors()->all();

            return;
        }

        $this->resetValidation();
        $this->reset('selected');
        $this->load($store);
        $this->notice = 'Saved. The reader uses this at its next refresh.';
    }

    /**
     * Put looked-up dates in the form, to be checked and saved. They replace
     * the terms in the time they cover. Days off are only ever added.
     *
     * @param  list<array{start: string, end: string}>  $terms
     * @param  list<string>  $closed
     */
    #[On('term-dates-chosen')]
    public function useTermDates(array $terms, array $closed): void
    {
        if ($terms === []) {
            return;
        }

        $from = min(array_column($terms, 'start'));
        $until = max(array_column($terms, 'end'));
        $others = array_filter($this->form['terms'], fn (array $term) => $term['end'] !== '' && ($term['end'] < $from || $term['start'] > $until));

        $this->form['terms'] = collect([...$others, ...$terms])->sortBy('start')->values()->all();
        $this->form['closed'] = collect(array_column($this->form['closed'], 'date'))
            ->merge($closed)->filter()->unique()->sort()
            ->map(fn (string $date) => ['date' => $date])->values()->all();
        $this->notice = null;
        $this->resetValidation();
    }

    public function addRow(string $list): void
    {
        if (isset(self::ROWS[$list])) {
            $this->form[$list][] = self::ROWS[$list];
            $this->notice = null;
        }
    }

    /**
     * Add a block to the timeline and open it.
     */
    public function addBlock(string $start, string $end): void
    {
        $stop = $this->form['stops'][0]['key'] ?? '';
        $view = $stop === '' ? ReaderView::Week : ReaderView::Buses;

        $this->form['periods'][] = ['start' => $start, 'end' => $end, 'view' => $view->value, 'stop' => $stop] + self::ROWS['periods'];
        $this->selected = array_key_last($this->form['periods']);
        $this->notice = null;
    }

    public function removeRow(string $list, int $index): void
    {
        if (! isset(self::ROWS[$list]) && $list !== 'stops') {
            return;
        }

        $removed = $this->form[$list][$index] ?? null;
        unset($this->form[$list][$index]);
        $this->form[$list] = array_values($this->form[$list]);
        $this->notice = null;
        // Errors belong to a row by its place in the list, which has changed.
        $this->resetValidation();

        if ($list === 'periods') {
            $this->reset('selected');
        }

        if ($list === 'stops' && $removed !== null) {
            foreach ($this->form['periods'] as $place => $period) {
                if ($period['stop'] === $removed['key']) {
                    $this->form['periods'][$place]['stop'] = '';
                }
            }
        }
    }

    public function searchStops(TflClient $tfl): void
    {
        $this->reset('foundStops', 'stopProblem');
        $query = trim($this->stopQuery);

        if ($query === '') {
            $this->stopProblem = 'Type a stop name to search.';

            return;
        }

        try {
            $this->foundStops = $tfl->searchStops($query);
        } catch (TflUnavailable) {
            $this->stopProblem = 'TfL is not answering. Try again in a moment.';

            return;
        }

        if ($this->foundStops === []) {
            $this->stopProblem = "No stops found for \"{$query}\". Check the spelling or try a nearby landmark.";
        }
    }

    public function addStop(string $naptanId): void
    {
        $stop = collect($this->foundStops)->firstWhere('naptan_id', $naptanId);

        if ($stop === null) {
            return;
        }

        $this->form['stops'][] = [
            'key' => $this->newKey($stop['name']),
            'naptan_id' => $stop['naptan_id'],
            'name' => Str::limit($stop['name'], 60, ''),
            'letter' => $stop['stop_letter'],
            'heading' => $stop['towards'] ? Str::limit('To '.$stop['towards'], 40, '') : '',
            'routes' => '',
        ];
        $this->clearSearch();
        $this->notice = null;
    }

    public function clearSearch(): void
    {
        $this->reset('foundStops', 'stopProblem', 'stopQuery');
    }

    public function regenerateToken(SchoolStore $store): void
    {
        $store->regenerateReaderToken();
    }

    public function render(SchoolStore $store): View
    {
        $saved = $this->fromSettings($store->rawSettings() ?? SchoolSettings::blank());

        return view('livewire.reader-settings', [
            'timeline' => $this->timeline(),
            'journeys' => app(TrainStore::class)->journeys(),
            'unsaved' => $this->toSettings($this->form) != $this->toSettings($saved),
        ]);
    }

    /**
     * The form's blocks and the gaps between them, in minutes from midnight. A
     * block whose times are not finished still shows, so it can be opened.
     *
     * @return array{from: int, to: int, blocks: list<array<string, mixed>>, gaps: list<array<string, mixed>>}
     */
    private function timeline(): array
    {
        $day = CarbonImmutable::today();
        $stops = array_column($this->form['stops'], null, 'key');
        $journeys = app(TrainStore::class)->journeys();
        $minutes = fn (string $time) => (int) $day->diffInMinutes($day->setTimeFromTimeString($time));
        $blocks = [];
        $planned = [];

        foreach ($this->form['periods'] as $index => $period) {
            $start = $this->isTime($period['start']) ? $minutes($period['start']) : self::TIMELINE[0] * 60;
            $end = $this->isTime($period['end']) ? $minutes($period['end']) : 0;
            $view = ReaderView::tryFrom($period['view']) ?? ReaderView::Buses;

            $blocks[] = [
                'index' => $index,
                'start' => $start,
                'end' => max($end, $start + 15),
                'time' => ($period['start'] ?: '?').' to '.($period['end'] ?: '?'),
                'view' => $view,
                'label' => match ($view) {
                    ReaderView::Buses => $stops[$period['stop']]['heading'] ?? 'Pick a stop',
                    ReaderView::Trains => isset($journeys[$period['journey']]) ? $journeys[$period['journey']]->heading() : 'Pick a journey',
                    default => $view->label(),
                },
                'check' => $period['check_minutes'],
                'problem' => $this->getErrorBag()->has("form.periods.{$index}.*"),
            ];

            if ($end > $start) {
                $planned[$index] = ['start' => $day->addMinutes($start), 'end' => $day->addMinutes($end), 'view' => $view, 'stop' => $period['stop']];
            }
        }

        $from = min([self::TIMELINE[0], ...array_map(fn (array $block) => intdiv($block['start'], 60), $blocks)]) * 60;
        $to = min(24, max([self::TIMELINE[1], ...array_map(fn (array $block) => (int) ceil($block['end'] / 60), $blocks)])) * 60;
        $segments = (new DayPlan($planned))->segments($day->addMinutes($from), $day->addMinutes($to));

        return [
            'from' => $from,
            'to' => $to,
            'blocks' => $blocks,
            'gaps' => array_map(fn (array $gap) => [
                'start' => (int) $day->diffInMinutes($gap['start']),
                'end' => (int) $day->diffInMinutes($gap['end']),
                'label' => $gap['view']->label(),
            ], array_values(array_filter($segments, fn (array $segment) => $segment['key'] === null))),
        ];
    }

    private function isTime(mixed $time): bool
    {
        return is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }

    /**
     * The reader copes with blocks that overlap, but nobody means them to.
     */
    private function findOverlaps(): void
    {
        $periods = $this->form['periods'];
        uasort($periods, fn (array $a, array $b) => $a['start'] <=> $b['start']);
        $before = null;

        foreach ($periods as $index => $period) {
            if ($before !== null && $this->isTime($period['start']) && $period['start'] < $before['end']) {
                $this->addError("form.periods.{$index}.start", "Starts before {$before['start']} to {$before['end']} is over.");
            }

            if ($before === null || $period['end'] > $before['end']) {
                $before = $period;
            }
        }

        $this->selectProblem();
    }

    /**
     * Open the first block with a problem, because only the open one shows it.
     */
    private function selectProblem(): void
    {
        $this->selected = array_find_key($this->form['periods'], fn (array $period, int $index) => $this->getErrorBag()->has("form.periods.{$index}.*")) ?? $this->selected;
    }

    private function load(SchoolStore $store): void
    {
        $settings = $store->rawSettings() ?? SchoolSettings::blank();
        $this->form = $this->fromSettings($settings);
        $this->json = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function fromSettings(array $settings): array
    {
        $stops = [];

        foreach ((array) $settings['stops'] as $key => $stop) {
            $stops[] = [
                'key' => (string) $key,
                'naptan_id' => $stop['naptan_id'],
                'name' => $stop['name'],
                'letter' => $stop['letter'] ?? null,
                'heading' => $stop['heading'],
                'routes' => implode(', ', $stop['routes'] ?? []),
            ];
        }

        return [
            'class' => $settings['class'] ?? '',
            'normal_finish' => $settings['normal_finish'],
            'terms' => array_map(fn (array $term) => ['start' => $term['start'], 'end' => $term['end']], $settings['terms']),
            'closed' => array_map(fn (string $date) => ['date' => $date], $settings['closed'] ?? []),
            'stops' => $stops,
            'periods' => array_map(fn (array $period) => [
                'start' => $period['start'],
                'end' => $period['end'],
                'view' => $period['view'] ?? ReaderView::Buses->value,
                'stop' => $period['stop'] ?? '',
                'journey' => $period['journey'] ?? '',
                'follows_finish' => (bool) ($period['follows_finish'] ?? false),
                'check_minutes' => (string) ($period['check_minutes'] ?? ''),
            ], $settings['periods']),
            'allowed_senders' => implode("\n", $settings['allowed_senders'] ?? []),
        ];
    }

    private function toSettings(array $form): array
    {
        $stops = [];

        foreach ($form['stops'] as $stop) {
            $stops[$stop['key']] = [
                'naptan_id' => $stop['naptan_id'],
                'name' => trim($stop['name']),
                'letter' => $stop['letter'],
                'heading' => trim($stop['heading']),
                'routes' => $this->split('/[\s,]+/', $stop['routes']),
            ];
        }

        return [
            'class' => trim($form['class']),
            'terms' => $form['terms'],
            'closed' => array_column($form['closed'], 'date'),
            'normal_finish' => $form['normal_finish'],
            'stops' => $stops,
            'periods' => array_map(fn (array $period) => [
                'stop' => $period['view'] === ReaderView::Buses->value ? $period['stop'] : null,
                'journey' => $period['view'] === ReaderView::Trains->value ? $period['journey'] : null,
                'check_minutes' => $period['check_minutes'] === '' ? null : (int) $period['check_minutes'],
            ] + $period, $form['periods']),
            'allowed_senders' => $this->split('/[\s,;]+/', $form['allowed_senders']),
        ];
    }

    /**
     * @return list<string>
     */
    private function split(string $pattern, string $text): array
    {
        return preg_split($pattern, $text, flags: PREG_SPLIT_NO_EMPTY);
    }

    /**
     * Where the form shows a problem with one of the settings. Stops are keyed
     * by name in the settings and by place in the form.
     */
    private function formField(string $setting): string
    {
        $parts = explode('.', $setting);

        if ($parts[0] === 'stops' && isset($parts[1])) {
            $parts[1] = array_search($parts[1], array_column($this->form['stops'], 'key'), true);
            $parts = array_slice($parts, 0, 3);
        }

        if ($parts[0] === 'closed') {
            $parts[] = 'date';
        }

        return 'form.'.implode('.', $parts[0] === 'allowed_senders' ? ['allowed_senders'] : $parts);
    }

    private function newKey(string $name): string
    {
        $base = Str::slug($name) ?: 'stop';
        $taken = array_column($this->form['stops'], 'key');
        $key = $base;

        for ($number = 2; in_array($key, $taken, true); $number++) {
            $key = "{$base}-{$number}";
        }

        return $key;
    }
}
