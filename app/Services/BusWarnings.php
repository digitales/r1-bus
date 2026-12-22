<?php

namespace App\Services;

use App\Exceptions\TflUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * What TfL says is wrong at a stop or on its routes, cut down to a line each.
 *
 * TfL marks nearly every bus disruption "Special Service" and puts the facts in
 * a sentence someone typed, so the kind, the place and the stops come from its words.
 */
final class BusWarnings
{
    /** Good service, exit only, no step free access, no issues, information. */
    private const NOT_A_PROBLEM = [10, 12, 13, 18, 19];

    private const SPECIAL_SERVICE = 0;

    private const LONGEST_PLACE = 28;

    public function __construct(private TflClient $tfl) {}

    /**
     * The most important first. Nothing when TfL does not answer, because the
     * bus times matter more than these.
     *
     * @param  array{naptan_id: string, name: string, letter: ?string}  $stop
     * @param  list<string>  $routes
     * @return list<array{label: string, text: string, detail: ?string, style: string}>
     */
    public function at(array $stop, array $routes, CarbonImmutable $now): array
    {
        $routes = array_values(array_unique(array_map(strtoupper(...), $routes)));
        sort($routes);

        $closure = array_find(
            $this->remember('stop:'.$stop['naptan_id'], fn () => $this->closures($stop['naptan_id'])),
            fn (array $closure) => $this->covers($closure, $now),
        );
        $problems = $routes === [] ? [] : $this->remember('routes:'.implode(',', $routes), fn () => $this->problems($routes));
        $found = [];

        foreach ($problems as $problem) {
            if (! $this->covers($problem, $now)) {
                continue;
            }

            $what = $this->what($problem);
            $starts = $problem['planned'] ? $this->startsLater($problem['reason'], $problem['until'], $now) : null;

            // Weeks of notice would only teach people to skip the warning.
            if ($starts?->gt($now->startOfDay()->addDay())) {
                continue;
            }

            $dates = $this->dates($starts, $problem['planned'] ? $problem['until'] : null, $now);
            // A closed stop already says that no bus calls here.
            $missesStop = $closure === null && $starts === null && $this->missesStop($problem['reason'], $stop['name'], $stop['letter'] ?? null);

            // TfL often repeats one problem for each route, or for each direction.
            $key = $what.($missesStop ? '!' : '');
            $found[$key] ??= ['routes' => [], 'what' => $what, 'dates' => $dates, 'misses' => $missesStop, 'later' => $starts !== null];
            $found[$key]['routes'][] = $problem['route'];
        }

        usort($found, fn (array $a, array $b) => [$b['misses'], $a['later']] <=> [$a['misses'], $b['later']]);
        $rows = array_map($this->row(...), $found);

        if ($closure !== null) {
            array_unshift($rows, [
                'label' => 'Stop',
                'text' => 'This stop is closed',
                'detail' => ucfirst($this->dates(null, $closure['until'], $now) ?? '') ?: null,
                'style' => 'alert',
            ]);
        }

        return $rows;
    }

    private function row(array $found): array
    {
        $routes = array_values(array_unique($found['routes']));
        $one = count($routes) === 1;
        $who = match (true) {
            $one => '',
            count($routes) === 2 => implode(' and ', $routes).' ',
            default => count($routes).' routes ',
        };
        $text = $found['misses'] ? 'may miss this stop' : lcfirst($found['what']);
        $detail = $found['misses'] ? trim($found['what'].' '.$found['dates']) : ucfirst($found['dates'] ?? '');

        return [
            'label' => $one ? $routes[0] : 'Buses',
            'text' => ucfirst($who.$text),
            'detail' => $detail ?: null,
            'style' => $found['misses'] ? 'alert' : 'bold',
        ];
    }

