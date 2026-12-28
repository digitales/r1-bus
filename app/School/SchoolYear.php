<?php

namespace App\School;

use Carbon\CarbonImmutable;

/**
 * One school year, September to August, laid out for the admin: what each day
 * is, and the terms with the holidays between them. Works on dates that are
 * still being typed, so anything that is not a real date is left out.
 */
final readonly class SchoolYear
{
    /** Longer than any holiday, so there is a term missing in between. */
    private const LONGEST_HOLIDAY_DAYS = 70;

    /** @var list<array{index: int, start: CarbonImmutable, end: CarbonImmutable}> in order, from every year */
    private array $terms;

    /** @var list<array{after: int, name: string, start: CarbonImmutable, end: CarbonImmutable, days: int}> */
    private array $holidays;

    /**
     * @param  int  $year  the one it starts in
     * @param  array<int, array{start: ?string, end: ?string}>  $terms
     * @param  list<?string>  $closed
     * @param  array<string, string>  $bankHolidays  names by date
     */
    public function __construct(public int $year, array $terms, private array $closed, private array $bankHolidays)
    {
        $valid = [];

        foreach ($terms as $index => $term) {
            $start = self::date($term['start']);
            $end = self::date($term['end']);

            if ($start !== null && $end !== null && $end >= $start) {
                $valid[] = ['index' => $index, 'start' => $start, 'end' => $end];
            }
        }

        usort($valid, fn (array $a, array $b) => $a['start'] <=> $b['start']);
        $this->terms = $valid;
        $this->holidays = $this->between($valid);
    }

    public static function date(?string $date): ?CarbonImmutable
    {
        // Browsers send years such as 0002 while one is being typed.
        if (! preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', (string) $date, $part) || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        return CarbonImmutable::parse($date, config('bus.timezone'));
    }

    /**
     * The school year a day is in. Some schools go back in late August.
     */
    public static function of(CarbonImmutable $day): int
    {
        return $day->format('m-d') >= '08-15' ? $day->year : $day->year - 1;
    }

    /**
     * Looked-up terms replace the ones in the time they cover, and the rest stay.
     *
     * @param  list<array{start: string, end: string}>  $terms
     * @param  non-empty-list<array{start: string, end: string}>  $found
     * @return list<array{start: string, end: string}> in order
     */
    public static function mergeTerms(array $terms, array $found): array
    {
        $from = min(array_column($found, 'start'));
        $until = max(array_column($found, 'end'));
        $others = array_filter($terms, fn (array $term) => $term['end'] !== '' && ($term['end'] < $from || $term['start'] > $until));

        return collect([...$others, ...$found])
            ->map(fn (array $term) => ['start' => $term['start'], 'end' => $term['end']])
            ->sortBy('start')->values()->all();
    }

    public function name(): string
    {
        return $this->year.' to '.($this->year + 1);
    }

    /**
     * @return list<array{name: string, blanks: int, days: list<array{date: string, number: int, kind: ?string, label: string}>}>
     */
    public function months(): array
    {
        $first = CarbonImmutable::parse("{$this->year}-09-01", config('bus.timezone'));

        return array_map(function (int $number) use ($first) {
            $month = $first->addMonths($number);

            return [
                'name' => $month->format('F Y'),
                'blanks' => $month->dayOfWeekIso - 1,
                'days' => array_map(fn (int $day) => $this->day($month->setDay($day)), range(1, $month->daysInMonth)),
            ];
        }, range(0, 11));
    }

    /**
     * This year's terms in order, each with its days off and the holiday after it.
     *
     * @return list<array{index: int, name: string, start: CarbonImmutable, end: CarbonImmutable, days: int, off: list<array{date: string, label: string}>, holiday: ?array{name: string, start: CarbonImmutable, end: CarbonImmutable, days: int}}>
     */
    public function terms(): array
    {
        $terms = array_values(array_filter($this->terms, fn (array $term) => self::of($term['start']) === $this->year));
        $seasons = array_map(fn (array $term) => $this->season($term['start']), $terms);
        $halves = array_count_values($seasons);
        $seen = [];

        return array_map(function (array $term, string $season) use ($halves, &$seen) {
            $seen[$season] = ($seen[$season] ?? 0) + 1;
            $off = $this->daysOff($term);

            return $term + [
                'name' => $halves[$season] === 1 ? "{$season} term" : "{$season} {$seen[$season]}",
                'days' => $this->weekdays($term['start'], $term['end']) - count($off),
                'off' => $off,
                'holiday' => array_column($this->holidays, null, 'after')[$term['index']] ?? null,
            ];
        }, $terms, $seasons);
    }

    public function schoolDays(): int
    {
        return array_sum(array_column($this->terms(), 'days'));
    }

    public function inTerm(string $date): bool
    {
        foreach ($this->terms as $term) {
            if ($date >= $term['start']->format('Y-m-d') && $date <= $term['end']->format('Y-m-d')) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a day off is for, when it is known.
     */
    public function dayOffLabel(CarbonImmutable $day): string
    {
        $name = $this->bankHolidays[$day->format('Y-m-d')] ?? null;

        return $day->format('D j M').($name === null ? '' : ', '.$name);
    }

    private function day(CarbonImmutable $day): array
    {
        $date = $day->format('Y-m-d');
        $bank = $this->bankHolidays[$date] ?? null;

        [$kind, $what] = match (true) {
            $day->isWeekend() => [null, 'weekend'],
            ! $this->inTerm($date) => ($holiday = $this->holidayOn($day)) === null ? [null, 'no dates'] : ['holiday', $holiday],
            ! in_array($date, $this->closed, true) => ['term', 'school day'],
            $bank !== null => ['bank', $bank],
            default => ['off', 'day off'],
        };

        return ['date' => $date, 'number' => $day->day, 'kind' => $kind, 'label' => $day->format('l j F').', '.$what];
    }

    private function holidayOn(CarbonImmutable $day): ?string
    {
        foreach ($this->holidays as $holiday) {
            if ($day >= $holiday['start'] && $day <= $holiday['end']) {
                return $holiday['name'];
            }
        }

        return null;
    }

    private function daysOff(array $term): array
    {
        $off = [];

        foreach (array_unique($this->closed) as $date) {
            $day = self::date($date);

            if ($day !== null && ! $day->isWeekend() && $day >= $term['start'] && $day <= $term['end']) {
                $off[] = ['date' => $date, 'label' => $this->dayOffLabel($day)];
            }
        }

        usort($off, fn (array $a, array $b) => $a['date'] <=> $b['date']);

        return $off;
    }

    /**
     * The holidays after each term, from its first weekday to its last.
     */
    private function between(array $terms): array
    {
        $holidays = [];

        foreach ($terms as $place => $term) {
            $next = $terms[$place + 1]['start'] ?? null;
            $season = $this->season($term['start']);

            // The summer holiday is known before next year's dates are.
            if ($next === null && $season === 'Summer' && $term['end']->month >= 7) {
                $next = $term['end']->setDate($term['end']->year, 9, 1);
            }

            $start = $term['end']->addDay();

            if ($next === null || $next <= $start || $start->diffInDays($next) > self::LONGEST_HOLIDAY_DAYS) {
                continue;
            }

            $end = $next->subDay();
            $days = $this->weekdays($start, $end);

            if ($days === 0) {
                continue;
            }

            $holidays[] = [
                'after' => $term['index'],
                'name' => match (true) {
                    $season === $this->season($next) => 'Half term',
                    $season === 'Autumn' => 'Christmas holiday',
                    $season === 'Spring' => 'Easter holiday',
                    default => 'Summer holiday',
                },
                'start' => $start->isWeekend() ? $start->nextWeekday() : $start,
                'end' => $end->isWeekend() ? $end->previousWeekday() : $end,
                'days' => $days,
            ];
        }

        return $holidays;
    }

    private function season(CarbonImmutable $start): string
    {
        return match (true) {
            $start->month >= 8 => 'Autumn',
            $start->month <= 3 => 'Spring',
            default => 'Summer',
        };
    }

    private function weekdays(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $from->diffInWeekdays($to->addDay());
    }
}
