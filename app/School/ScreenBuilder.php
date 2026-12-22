<?php

namespace App\School;

use App\Enums\ReaderView;
use App\Exceptions\TflUnavailable;
use App\Exceptions\TrainsUnavailable;
use App\Services\ArrivalsService;
use App\Trains\DeparturesService;
use App\Trains\Train;
use App\Trains\TrainStore;
use App\Weather\MorningWeather;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Decides what the reader shows now. The reader only draws it.
 */
final class ScreenBuilder
{
    /** Wakes the reader can keep to: it wakes on whole multiples of these in local time. */
    private const INTERVALS = [3600, 1800, 1200, 900, 600, 300, 60];

    private const EARLY_SECONDS = 60;

    public function __construct(private SchoolStore $store, private ArrivalsService $arrivals, private TrainStore $journeys, private DeparturesService $departures, private MorningWeather $weather) {}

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

        $plan = $calendar->plan($today);
        $block = $plan->blockAt($now);
        $change = $plan->nextChange($now);
        $longest = isset($block['check_minutes']) ? $block['check_minutes'] * 60 : null;
        $view = $plan->viewAt($now);

        if ($view === ReaderView::Tomorrow) {
            return $this->outOfHours($now, $calendar, $today->addDay(), $change, $longest);
        }

        $refresh = match (true) {
            $view === ReaderView::Buses && $longest === null => config('school.bus_refresh_seconds'),
            $view === ReaderView::Trains => $this->sleepUntil($now, $change, $longest ?? config('trains.reader_refresh_seconds')),
            default => $this->sleepUntil($now, $change, $longest),
        };