    private function what(array $problem): string
    {
        $reason = $problem['reason'];

        $kind = match (true) {
            $problem['severity'] !== self::SPECIAL_SERVICE => ucfirst(strtolower($problem['description'])),
            preg_match('/curtail|terminat|stopping short/i', $reason) === 1 => 'Cut short',
            preg_match('/diver[ts]/i', $reason) === 1 => 'Diverted',
            $this->saysStopsAreMissed($reason) => 'Missing stops',
            default => 'Disruption',
        };

        // Such as football days, which TfL lists for the whole season.
        if (in_array($kind, ['Cut short', 'Diverted'], true) && preg_match('/\bmay be subject to\b|\bwhen there is\b/i', $reason) === 1) {
            $kind = 'May be '.lcfirst($kind);
        }

        $place = $this->place($reason);

        return $place === null ? $kind : "{$kind} at {$place}";
    }

    /**
     * Most reasons open with the road, such as "KING STREET, W6: Route 1 is".
     */
    private function place(string $reason): ?string
    {
        if (preg_match('/^(.+?)(?::| -)\s/u', $reason, $match) !== 1) {
            return null;
        }

        $place = preg_split('/,|\broutes?\b/i', $match[1])[0];
        $place = trim(preg_replace('/\s+[A-Z]{1,2}\d{1,2}[A-Z]?\s*$/', '', $place));

        if ($place === '' || mb_strlen($place) > self::LONGEST_PLACE) {
            return null;
        }

        return $place === mb_strtoupper($place) ? mb_convert_case($place, MB_CASE_TITLE) : $place;
    }

    /**
     * Whether the reason names this stop as one that is left out. The stop over
     * the road often has the same name, so a different letter rules it out.
     */
    private function missesStop(string $reason, string $name, ?string $letter): bool
    {
        if ($name === '' || ! $this->saysStopsAreMissed($reason)) {
            return false;
        }

        $pattern = '/(?<before>\b(?:towards|via|next stop|previous stop),?\s*)?["\']?(?<!\w)'.preg_quote($name, '/')
            .'(?!\w|(?-i:\s+[A-Z][a-z]))["\']?\s*(?:\((?<brackets>[^)]*)\)|["\'](?<quotes>[A-Z]{1,2})["\'])?/i';
        preg_match_all($pattern, $reason, $mentions, PREG_SET_ORDER);

        return array_any($mentions, function (array $mention) use ($letter) {
            preg_match_all('/\b[A-Z]{1,2}\b/', ($mention['brackets'] ?? '').' '.($mention['quotes'] ?? ''), $letters);

            return ($mention['before'] ?? '') === ''
                && ($letter === null || $letters[0] === [] || in_array(strtoupper($letter), $letters[0], true));
        });
    }

    private function saysStopsAreMissed(string $reason): bool
    {
        return preg_match('/\bmiss(?:ed|ing)?\b|\bnot\b[\w ]{0,12}\bserv|\bunable to serve\b|\bno service\b/i', $reason) === 1
            && preg_match('/\bno stops will be missed\b/i', $reason) !== 1;
    }

