<?php

namespace App\School;

use Carbon\CarbonImmutable;

/**
 * Which days are school days, and when the buses should show on them.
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

        if ($day->isWeekend() || in_array($date, $this->settings->closed, true) || $this->eventOn($date, 'closed') !== null) {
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
     * The first school day on or after $day, or null when no term is left.
     */
    public function nextSchoolDay(CarbonImmutable $day): ?CarbonImmutable
    {
        $last = array_reduce($this->settings->terms, fn (string $last, array $term) => max($last, $term['end']), '');

        for ($day = $day->startOfDay(); $day->format('Y-m-d') <= $last; $day = $day->addDay()) {
            if ($this->isSchoolDay($day)) {
                return $day;
            }
        }

        return null;
    }

    /**
     * The day's bus periods in order. When school finishes early, the periods
     * marked follows_finish move by the same amount.
     *
     * @return list<array{start: CarbonImmutable, end: CarbonImmutable, stop: string, follows_finish: bool}>
     */
    public function periods(CarbonImmutable $day): array
    {
        $normal = $day->setTimeFromTimeString($this->settings->normalFinish);
        $finish = $this->eventOn($day->format('Y-m-d'), 'early_finish')['time'] ?? $this->settings->normalFinish;
        $shift = (int) $normal->diffInMinutes($day->setTimeFromTimeString($finish));

        $periods = array_map(function (array $period) use ($day, $shift) {
            $move = $period['follows_finish'] ? $shift : 0;

            return [
                'start' => $day->setTimeFromTimeString($period['start'])->addMinutes($move),
                'end' => $day->setTimeFromTimeString($period['end'])->addMinutes($move),
            ] + $period;
        }, $this->settings->periods);

        usort($periods, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return $periods;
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
