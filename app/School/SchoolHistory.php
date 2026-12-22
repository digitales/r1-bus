<?php

namespace App\School;

use Carbon\CarbonImmutable;

/**
 * What was approved for any week, past or to come, a day at a time.
 */
final readonly class SchoolHistory
{
    public function __construct(private SchoolStore $store, private ReminderStore $own) {}

    /**
     * Every week something is known about, newest first.
     *
     * @return list<array{monday: CarbonImmutable, topics: list<string>, dates: int, emails: int}>
     */
    public function weeks(): array
    {
        $dates = array_count_values(array_map(fn (array $event) => $this->monday($event['date'])->format('Y-m-d'), $this->store->events()));
        $emails = array_count_values(array_merge(...array_values(array_column($this->store->sources(), 'weeks'))));
        $weeks = $this->store->weeks();
        $mondays = array_keys($weeks + $dates + $emails);
        rsort($mondays);

        return array_map(fn (string $monday) => [
            'monday' => $this->monday($monday),
            'topics' => array_column($this->topics($weeks[$monday] ?? []), 'text'),
            'dates' => $dates[$monday] ?? 0,
            'emails' => $emails[$monday] ?? 0,
        ], $mondays);
    }

    /**
     * @return array{
     *     topics: list<array{label: string, text: string, detail: ?string}>,
     *     days: list<array{date: CarbonImmutable, school: bool, items: list<array{title: string, time: ?string, detail: ?string, kind: string}>}>,
     *     emails: list<array{subject: string, sent: CarbonImmutable, text: ?string}>
     * }
     */
    public function week(CarbonImmutable $monday): array
    {
        $key = $monday->format('Y-m-d');
        $settings = $this->store->settings();
        $calendar = $settings === null ? null : new SchoolCalendar($settings, $this->store->events());
        $emails = array_filter($this->store->sources(), fn (array $source) => in_array($key, $source['weeks'], true));
        uasort($emails, fn (array $a, array $b) => $a['sent_at'] <=> $b['sent_at']);

        return [
            'topics' => $this->topics($this->store->weeks()[$key] ?? []),
            'days' => array_map(fn (int $day) => $this->day($monday->addDays($day), $calendar), range(0, 4)),
            'emails' => array_values(array_map(fn (string $id, array $source) => [
                'subject' => $source['subject'],
                'sent' => CarbonImmutable::createFromTimestamp($source['sent_at'], config('bus.timezone')),
                'text' => $this->store->email($id)['text'] ?? null,
            ], array_map(strval(...), array_keys($emails)), $emails)),
        ];
    }

    private function day(CarbonImmutable $day, ?SchoolCalendar $calendar): array
    {
        $school = $calendar?->isSchoolDay($day) ?? false;
        $events = array_filter($this->store->events(), fn (array $event) => $event['date'] === $day->format('Y-m-d'));
        $reminders = $school ? $this->store->remindersOn($day) : [];

        return [
            'date' => $day,
            'school' => $school,
            'items' => [
                ...array_map(fn (array $event) => ['title' => $event['title'], 'time' => $event['time'], 'detail' => $event['detail'], 'kind' => $event['kind']], array_values($events)),
                ...array_map(fn (array $own) => ['title' => $own['title'], 'time' => $own['time'], 'detail' => null, 'kind' => 'own'], $this->own->on($day, $school)),
                ...array_map(fn (array $rule) => ['title' => $rule['title'], 'time' => $rule['time'] ?? null, 'detail' => $rule['detail'] ?? null, 'kind' => 'weekly'], $reminders),
            ],
        ];
    }

    private function topics(array $week): array
    {
        $topics = [];

        foreach (WeekExtraction::TOPICS as $topic) {
            if (isset($week[$topic])) {
                $topics[] = ['label' => ScreenLayout::MODULES[$topic], 'text' => $week[$topic]['text'], 'detail' => $week[$topic]['detail']];
            }
        }

        return $topics;
    }

    private function monday(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('bus.timezone'))->startOfWeek();
    }
}
