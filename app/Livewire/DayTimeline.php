<?php

namespace App\Livewire;

use App\Enums\Device;
use App\Enums\ReaderView;
use App\School\DayPlan;
use App\School\SchoolSettings;
use App\School\SchoolStore;
use App\Services\Devices;
use App\Services\StopList;
use App\Trains\TrainStore;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * When the household travels on a school day, as blocks on a timeline. The
 * dashboard puts what is on now first, and the X4 Pro shows it.
 */
class DayTimeline extends Component
{
    /** Hours the timeline covers when no block is outside them. */
    private const TIMELINE = [7, 20];

    /** The blocks are in form.periods. */
    public array $form = [];

    /** The place in form.periods of the block being edited. */
    public ?int $selected = null;

    public ?string $notice = null;

    public function mount(SchoolStore $store): void
    {
        $this->form = $this->saved($store);
    }

    public function save(SchoolStore $store, Devices $devices): void
    {
        $this->notice = null;
        $this->resetValidation();
        $this->findOverlaps();

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        try {
            $store->changeSettings($this->toSettings($this->form));
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('form.'.$field, $messages[0]);
            }

            $this->selectProblem();

            return;
        }

        $this->form = $this->saved($store);
        $this->notice = $devices->savedNotice();
    }

    /**
     * Add a block to the timeline and open it.
     */
    public function addBlock(StopList $stops, TrainStore $trains, Devices $devices, string $start, string $end): void
    {
        $stop = (string) array_key_first($stops->all());
        $journey = (string) array_key_first($trains->journeys());
        $view = match (true) {
            $stop !== '' => ReaderView::Buses,
            // Only the reader has the school week.
            $devices->has(Device::Reader) => ReaderView::Week,
            $journey !== '' => ReaderView::Trains,
            default => ReaderView::Buses,
        };

        $this->form['periods'][] = ['start' => $start, 'end' => $end, 'view' => $view->value, 'stop' => $stop, 'journey' => $view === ReaderView::Trains ? $journey : ''] + ['follows_finish' => false, 'every_day' => false, 'check_minutes' => ''];
        $this->selected = array_key_last($this->form['periods']);
        $this->notice = null;
    }

    public function removeBlock(int $index): void
    {
        unset($this->form['periods'][$index]);
        $this->form['periods'] = array_values($this->form['periods']);
        $this->reset('notice', 'selected');
        // Errors belong to a block by its place in the list, which has changed.
        $this->resetValidation();
    }

    public function render(SchoolStore $store, StopList $stops, TrainStore $trains, Devices $devices): View
    {
        return view('livewire.day-timeline', [
            'hasReader' => $devices->has(Device::Reader),
            'stops' => $stops->all(),
            'journeys' => $trains->journeys(),
            'timeline' => $this->timeline($stops->all(), $trains->journeys()),
            'unsaved' => $this->toSettings($this->form) != $this->toSettings($this->saved($store)),
        ]);
    }

    /**
     * The form's blocks and the gaps between them, in minutes from midnight. A
     * block whose times are not finished still shows, so it can be opened.
     *
     * @return array{from: int, to: int, blocks: list<array<string, mixed>>, gaps: list<array<string, mixed>>}
     */
    private function timeline(array $stops, array $journeys): array
    {
        $day = CarbonImmutable::today();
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
                'every_day' => $view === ReaderView::Trains && $period['every_day'],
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

    private function saved(SchoolStore $store): array
    {
        $settings = $store->rawSettings() ?? SchoolSettings::blank();

        return ['periods' => array_map(fn (array $period) => [
            'start' => $period['start'],
            'end' => $period['end'],
            'view' => $period['view'] ?? ReaderView::Buses->value,
            'stop' => $period['stop'] ?? '',
            'journey' => $period['journey'] ?? '',
            'follows_finish' => (bool) ($period['follows_finish'] ?? false),
            'every_day' => (bool) ($period['every_day'] ?? false),
            'check_minutes' => (string) ($period['check_minutes'] ?? ''),
        ], $settings['periods'])];
    }

    private function toSettings(array $form): array
    {
        return ['periods' => array_map(fn (array $period) => [
            'stop' => $period['view'] === ReaderView::Buses->value ? $period['stop'] : null,
            'journey' => $period['view'] === ReaderView::Trains->value ? $period['journey'] : null,
            'every_day' => $period['view'] === ReaderView::Trains->value && $period['every_day'],
            'check_minutes' => $period['check_minutes'] === '' ? null : (int) $period['check_minutes'],
        ] + $period, $form['periods'])];
    }
}
