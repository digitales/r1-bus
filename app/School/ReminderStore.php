<?php

namespace App\School;

use App\Services\JsonFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Reminders typed in by hand, in one JSON file on the default disk. Apart from
 * the school's, so approving or replacing an email never touches them and the
 * model that reads the emails never sees them.
 *
 * @phpstan-type Reminder array{id: string, title: string, time: ?string, date: ?string, weekday: ?string, school_days: bool, last_day?: ?string, from?: string, until?: string}
 */
final class ReminderStore
{
    public const WEEKDAYS = [...WeekExtraction::WEEKDAYS, 'saturday', 'sunday'];

    private JsonFile $json;

    public function __construct()
    {
        $this->json = new JsonFile('reminders.json', 'reminder-store');
    }

    /**
     * Those still to come: weekly ones and dates from today on, soonest first.
     *
     * @return list<Reminder>
     */
    public function current(): array
    {
        $today = $this->today();
        $current = array_filter($this->all(), fn (array $reminder) => $reminder['date'] === null
            ? ! isset($reminder['until']) && $today <= ($reminder['last_day'] ?? $today)
            : $reminder['date'] >= $today);
        usort($current, fn (array $a, array $b) => $this->order($a) <=> $this->order($b));

        return $current;
    }

    public function find(string $id): ?array
    {
        return array_column($this->current(), null, 'id')[$id] ?? null;
    }

    /**
     * What applies on this day, in the order of the clock. Those without a time
     * come first.
     *
     * @return list<Reminder>
     */
    public function on(CarbonImmutable $day, bool $schoolDay): array
    {
        $date = $day->format('Y-m-d');
        $weekday = strtolower($day->format('l'));

        $found = array_filter($this->all(), fn (array $reminder) => $reminder['date'] === null
            ? $reminder['weekday'] === $weekday
                && ($schoolDay || ! $reminder['school_days'])
                && $date >= $reminder['from']
                && (! isset($reminder['until']) || $date < $reminder['until'])
                && $date <= ($reminder['last_day'] ?? $date)
            : $reminder['date'] === $date);
        usort($found, fn (array $a, array $b) => $a['time'] <=> $b['time']);

        return $found;
    }

    /**
     * The days one-off reminders are for and weekly ones began.
     *
     * @return list<string>
     */
    public function dates(): array
    {
        return array_map(fn (array $reminder) => $reminder['date'] ?? $reminder['from'], $this->all());
    }

    /**
     * Exactly one of $date and $weekday is given. A weekly one can have a last day.
     * With an id, this replaces that reminder from today on.
     */
    public function save(string $title, ?string $time, ?string $date, ?string $weekday, bool $schoolDays, ?string $id = null, ?string $lastDay = null): void
    {
        $added = [
            'id' => Str::lower(Str::random(12)),
            'title' => $title,
            'time' => $time,
            'date' => $date,
            'weekday' => $weekday,
            // There is no school at the weekend, so there it would never show.
            'school_days' => $schoolDays && in_array($weekday, WeekExtraction::WEEKDAYS, true),
        ] + ($weekday === null ? [] : ['from' => $this->today(), 'last_day' => $lastDay]);

        $this->json->write(fn (array $data) => ['reminders' => [...$this->without($data['reminders'] ?? [], $id), $added]] + $data);
    }

    public function remove(string $id): void
    {
        $this->json->write(fn (array $data) => ['reminders' => $this->without($data['reminders'] ?? [], $id)] + $data);
    }

    /**
     * A weekly one that has already applied stops from today, so the days before
     * keep it.
     */
    private function without(array $reminders, ?string $id): array
    {
        $today = $this->today();
        $kept = [];

        foreach ($reminders as $reminder) {
            if ($reminder['id'] !== $id) {
                $kept[] = $reminder;
            } elseif ($reminder['date'] === null && $reminder['from'] < $today) {
                $kept[] = ['until' => $reminder['until'] ?? $today] + $reminder;
            }
        }

        return $kept;
    }

    private function all(): array
    {
        return $this->json->read()['reminders'] ?? [];
    }

    private function order(array $reminder): array
    {
        return [$reminder['date'] === null, $reminder['date'] ?? array_search($reminder['weekday'], self::WEEKDAYS, true), $reminder['time'] ?? ''];
    }

    private function today(): string
    {
        return CarbonImmutable::now(config('bus.timezone'))->format('Y-m-d');
    }
}
