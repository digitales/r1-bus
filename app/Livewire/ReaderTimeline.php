<?php

namespace App\Livewire;

use App\School\SchoolCalendar;
use App\School\SchoolStore;
use App\School\ScreenBuilder;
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

    public function render(SchoolStore $store, ScreenBuilder $screens): View
    {
        $at = $this->at();
        $screen = $screens->at($at);
        $buses = $screen['mode'] === 'buses';

        if (! $buses) {
            $screen['updated'] = $at->format('H:i');
        }

        $settings = $store->settings();
        $calendar = $settings === null ? null : new SchoolCalendar($settings, $store->events());
        $day = $at->startOfDay();

        return view('livewire.reader-timeline', [
            'at' => $at,
            'live' => $this->isNow(),
            'screen' => $screen,
            'buses' => $buses,
            'moments' => $calendar?->isSchoolDay($day) ? $this->moments($calendar->periods($day), $settings->stops) : [],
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
    private function moments(array $periods, array $stops): array
    {
        if ($periods === []) {
            return [];
        }

        $moments = [['time' => '07:00', 'label' => 'What today needs']];

        foreach ($periods as $index => $period) {
            $moments[] = ['time' => $period['start']->format('H:i'), 'label' => $stops[$period['stop']]['heading']];
            $next = $periods[$index + 1] ?? null;

            if ($next === null || $period['end']->lt($next['start'])) {
                $moments[] = ['time' => $period['end']->format('H:i'), 'label' => $next === null ? 'What is next' : 'School week'];
            }
        }

        return array_values(array_filter($moments, fn (array $moment, int $index) => $index > 0 || $periods[0]['start']->format('H:i') > '07:00', ARRAY_FILTER_USE_BOTH));
    }
}
