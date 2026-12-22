<?php

namespace App\School;

use App\Exceptions\TflUnavailable;
use App\Services\ArrivalsService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;

/**
 * Decides what the reader shows now. The reader only draws it.
 */
final class ScreenBuilder
{
    /** Wakes the reader can keep to: it wakes on whole multiples of these in local time. */
    private const INTERVALS = [3600, 1800, 1200, 900, 600, 300, 60];

    private const EARLY_SECONDS = 60;

    public function __construct(private SchoolStore $store, private ArrivalsService $arrivals) {}

    public function at(CarbonInterface $now): array
    {
        // The reader can wake a little early. Without this it would be told the
        // buses have not started yet, and sleep through them.
        $now = CarbonImmutable::instance($now)->setTimezone(config('bus.timezone'))->addSeconds(self::EARLY_SECONDS);
        $settings = $this->store->settings();

        if ($settings === null || $settings->terms === []) {
            return $this->screen($now, 'idle', 'Not set up yet', 'Add the term dates on the website.', refresh: 1800);
        }

        $calendar = new SchoolCalendar($settings, $this->store->events());
        $today = $now->startOfDay();

        if (! $calendar->isSchoolDay($today)) {
            return $this->outOfHours($now, $calendar, $today->addDay());
        }

        $periods = $calendar->periods($today);

        foreach ($periods as $period) {
            if ($now->gte($period['start']) && $now->lt($period['end'])) {
                return $this->buses($now, $settings->stops[$period['stop']]);
            }
        }

        $next = Arr::first($periods, fn (array $period) => $period['start']->gt($now));

        if ($next === null) {
            return $this->outOfHours($now, $calendar, $today->addDay());
        }

        // Before the first buses the day ahead matters most, after them the week does.
        return $next === $periods[0]
            ? $this->day($now, $today, 'Today', $next['start'])
            : $this->week($now, $settings, $next['start']);
    }

    private function buses(CarbonImmutable $now, array $stop): array
    {
        $place = $stop['name'].($stop['letter'] ? ', Stop '.$stop['letter'] : '');

        try {
            $result = $this->arrivals->upcoming($stop['naptan_id'], $stop['routes']);
        } catch (TflUnavailable) {
            return $this->screen($now, 'buses', $stop['heading'], $place, [
                'message' => 'TfL is not answering. Trying again every minute.',
            ], config('school.bus_refresh_seconds'));
        }

        $buses = array_slice($result['arrivals'], 0, config('school.max_buses'));

        return $this->screen($now, 'buses', $stop['heading'], $place, [
            'buses' => array_map(fn (array $bus) => [
                'route' => $bus['route'],
                'destination' => $bus['destination'],
                'due_at' => $bus['expected_at'],
                'minutes' => max(0, intdiv($bus['expected_at'] - now()->getTimestamp(), 60)),
            ], $buses),
            'message' => $buses === [] ? 'No buses due.' : null,
            'updated' => $this->clock($result['fetched_at']),
            'footer' => $result['stale'] ? 'Old times, TfL is not answering' : null,
        ], config('school.bus_refresh_seconds'));
    }

    private function week(CarbonImmutable $now, SchoolSettings $settings, CarbonImmutable $nextBuses): array
    {
        $monday = $now->startOfWeek();
        $week = $this->store->weeks()[$monday->format('Y-m-d')] ?? null;
        $calendar = new SchoolCalendar($settings, $this->store->events());

        $rows = [];

        for ($day = $now->startOfDay(); $day->lte($monday->addDays(4)); $day = $day->addDay()) {
            array_push($rows, ...$this->needs($day, $calendar, $day->isSameDay($now)));
        }

        $topics = [];

        $modules = $this->store->layout()->shown();

        foreach (array_column($modules, 'id') as $key) {
            if (isset($week[$key])) {
                $topics[] = ['key' => $key, 'label' => ScreenLayout::MODULES[$key], 'text' => $week[$key]['text'], 'detail' => $week[$key]['detail']];
            }
        }

        return $this->screen($now, 'week', 'Week of '.$monday->format('j F'), $settings->class, [
            'rows' => $rows,
            'topics' => $topics,
            'modules' => $modules,
            'message' => $week === null && count($modules) > 1 ? 'No school email for this week yet.' : null,
            'footer' => 'Next buses '.$nextBuses->format('H:i'),
            'source' => $topics === [] || empty($week['email_date']) ? null : 'Email of '.CarbonImmutable::createFromTimestamp($week['email_date'], config('bus.timezone'))->format('D j M'),
        ], $this->sleepUntil($now, $nextBuses));
    }

