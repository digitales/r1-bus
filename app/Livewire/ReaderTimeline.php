<?php

namespace App\Livewire;

use App\School\DayPlan;
use App\School\SchoolCalendar;
use App\School\SchoolStore;
use App\School\ScreenBuilder;
use App\Trains\Journey;
use App\Trains\TrainStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * What the lock screen reader shows at any date and time, without the reader.
 */
class ReaderTimeline extends Component
{
    /** Both empty means now. */
    #[Url]
    public string $date = '';

    #[Url]
    public string $time = '';

    public function show(string $date, string $time): void
    {
        $this->date = $date;
        $this->time = $time;
    }

    public function now(): void
    {
        $this->reset('date', 'time');
    }

    public function step(int $minutes): void
    {
        $at = $this->at()->addMinutes($minutes);
        $this->show($at->format('Y-m-d'), $at->format('H:i'));
    }

    public function render(SchoolStore $store, ScreenBuilder $screens, TrainStore $trains): View
    {
        $at = $this->at();
        $screen = $screens->at($at);
        // Neither can say what was or will be due at another time.
        $source = ['buses' => 'TfL', 'trains' => 'National Rail'][$screen['mode']] ?? null;

        if ($source === null) {
            $screen['updated'] = $at->format('H:i');
        }

        $settings = $store->settings();
        $calendar = $settings === null ? null : new SchoolCalendar($settings, $store->events());
        $day = $at->startOfDay();
        $headings = array_map(fn (array $stop) => $stop['heading'], $settings->stops ?? [])
            + array_map(fn (Journey $journey) => $journey->heading(), $trains->journeys());

        return view('livewire.reader-timeline', [
            'at' => $at,
            'live' => $this->isNow(),
            'screen' => $screen,
            'source' => $source,
            'moments' => $calendar?->isSchoolDay($day) ? $this->moments($calendar->plan($day), $day, $headings) : [],
            'nextSchoolDay' => $calendar?->nextSchoolDay($day->addDay()),
        ]);
    }

    private function at(): CarbonImmutable
    {
        $now = CarbonImmutable::now(config('bus.timezone'));

        if ($this->isNow()) {
            return $now;
        }

        // A field can be half typed, and the address bar can hold anything.
        $given = Validator::make(['date' => $this->date, 'time' => $this->time], ['date' => 'date_format:Y-m-d', 'time' => 'date_format:H:i'])->valid();

        return CarbonImmutable::parse(($given['date'] ?? $now->format('Y-m-d')).' '.($given['time'] ?? $now->format('H:i')), config('bus.timezone'));
    }

    private function isNow(): bool
    {
        return $this->date === '' && $this->time === '';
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