    /**
     * TfL lists planned work days before it begins and only says so in words.
     * The first date counts, as later ones can belong to a second stage.
     */
    private function startsLater(string $reason, ?int $until, CarbonImmutable $now): ?CarbonImmutable
    {
        $day = '(?:(?:Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day\s+)?(\d{1,2})\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*';

        if (preg_match("/{$day}/i", $reason, $first, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $before = substr($reason, 0, $first[0][1]);

        if (preg_match('/\b(?:from|on)\s+(?:\d{1,2}:\d{2}\s+)?(?:on\s+)?$/i', $before) !== 1 || preg_match('/\buntil\b[\w: ]*$/i', $before) === 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::parse("{$first[1][0]} {$first[2][0]} {$now->year}", $now->timezone);
        } catch (Throwable) {
            return null;
        }

        // No year is given, so take the one that puts it closest.
        $date = match (true) {
            $date->lt($now->subMonths(6)) => $date->addYear(),
            $date->gt($now->addMonths(6)) => $date->subYear(),
            default => $date,
        };

        return $date->gt($now) && ($until === null || $date->getTimestamp() <= $until) ? $date : null;
    }

    private function dates(?CarbonImmutable $from, ?int $until, CarbonImmutable $now): ?string
    {
        $end = $until === null ? null : CarbonImmutable::createFromTimestamp($until, $now->timezone);

        if ($from !== null && $end?->isSameDay($from)) {
            return 'on '.$from->format('D j M');
        }

        return implode(' ', array_filter([
            $from === null ? null : 'from '.$from->format('D j M'),
            match (true) {
                $end === null => null,
                $end->isSameDay($now) => 'until '.$end->format('H:i').' today',
                $end->year !== $now->year && $end->gt($now->addMonths(6)) => 'until '.$end->format('j M Y'),
                default => 'until '.$end->format('D j M'),
            },
        ])) ?: null;
    }

    private function covers(array $entry, CarbonImmutable $now): bool
    {
        $at = $now->getTimestamp();

        return ($entry['from'] === null || $entry['from'] <= $at) && ($entry['until'] === null || $entry['until'] > $at);
    }

    /**
     * @return list<array{from: ?int, until: ?int}>
     */
    private function closures(string $naptanId): array
    {
        $closures = array_filter($this->tfl->stopDisruptions($naptanId), fn (mixed $entry) => is_array($entry) && ($entry['type'] ?? null) === 'Closure');

        return array_values(array_map($this->period(...), $closures));
    }

    /**
     * @param  list<string>  $routes
     * @return list<array{route: string, severity: int, description: string, reason: string, planned: bool, from: ?int, until: ?int}>
     */
    private function problems(array $routes): array
    {
        $problems = [];

        foreach ($this->tfl->lineStatuses($routes) as $line) {
            foreach ($line['lineStatuses'] ?? [] as $status) {
                $severity = $status['statusSeverity'] ?? null;
                $category = $status['disruption']['category'] ?? null;

                // Advice, such as which bus has a step free change.
                if (! is_int($severity) || in_array($severity, self::NOT_A_PROBLEM, true) || $category === 'Information') {
                    continue;
                }

                $problem = [
                    'route' => strtoupper((string) ($line['name'] ?? '')),
                    'severity' => $severity,
                    'description' => (string) ($status['statusSeverityDescription'] ?? 'Disruption'),
                    'reason' => Str::squish(strtr((string) ($status['reason'] ?? ''), ['‘' => "'", '’' => "'", '“' => '"', '”' => '"'])),
                    // The end of anything else is a guess that TfL keeps moving.
                    'planned' => $category === 'PlannedWork',
                ];

                // TfL's own isNow is false for planned work that has begun.
                foreach (($status['validityPeriods'] ?? []) ?: [[]] as $period) {
                    $problems[] = $problem + $this->period($period);
                }
            }
        }

        return $problems;
    }

    /**
     * @return array{from: ?int, until: ?int}
     */
    private function period(array $entry): array
    {
        $timestamp = function (?string $time): ?int {
            try {
                return $time === null ? null : CarbonImmutable::parse($time)->getTimestamp();
            } catch (Throwable) {
                return null;
            }
        };

        return ['from' => $timestamp($entry['fromDate'] ?? null), 'until' => $timestamp($entry['toDate'] ?? null)];
    }

    private function remember(string $key, callable $fetch): array
    {
        $fresh = Cache::get("warnings:fresh:{$key}");

        if ($fresh !== null) {
            return $fresh;
        }

        try {
            $entries = $fetch();
            Cache::put("warnings:last-good:{$key}", $entries, now()->addMinutes(config('bus.warnings_stale_minutes')));
        } catch (TflUnavailable) {
            // Kept like an answer, so a slow TfL does not hold up every refresh.
            $entries = Cache::get("warnings:last-good:{$key}", []);
        }

        Cache::put("warnings:fresh:{$key}", $entries, config('bus.warnings_cache_seconds'));

        return $entries;
    }
}
