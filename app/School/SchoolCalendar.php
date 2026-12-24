<?php

namespace App\School;

use App\Support\NearbyDates;
use Carbon\CarbonImmutable;

/**
 * Which days are school days, and what shows when on them.
 */
final readonly class SchoolCalendar
{
    /**
     * @param  list<array<string, mixed>>  $events  approved events
     */
    public function __construct(private SchoolSettings $settings, private array $events) {}

    public function isSchoolDay(CarbonImmutable $day): bool
    {
        $date = $day->format('Y-m-d');

        if ($this->isClosed($day)) {
            return false;
        }

        foreach ($this->settings->terms as $term) {
            if ($date >= $term['start'] && $date <= $term['end']) {
                return true;
            }
        }

        return false;
    }

    /**
     * A weekend, a day off in the settings or a closure, in term or not.
     */
    public function isClosed(CarbonImmutable $day): bool
    {
        $date = $day->format('Y-m-d');

        return $day->isWeekend() || in_array($date, $this->settings->closed, true) || $this->eventOn($date, 'closed') !== null;
    }

    /**
     * The first school day on or after $day, or null when no term is left.
     */
    public function nextSchoolDay(CarbonImmutable $day): ?CarbonImmutable
    {
        $last = array_reduce($this->settings->terms, fn (string $last, array $term) => max($last, $term['end']), '');
        $last = min($last, NearbyDates::last());

        for ($day = $day->startOfDay(); $day->format('Y-m-d') <= $last; $day = $day->addDay()) {
            if ($this->isSchoolDay($day)) {
                return $day;
            }
        }

        return null;
    }

    /**
     * Whether no saved term says if this day was a school day, because it is
     * before the first of them.
     */
    public function isBeforeTerms(CarbonImmutable $day): bool
    {
        $starts = array_column($this->settings->terms, 'start');

        return $starts !== [] && $day->format('Y-m-d') < min($starts);
    }

    /**
     * The nearest day before and after $day that is worth looking at: a school
     * day, a day with something on it, or today. The saved terms and $known say
     * how far to look, within a few years of today.
     *
     * @param  list<string>  $known  dates outside the terms that may have something on them
     * @param  callable(CarbonImmutable): bool  $hasSomething
     * @return array{previous: ?CarbonImmutable, next: ?CarbonImmutable}
     */
    public function neighbours(CarbonImmutable $day, CarbonImmutable $today, array $known, callable $hasSomething): array
    {
        $dates = [...array_column($this->settings->terms, 'start'), ...array_column($this->settings->terms, 'end'), $today->format('Y-m-d'), ...$known];
        $first = max(min($dates), NearbyDates::first());
        $last = min(max($dates), NearbyDates::last());
        $worthwhile = fn (CarbonImmutable $day) => $day->isSameDay($today) || $this->isSchoolDay($day) || $hasSomething($day);
        $search = function (int $step) use ($day, $first, $last, $worthwhile) {
            for ($other = $day->addDays($step); $other->format('Y-m-d') >= $first && $other->format('Y-m-d') <= $last; $other = $other->addDays($step)) {
                if ($worthwhile($other)) {
                    return $other;
                }
            }

            return null;
        };

        return ['previous' => $search(-1), 'next' => $search(1)];
    }

    /**
     * What shows when. When school finishes early, the periods marked
     * follows_finish move by the same amount. A day off has only the periods
     * marked every_day.
     */
    public function plan(CarbonImmutable $day): DayPlan
    {
        $school = $this->isSchoolDay($day);
        $periods = $school ? $this->settings->periods : array_filter($this->settings->periods, fn (array $period) => $period['every_day']);
        $normal = $day->setTimeFromTimeString($this->settings->normalFinish);
        $finish = $this->eventOn($day->format('Y-m-d'), 'early_finish')['time'] ?? $this->settings->normalFinish;
        $shift = (int) $normal->diffInMinutes($day->setTimeFromTimeString($finish));

        return new DayPlan(array_map(function (array $period) use ($day, $shift) {
            $move = $period['follows_finish'] ? $shift : 0;

            return [
                'start' => $day->setTimeFromTimeString($period['start'])->addMinutes($move),
                'end' => $day->setTimeFromTimeString($period['end'])->addMinutes($move),
                'moved' => $move !== 0,
            ] + $period;
        }, $periods), $school);
    }

    private function eventOn(string $date, string $kind): ?array
    {
        foreach ($this->events as $event) {
            if ($event['date'] === $date && $event['kind'] === $kind) {
                return $event;
            }
        }

        return null;
    }
}
