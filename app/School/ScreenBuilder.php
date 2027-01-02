<?php

namespace App\School;

use App\Enums\ReaderView;
use App\Exceptions\TflUnavailable;
use App\Exceptions\TrainsUnavailable;
use App\Services\ArrivalsService;
use App\Services\BusWarnings;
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

    /** How far the dashboard looks for days with something on, and how many it shows. */
    private const DAYS_AHEAD = 14;

    private const DAYS_SHOWN = 5;

    public function __construct(private SchoolStore $store, private ArrivalsService $arrivals, private TrainStore $journeys, private DeparturesService $departures, private BusWarnings $warnings, private ReminderStore $reminders, private MorningWeather $weather) {}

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
        $weeks = $this->store->weeks();
        $events = array_column($this->store->events(), 'date');
        // As far back as anything is known, even from before the saved terms.
        $known = [...array_keys($weeks), ...$events, ...$this->reminders->dates()];
        // Asked of every day in between, so it reads as little as it can.
        $hasSomething = fn (CarbonImmutable $other) => in_array($other->format('Y-m-d'), $events, true)
            || $this->wasSchoolDay($other, $today, $calendar, $weeks)
            || $this->reminders->on($other, false) !== [];

        return $screen + ['day' => $day->format('Y-m-d')]
            + array_map(fn (?CarbonImmutable $other) => $other?->format('Y-m-d'), $calendar->neighbours($day, $today, $known, $hasSomething));
    }

    /**
     * The block of the timeline this time is in, if any.
     */
    public function blockAt(CarbonImmutable $now): ?array
    {
        $settings = $this->store->settings();

        return $settings === null ? null : (new SchoolCalendar($settings, $this->store->events()))->plan($now->startOfDay())->blockAt($now);
    }

    /**
     * Today, then the next days with school or anything on, for the dashboard.
     *
     * @return list<array{date: CarbonImmutable, name: string, school: bool, starts: ?string, rows: list<array>, weather: ?array, topics: list<array>}>
     */
    public function ahead(CarbonInterface $now): array
    {
        $now = CarbonImmutable::instance($now)->setTimezone(config('bus.timezone'));
        $today = $now->startOfDay();
        // Reminders and trips are worth showing before there are any term dates.
        $settings = $this->store->settings() ?? SchoolSettings::fromArray(SchoolSettings::blank());
        $calendar = new SchoolCalendar($settings, $this->store->events());
        $candidates = array_map($today->addDays(...), range(0, self::DAYS_AHEAD));

        // After a long holiday, the day school starts again.
        if (($next = $calendar->nextSchoolDay($today)) !== null && $next->gt(end($candidates))) {
            $candidates[] = $next;
        }

        $days = [];
        $weeks = [];

        foreach ($candidates as $day) {
            $school = $calendar->isSchoolDay($day);
            $rows = $this->needs($day, $calendar, $day->isSameDay($today));

            if (! $school && $rows === [] && ! $day->isSameDay($today)) {
                continue;
            }

            $plan = $calendar->plan($day);
            $weather = $day->isSameDay($today) && $school ? $this->weather->row($now, $plan, $settings->stops) : null;
            $week = $day->startOfWeek()->format('Y-m-d');
            // The week's book and the rest once, on the first school day of it.
            $topics = $school && ! isset($weeks[$week]) ? $this->topics($day) : [];
            $weeks += $school ? [$week => true] : [];

            $days[] = [
                'date' => $day,
                'name' => match ((int) $today->diffInDays($day)) {
                    0 => 'Today',
                    1 => 'Tomorrow',
                    default => $day->format('l'),
                },
                'school' => $school,
                'starts' => $this->travelStarts('First', $plan->firstTravel()),
                'rows' => $rows,
                'weather' => $weather,
                'topics' => $topics,
            ];

            if (count($days) === self::DAYS_SHOWN) {
                break;
            }
        }

        return $days;
    }

    /**
     * A weekday from before the saved terms, in a week the school wrote about.
     * Only for looking back: the live screen goes by the saved terms alone.
     */
    private function wasSchoolDay(CarbonImmutable $day, CarbonImmutable $today, SchoolCalendar $calendar, array $weeks): bool
    {
        return $day->lt($today) && $calendar->isBeforeTerms($day) && ! $calendar->isClosed($day)
            && isset($weeks[$day->startOfWeek()->format('Y-m-d')]);
    }

    private function anotherDay(CarbonImmutable $today, CarbonImmutable $day, SchoolCalendar $calendar): array
    {
        $school = $calendar->isSchoolDay($day) || $this->wasSchoolDay($day, $today, $calendar, $this->store->weeks());
        $rows = $this->needs($day, $calendar, false, schoolDay: $school);
        $heading = match ((int) $today->diffInDays($day)) {
            1 => 'Tomorrow',
            -1 => 'Yesterday',
            default => $day->format('l'),
        };

        return $this->screen($today, 'day', $heading, $day->format(($heading === $day->format('l') ? 'j F' : 'l j F').($day->year === $today->year ? '' : ' Y')), [
            'rows' => $rows,
            'topics' => $school ? $this->topics($day) : [],
            'modules' => $this->store->layout()->shown(),
            'message' => match (true) {
                // Nothing says whether there was school, so neither does this.
                ! $school && $rows !== [] && $calendar->isBeforeTerms($day) && ! $calendar->isClosed($day) => null,
                ! $school => 'No school.',
                $rows === [] => 'Nothing extra to bring or remember.',
                default => null,
            },
            'source' => $this->travelStarts('First', $calendar->plan($day)->firstTravel()),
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

        // With TfL struggling, asking for more could cost the reader the times it has.
        $warnings = $result['stale'] ? [] : array_slice(
            $this->warnings->at($stop, $stop['routes'] ?: array_column($result['arrivals'], 'route'), $now), 0, config('school.max_bus_warnings'),
        );
        $buses = array_slice($result['arrivals'], 0, config('school.max_buses') - count($warnings));

        return $this->screen($now, 'buses', $stop['heading'], $place, [
            'buses' => array_map(fn (array $bus) => [
                'route' => $bus['route'],
                'destination' => $bus['destination'],
                'due_at' => $bus['expected_at'],
                'minutes' => max(0, intdiv($bus['expected_at'] - now()->getTimestamp(), 60)),
            ], $buses),
            'rows' => $warnings,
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

        for ($day = $now->startOfDay(); $day->lte($monday->addDays(6)); $day = $day->addDay()) {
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
     * Evenings, weekends and holidays. After a school day with another tomorrow
     * it is what tomorrow needs. Otherwise it is the next school day and the rest
     * of its week, so there is something to plan from. Anything on today or
     * tomorrow comes first, even when there is no school.
     */
    private function outOfHours(CarbonImmutable $now, SchoolCalendar $calendar, CarbonImmutable $from, ?CarbonImmutable $change = null, ?int $longest = null): array
    {
        $next = $calendar->nextSchoolDay($from);
        $midnight = $now->startOfDay()->addDay();
        $refresh = $this->sleepUntil($now, $change ?? $midnight, $longest ?? 3600);
        $schoolTomorrow = $next?->isSameDay($midnight) ?? false;
        $extra = $this->daysOff($now, $calendar, $next, $schoolTomorrow);

        if ($next === null) {
            return $extra === null
                ? $this->screen($now, 'idle', 'No school', 'Add the next term dates on the website.', refresh: $refresh)
                : $this->screen($now, 'day', $extra['heading'], $extra['subheading'], ['rows' => $extra['rows'], 'message' => $extra['message']], $refresh);
        }

        $footer = $this->travelStarts('First', $calendar->plan($next)->firstTravel());
        $wholeWeek = ! $schoolTomorrow || ! $calendar->isSchoolDay($now);

        if ($extra === null && ! $wholeWeek) {
            return $this->day($now, $next, 'Tomorrow', $footer, $refresh);
        }

        $week = $wholeWeek ? $this->restOfWeek($next, $calendar) : [];
        $topics = $wholeWeek ? $this->topics($next) : [];
        $modules = $wholeWeek ? $this->store->layout()->shown() : [];

        if ($extra !== null) {
            // Tomorrow's are in both when there is school tomorrow.
            $rows = [...$extra['rows'], ...array_filter($week, fn (array $row) => ! in_array($row, $extra['rows'], true))];

            return $this->screen($now, 'day', $extra['heading'], $extra['subheading'], [
                'rows' => $rows,
                'topics' => $topics,
                'modules' => $modules,
                'message' => $extra['message'],
                'footer' => $footer,
            ], $refresh);
        }

        if ($schoolTomorrow) {
            return $this->screen($now, 'day', 'Tomorrow', $next->format('l j F'), [
                'rows' => $week,
                'topics' => $topics,
                'modules' => $modules,
                'message' => $week === [] ? 'Nothing extra to bring or remember.' : null,
                'footer' => $footer,
            ], $refresh);
        }

        if ($week === [] && $topics === []) {
            $known = isset($this->store->weeks()[$next->startOfWeek()->format('Y-m-d')]) || count($modules) <= 1;

            return $this->screen($now, 'idle', 'No school', 'Back '.$next->format('l j F'), [
                'message' => $known ? 'Nothing extra to bring or remember.' : 'No school email for that week yet. It shows here once one is approved.',
                'footer' => $footer,
            ], $refresh);
        }

        return $this->screen($now, 'day', 'Back '.$next->format('l'), $next->format('j F'), [
            'rows' => $week,
            'topics' => $topics,
            'modules' => $modules,
            'message' => 'No school until then.',
            'footer' => $footer,
        ], $refresh);
    }

    /**
     * What $day and the days after it in the same week need.
     */
    private function restOfWeek(CarbonImmutable $day, SchoolCalendar $calendar): array
    {
        $rows = [];

        for ($end = $day->endOfWeek(); $day->lte($end); $day = $day->addDay()) {
            array_push($rows, ...$this->needs($day, $calendar, false));
        }

        return $rows;
    }

    /**
     * What is on today or tomorrow that the usual out of hours screens leave
     * out, or null when they say it all. After school that is only what is still
     * to come today. A closure is not something to remember.
     *
     * @return array{heading: string, subheading: string, rows: list<array>, message: ?string}|null
     */
    private function daysOff(CarbonImmutable $now, SchoolCalendar $calendar, ?CarbonImmutable $next, bool $schoolTomorrow): ?array
    {
        $tomorrow = $now->startOfDay()->addDay();
        $schoolToday = $calendar->isSchoolDay($now);
        $notClosures = fn (array $rows) => array_values(array_filter($rows, fn (array $row) => $row['style'] !== 'alert'));
        $today = $notClosures($this->needs($now, $calendar, true, $schoolToday ? $now->format('H:i') : null));
        $coming = $this->needs($tomorrow, $calendar, false);
        $coming = $schoolTomorrow ? $coming : $notClosures($coming);

        if ($today === [] && ($schoolTomorrow || $coming === [])) {
            return null;
        }

        [$heading, $subheading] = match (true) {
            $today === [] => ['Tomorrow', $tomorrow->format('l j F')],
            $coming === [] && ! $schoolTomorrow => ['Today', $now->format('l j F')],
            default => ['Today and tomorrow', $now->format('D j M')],
        };

        return [
            'heading' => $heading,
            'subheading' => $subheading,
            'rows' => [...$today, ...$coming],
            'message' => match (true) {
                $schoolTomorrow => null,
                $next === null => 'No school. Add the next term dates on the website.',
                default => ($schoolToday ? 'No school tomorrow.' : 'No school.').' Back '.$next->format('l j F').'.',
            },
        ];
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
     * @param  ?string  $after  a time, to leave out what is before it and what has no time
     * @param  ?bool  $schoolDay  when left out, the calendar decides
     * @return list<array{label: string, text: string, detail: ?string, style: string}>
     */
    private function needs(CarbonImmutable $day, SchoolCalendar $calendar, bool $today, ?string $after = null, ?bool $schoolDay = null): array
    {
        $label = $day->format('D j');
        $schoolDay ??= $calendar->isSchoolDay($day);
        $reminders = array_map(fn (array $reminder) => $reminder + ['kind' => 'event', 'detail' => null], $this->reminders->on($day, $schoolDay));
        $weekly = array_map(fn (array $rule) => ['kind' => 'event'] + $rule + ['time' => null, 'detail' => null], $schoolDay ? $this->store->remindersOn($day) : []);
        $rows = [];

        foreach ([...$this->store->events(), ...$reminders, ...$weekly] as $event) {
            if (($event['date'] ?? $day->format('Y-m-d')) !== $day->format('Y-m-d') || ($after !== null && $event['time'] <= $after)) {
                continue;
            }

            $text = $event['time'] === null ? $event['title'] : $event['title'].' '.$event['time'];
            $style = $event['kind'] === 'event' ? ($today ? 'bold' : 'plain') : 'alert';
            $rows[] = ['label' => $label, 'text' => $text, 'detail' => $event['detail'], 'style' => $style];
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
            'text_size' => $this->store->textSize()->value,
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