        return match ($view) {
            ReaderView::Buses => $this->buses($now, $settings->stops[$block['stop']], $refresh),
            ReaderView::Trains => $this->trains($now, $block['journey'], $refresh),
            ReaderView::Today => $this->day($now, $today, 'Today', $this->travelFooter($plan, $now), $refresh, $this->weather->row($now, $plan, $settings->stops)),
            ReaderView::Week => $this->week($now, $settings, $this->travelFooter($plan, $now), $refresh),
        };
    }

    /**
     * One day for someone paging through them, and the days either side. Today
     * is the live screen.
     */
    public function onDay(CarbonInterface $now, ?CarbonInterface $day = null): array
    {
        $today = CarbonImmutable::instance($now)->setTimezone(config('bus.timezone'))->startOfDay();
        $day = $day === null ? $today : CarbonImmutable::parse($day->format('Y-m-d'), config('bus.timezone'));
        $settings = $this->store->settings();

        if ($settings === null || $settings->terms === []) {
            return $this->at($now) + ['day' => $today->format('Y-m-d'), 'previous' => null, 'next' => null];
        }

        $calendar = new SchoolCalendar($settings, $this->store->events());
        $screen = $day->isSameDay($today) ? $this->at($now) : $this->anotherDay($today, $day, $calendar);

        return $screen + ['day' => $day->format('Y-m-d')]
            + array_map(fn (?CarbonImmutable $other) => $other?->format('Y-m-d'), $calendar->neighbours($day, $today));
    }

    private function anotherDay(CarbonImmutable $today, CarbonImmutable $day, SchoolCalendar $calendar): array
    {
        $school = $calendar->isSchoolDay($day);
        $rows = $this->needs($day, $calendar, false);
        $heading = match ((int) $today->diffInDays($day)) {
            1 => 'Tomorrow',
            -1 => 'Yesterday',
            default => $day->format('l'),
        };

        return $this->screen($today, 'day', $heading, $day->format($heading === $day->format('l') ? 'j F' : 'l j F'), [
            'rows' => $rows,
            'topics' => $school ? $this->topics($day) : [],
            'modules' => $this->store->layout()->shown(),
            'message' => match (true) {
                ! $school => 'No school.',
                $rows === [] => 'Nothing extra to bring or remember.',
                default => null,
            },
            'source' => $school ? $this->travelStarts('First', $calendar->plan($day)->firstTravel()) : null,
        ]);
    }

    private function travelFooter(DayPlan $plan, CarbonImmutable $now): ?string
    {
        $next = $plan->nextTravel($now);
        $first = $next === $plan->firstTravel() && $plan->viewAt($now) === ReaderView::Today;

        return $this->travelStarts($first ? 'First' : 'Next', $next);
    }

    private function travelStarts(string $which, ?array $block): ?string
    {
        return $block === null ? null : $which.' '.strtolower($block['view']->label()).' '.$block['start']->format('H:i');
    }

    private function buses(CarbonImmutable $now, array $stop, int $refresh): array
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
        ], $refresh);
    }

    private function trains(CarbonImmutable $now, string $id, int $refresh): array
    {
        $journey = $this->journeys->journey($id);

        if ($journey === null) {
            return $this->screen($now, 'trains', 'Trains', '', [
                'message' => 'This journey was removed. Pick another on the timeline.',
            ], $refresh);
        }

        $from = 'From '.$journey->from->name;

        try {
            $departures = $this->departures->next($journey);
        } catch (TrainsUnavailable $exception) {
            return $this->screen($now, 'trains', $journey->heading(), $from, ['message' => $exception->getMessage()], $refresh);
        }

        $trains = array_map(fn (Train $train) => [
            'time' => $this->clock($train->scheduledAt),
            'status' => $train->status() === 'Late' ? 'Expected '.$this->clock($train->expectedAt) : $train->status(),
            'on_time' => $train->status() === 'On time',
            'cancelled' => $train->cancelled,
            'detail' => ucfirst(implode(', ', array_filter([
                $train->platform === null ? null : 'Platform '.$train->platform,
                $train->arrivesAt === null ? null : 'arrives '.$this->clock($train->arrivesAt),
            ]))),
            'destination' => $train->destination,
        ], array_slice($departures->trains, 0, config('trains.max_on_reader')));

        return $this->screen($now, 'trains', $journey->heading(), $from, [
            'trains' => $trains,
            // The same in words, for a reader that has no picture to show.
            'rows' => array_map(fn (array $train) => [
                'label' => $train['time'],
                'text' => $train['status'],
                'detail' => $train['detail'] === '' ? null : $train['detail'],
                'style' => $train['on_time'] ? 'plain' : 'bold',
            ], $trains),
            'message' => $trains === [] ? 'No direct trains in the next '.(config('trains.look_ahead_minutes') / 60).' hours.' : null,
            'updated' => $departures->fetchedAt->format('H:i'),
            'footer' => $departures->stale ? 'Old times, no answer' : null,
            'source' => 'Powered by National Rail',
        ], $refresh);
    }

    private function week(CarbonImmutable $now, SchoolSettings $settings, ?string $footer, int $refresh): array
    {
        $monday = $now->startOfWeek();
        $week = $this->store->weeks()[$monday->format('Y-m-d')] ?? null;
        $calendar = new SchoolCalendar($settings, $this->store->events());

        $rows = [];

        for ($day = $now->startOfDay(); $day->lte($monday->addDays(4)); $day = $day->addDay()) {
            array_push($rows, ...$this->needs($day, $calendar, $day->isSameDay($now)));
        }

        $topics = $this->topics($now);
        $modules = $this->store->layout()->shown();

        return $this->screen($now, 'week', 'Week of '.$monday->format('j F'), $settings->class, [
            'rows' => $rows,
            'topics' => $topics,
            'modules' => $modules,
            'message' => $week === null && count($modules) > 1 ? 'No school email for this week yet.' : null,
            'footer' => $footer,
            'source' => $topics === [] || empty($week['email_date']) ? null : 'Email of '.CarbonImmutable::createFromTimestamp($week['email_date'], config('bus.timezone'))->format('D j M'),
        ], $refresh);
    }

    /**
     * The book, phonics and maths of the week $day is in, in the chosen order.
     *
     * @return list<array{key: string, label: string, text: string, detail: ?string}>
     */
    private function topics(CarbonImmutable $day): array
    {
        $week = $this->store->weeks()[$day->startOfWeek()->format('Y-m-d')] ?? [];
        $topics = [];

        foreach (array_column($this->store->layout()->shown(), 'id') as $key) {
            if (isset($week[$key])) {
                $topics[] = ['key' => $key, 'label' => ScreenLayout::MODULES[$key], 'text' => $week[$key]['text'], 'detail' => $week[$key]['detail']];
            }
        }

        return $topics;
    }

    /**
     * Evenings, weekends and holidays: what the next school day needs if that
     * is tomorrow, otherwise when school is back.
     */
    private function outOfHours(CarbonImmutable $now, SchoolCalendar $calendar, CarbonImmutable $from, ?CarbonImmutable $change = null, ?int $longest = null): array
    {
        $next = $calendar->nextSchoolDay($from);
        $midnight = $now->startOfDay()->addDay();
        $refresh = $this->sleepUntil($now, $change ?? $midnight, $longest ?? 3600);

        if ($next === null) {
            return $this->screen($now, 'idle', 'No school', 'Add the next term dates on the website.', refresh: $refresh);
        }

        if ($next->isSameDay($midnight)) {
            return $this->day($now, $next, 'Tomorrow', $this->travelStarts('First', $calendar->plan($next)->firstTravel()), $refresh);
        }

        return $this->screen($now, 'idle', 'No school', 'Back '.$next->format('l j F'), refresh: $refresh);
    }

    private function day(CarbonImmutable $now, CarbonImmutable $day, string $heading, ?string $footer, int $refresh, ?array $weather = null): array
    {
        $needs = $this->needs($day, new SchoolCalendar($this->store->settings(), $this->store->events()), false);
        // Straight after an early finish or closure, so a full screen leaves something else out.
        $alerts = array_filter($needs, fn (array $row) => $row['style'] === 'alert');
        $nothing = $needs === [] ? 'Nothing extra to bring or remember.' : null;

        if ($weather !== null && $weather['style'] === 'plain') {
            $weather['detail'] = $nothing;
        }

        $rows = $weather === null ? $needs : [...$alerts, $weather, ...array_slice($needs, count($alerts))];

        return $this->screen($now, 'day', $heading, $day->format('l j F'), [
            'rows' => $rows,
            'message' => $weather === null ? $nothing : null,
            'footer' => $footer,
            'source' => $weather === null ? null : MorningWeather::CREDIT,
        ], $refresh);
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
            foreach ($this->store->remindersOn($day) as $rule) {
                $rows[] = ['label' => $label, 'text' => $rule['title'], 'detail' => null, 'style' => $today ? 'bold' : 'plain'];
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
            'trains' => [],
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