    /**
     * Evenings, weekends and holidays: what the next school day needs if that
     * is tomorrow, otherwise when school is back.
     */
    private function outOfHours(CarbonImmutable $now, SchoolCalendar $calendar, CarbonImmutable $from): array
    {
        $next = $calendar->nextSchoolDay($from);

        if ($next === null) {
            return $this->screen($now, 'idle', 'No school', 'Add the next term dates on the website.', refresh: 3600);
        }

        $midnight = $now->startOfDay()->addDay();
        $firstBuses = $calendar->periods($next)[0]['start'] ?? null;

        if ($next->isSameDay($midnight)) {
            return $this->day($now, $next, 'Tomorrow', $firstBuses, $midnight);
        }

        return $this->screen($now, 'idle', 'No school', 'Back '.$next->format('l j F'), refresh: $this->sleepUntil($now, $midnight, 3600));
    }

    private function day(CarbonImmutable $now, CarbonImmutable $day, string $heading, ?CarbonImmutable $buses, ?CarbonImmutable $wake = null): array
    {
        $rows = $this->needs($day, new SchoolCalendar($this->store->settings(), $this->store->events()), false);

        return $this->screen($now, 'day', $heading, $day->format('l j F'), [
            'rows' => $rows,
            'message' => $rows === [] ? 'Nothing extra to bring or remember.' : null,
            'footer' => $buses === null ? null : 'First buses '.$buses->format('H:i'),
        ], $this->sleepUntil($now, $wake ?? $buses, $wake ? 3600 : null));
    }

    /**
     * What one day asks for, with an early finish first.
     *
     * @return list<array{label: string, text: string, detail: ?string, style: string}>
     */
    private function needs(CarbonImmutable $day, SchoolCalendar $calendar, bool $today): array
    {
        $label = $day->format('D j');
        $rows = [];

        foreach ($this->store->events() as $event) {
            if ($event['date'] !== $day->format('Y-m-d')) {
                continue;
            }

            $text = $event['time'] === null ? $event['title'] : $event['title'].' '.$event['time'];
            $style = $event['kind'] === 'event' ? ($today ? 'bold' : 'plain') : 'alert';
            $rows[] = ['label' => $label, 'text' => $text, 'detail' => $event['detail'], 'style' => $style];
        }

        if ($calendar->isSchoolDay($day)) {
            foreach ($this->store->weekly() as $rule) {
                if ($rule['weekday'] === strtolower($day->format('l'))) {
                    $rows[] = ['label' => $label, 'text' => $rule['title'], 'detail' => null, 'style' => $today ? 'bold' : 'plain'];
                }
            }
        }

        usort($rows, fn (array $a, array $b) => ($b['style'] === 'alert') <=> ($a['style'] === 'alert'));

        return $rows;
    }

    /**
     * The longest sleep that still wakes the reader in time for $boundary.
     */
    private function sleepUntil(CarbonImmutable $now, ?CarbonImmutable $boundary, ?int $longest = null): int
    {
        $longest ??= config('school.idle_refresh_seconds');
        // Seconds by the clock on the wall, which is what the reader counts in.
        $second = $now->secondsSinceMidnight();
        $limit = $boundary?->isSameDay($now) ? $boundary->secondsSinceMidnight() : 86400;

        foreach (self::INTERVALS as $interval) {
            if ($interval <= $longest && (intdiv($second, $interval) + 1) * $interval <= $limit) {
                return $interval;
            }
        }

        return 60;
    }

    private function screen(CarbonImmutable $now, string $mode, string $heading, string $subheading, array $overrides = [], int $refresh = 1800): array
    {
        return array_merge([
            'version' => 1,
            'mode' => $mode,
            'heading' => $heading,
            'subheading' => $subheading,
            'buses' => [],
            'rows' => [],
            'topics' => [],
            'modules' => [],
            'message' => null,
            'footer' => null,
            'source' => null,
            'updated' => $this->clock(now()->getTimestamp()),
            'generated_at' => now()->getTimestamp(),
            'refresh_seconds' => $refresh,
        ], $overrides);
    }

    private function clock(int $timestamp): string
    {
        return CarbonImmutable::createFromTimestamp($timestamp, config('bus.timezone'))->format('H:i');
    }
}
