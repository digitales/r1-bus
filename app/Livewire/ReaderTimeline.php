<?php

namespace App\Livewire;

use App\Livewire\Concerns\PicksMoment;
use App\School\DayPlan;
use App\School\SchoolCalendar;
use App\School\SchoolStore;
use App\School\ScreenBuilder;
use App\Trains\Journey;
use App\Trains\TrainStore;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Component;

/**
 * What the lock screen reader shows at any date and time, without the reader.
 */
class ReaderTimeline extends Component
{
    use PicksMoment;

    public function render(SchoolStore $store, ScreenBuilder $screens, TrainStore $trains): View
    {
        $at = $this->at();
        $settings = $store->settings();
        $calendar = $settings === null ? null : new SchoolCalendar($settings, $store->events());
        $day = $at->startOfDay();
        $headings = array_map(fn (array $stop) => $stop['heading'], $settings->stops ?? [])
            + array_map(fn (Journey $journey) => $journey->heading(), $trains->journeys());

        return view('livewire.reader-timeline', [
            'at' => $at,
            'live' => $this->isNow(),
            'screen' => $screens->at($at),
            'moments' => $calendar?->isSchoolDay($day) ? $this->moments($calendar->plan($day), $day, $headings) : [],
            'nextSchoolDay' => $calendar?->nextSchoolDay($day->addDay()),
        ]);
    }

    /**
     * When a school day's screen changes, and what to.
     *
     * @return list<array{time: string, label: string}>
     */
    private function moments(DayPlan $plan, CarbonImmutable $day, array $headings): array
    {
        $first = $plan->nextChange($day->subSecond());

        if ($first === null) {
            return [];
        }

        return array_map(fn (array $segment) => [
            'time' => $segment['start']->format('H:i'),
            'label' => $headings[$segment['stop'] ?? $segment['journey']] ?? $segment['view']->label(),
        ], $plan->segments(min($day->setTime(7, 0), $first), $day->addDay()));
    }
}
