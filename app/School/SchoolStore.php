<?php

namespace App\School;

use App\Enums\TextSize;
use App\Services\JsonFile;
use App\Services\StopList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Everything the school side remembers, in school.json on the default disk:
 * the settings, the reader's token, recent emails and what was approved. The
 * settings are read and saved with the stops, which StopList keeps.
 */
final class SchoolStore
{
    private JsonFile $json;

    public function __construct(private StopList $stops)
    {
        $this->json = new JsonFile('school.json', 'school-store');
    }

    public function rawSettings(): ?array
    {
        $settings = $this->json->read()['settings'] ?? null;

        return $settings === null ? null : ['stops' => $this->stops->all()] + $settings;
    }

    public function settings(): ?SchoolSettings
    {
        $settings = $this->rawSettings();

        return $settings === null ? null : SchoolSettings::fromArray($settings);
    }

    /**
     * Stops in the settings are added to the shared list, or change the ones
     * there. Leaving one out does not remove it, because the R1 may use it.
     */
    public function saveSettings(array $settings): void
    {
        $stops = $settings['stops'] ?? [];
        SchoolSettings::fromArray(['stops' => is_array($stops) ? $stops + $this->stops->all() : $stops] + $settings);

        // First, even with nothing to add: until the list has its own file it
        // is read from the settings this replaces.
        $this->stops->save($stops);
        $this->json->write(fn (array $data) => ['settings' => Arr::except($settings, 'stops')] + $data);
    }

    /**
     * Save some of the settings and leave the rest as they are.
     */
    public function changeSettings(array $changed): void
    {
        $this->saveSettings($changed + Arr::except($this->rawSettings() ?? SchoolSettings::blank(), 'stops'));
    }

    /**
     * Where the term dates are looked up. A page of null means the council's.
     *
     * @return array{school: ?array{urn: int, name: string, address: string, postcode: string, website: ?string}, page: ?string}
     */
    public function termSource(): array
    {
        return ($this->json->read()['term_source'] ?? []) + ['school' => null, 'page' => null];
    }

    public function saveTermSource(?array $school, ?string $page): void
    {
        $this->json->write(fn (array $data) => ['term_source' => ['school' => $school, 'page' => $page]] + $data);
    }

    public function layout(): ScreenLayout
    {
        return ScreenLayout::from($this->json->read()['layout'] ?? null);
    }

    public function saveLayout(ScreenLayout $layout): void
    {
        $this->json->write(fn (array $data) => ['layout' => $layout->modules] + $data);
    }

    public function textSize(): TextSize
    {
        return TextSize::tryFrom($this->json->read()['text_size'] ?? '') ?? TextSize::Standard;
    }

    public function saveTextSize(TextSize $size): void
    {
        $this->json->write(fn (array $data) => ['text_size' => $size->value] + $data);
    }

    public function readerToken(): string
    {
        return $this->savedReaderToken() ?? $this->regenerateReaderToken();
    }

    public function savedReaderToken(): ?string
    {
        return $this->json->read()['reader_token'] ?? null;
    }

    public function regenerateReaderToken(): string
    {
        $token = Str::random(48);
        $this->json->write(fn (array $data) => ['reader_token' => $token] + $data);

        return $token;
    }

    /**
     * @return list<array<string, mixed>> newest first
     */
    public function emails(): array
    {
        return array_reverse(array_values($this->json->read()['emails'] ?? []));
    }

    public function email(string $id): ?array
    {
        return $this->json->read()['emails'][$id] ?? null;
    }

    public function saveEmail(array $email): void
    {
        $this->json->write(function (array $data) use ($email) {
            $data['emails'][$email['id']] = $email;

            return $this->withoutOldEmails($data);
        });
    }

    /**
     * Save a new version of an email, but only while it still has this status.
     * Returns the one that is there afterwards, or the new version when it was
     * deleted.
     */
    public function replaceEmail(array $email, string $status): array
    {
        $this->json->write(function (array $data) use ($email, $status) {
            if (($data['emails'][$email['id']]['status'] ?? null) === $status) {
                $data['emails'][$email['id']] = $email;
            }

            return $data;
        });

        return $this->email($email['id']) ?? $email;
    }

    public function deleteEmail(string $id): void
    {
        $this->json->write(function (array $data) use ($id) {
            $data['sources'] = $this->sourcesIn($data);
            unset($data['emails'][$id]);

            return $data;
        });
    }

    /**
     * Only writes when there is something to delete.
     */
    public function pruneEmails(): void
    {
        $emails = $this->json->read()['emails'] ?? [];

        if (count($this->recent($emails)) < count($emails)) {
            $this->json->write($this->withoutOldEmails(...));
        }
    }

    /**
     * @return array<string, array<string, mixed>> keyed by the week's Monday
     */
    public function weeks(): array
    {
        return $this->json->read()['weeks'] ?? [];
    }

    /**
     * @return list<array{id: string, date: string, title: string, time: ?string, detail: ?string, kind: string}>
     */
    public function events(): array
    {
        return array_values($this->json->read()['events'] ?? []);
    }

    /**
     * The weekly reminders that have not reached their last day.
     *
     * @return list<array{id: string, weekday: string, title: string, time?: ?string, detail?: ?string, last_day?: ?string}>
     */
    public function weekly(): array
    {
        return array_values(array_filter($this->json->read()['weekly'] ?? [], $this->ongoing(...)));
    }

    /**
     * The weekly reminders that applied on this day, so taking one away later
     * does not change the days before.
     *
     * @return list<array{id: string, weekday: string, title: string, time?: ?string, detail?: ?string, last_day?: ?string}>
     */
    public function remindersOn(CarbonImmutable $day): array
    {
        $date = $day->format('Y-m-d');
        $rules = [...($this->json->read()['weekly'] ?? []), ...($this->json->read()['past_weekly'] ?? [])];

        return array_values(array_filter($rules, fn (array $rule) => $rule['weekday'] === strtolower($day->format('l'))
            && $date >= ($rule['from'] ?? '')
            && (! isset($rule['until']) || $date < $rule['until'])
            && (! isset($rule['last_day']) || $date <= $rule['last_day'])));
    }

    /**
     * The approved emails and the weeks each one is about. These stay when the
     * email itself is deleted.
     *
     * @return array<string, array{subject: string, sent_at: int, weeks: list<string>}> weeks by their Monday
     */
    public function sources(): array
    {
        return $this->sourcesIn($this->json->read());
    }

    /**
     * Add an approved email to what is already there. A later email changes
     * only what it mentions: an empty topic keeps the earlier one, and an event
     * replaces another only when the date and title are the same. Approving the
     * same email again first takes back what it added the last time, except that
     * its weekly reminders stay as they were on the days gone by.
     */
    public function publish(array $extraction, string $emailId): void
    {
        $this->json->write(function (array $data) use ($extraction, $emailId) {
            $email = $data['emails'][$emailId] ?? null;

            if (($email['status'] ?? null) === 'approved') {
                $data = $this->takeBack($data, $email['extraction']);
            }

            if ($extraction['week_commencing'] !== null) {
                $week = $data['weeks'][$extraction['week_commencing']] ?? [];

                foreach (WeekExtraction::TOPICS as $topic) {
                    if ($extraction[$topic] !== null) {
                        $week[$topic] = $extraction[$topic];
                    }
                }

                $data['weeks'][$extraction['week_commencing']] = ['email_date' => $email['sent_at'] ?? null] + $week;
            }

            foreach ($extraction['events'] as $event) {
                $id = $this->id($event['date'], $event['title']);
                $data['events'][$id] = ['id' => $id] + $event;
            }

            $data = $this->withWeekly($data, $extraction, $email, $emailId);

            if ($email !== null) {
                $data['emails'][$emailId]['status'] = 'approved';
                // One approved before this was kept counts as an earlier day.
                $data['emails'][$emailId] += ['approved_on' => ($email['status'] ?? null) === 'approved' ? '' : $this->today()];
                $data['emails'][$emailId]['extraction'] = $extraction;
                unset($data['sources'][$emailId]);
                $data['sources'] = $this->sourcesIn($data);
            }

            return $data;
        });
    }

    public function removeEvent(string $id): void
    {
        $this->json->write(function (array $data) use ($id) {
            unset($data['events'][$id]);

            return $data;
        });
    }

    /**
     * Stops a reminder from today. The days before keep it.
     */
    public function removeWeekly(string $id): void
    {
        $this->json->write(fn (array $data) => $this->endWeekly($data, $id));
    }

    /**
     * Put an email's weekly reminders in place. Any change to one that has been
     * on the screen starts today, and the days before keep what they had.
     */
    private function withWeekly(array $data, array $extraction, ?array $email, string $emailId): array
    {
        $today = $this->today();
        $again = ($email['status'] ?? null) === 'approved';
        // Approved for the first time today, it can still be corrected outright.
        $shown = $again && ($email['approved_on'] ?? '') < $today;
        $began = $this->began($extraction, $email);
        $before = $again ? array_map($this->withoutQuote(...), WeekExtraction::clean($email['extraction'])['weekly']) : [];
        $unchanged = [];
        $corrected = [];

        foreach ($extraction['weekly'] as $rule) {
            if ($shown && in_array($this->withoutQuote($rule), $before, true)) {
                $unchanged[] = $this->id($rule['weekday'], $rule['title']);
            }
        }

        foreach ($data['weekly'] ?? [] as $id => $rule) {
            if (($rule['email_id'] ?? null) !== $emailId || in_array((string) $id, $unchanged, true)) {
                continue;
            }

            if ($shown) {
                $data = $this->endWeekly($data, $id);
            } else {
                $corrected[$id] = $rule['from'];
                unset($data['weekly'][$id]);
            }
        }

        foreach ($extraction['weekly'] as $rule) {
            $id = $this->id($rule['weekday'], $rule['title']);
            $existing = $data['weekly'][$id] ?? null;
            $from = array_key_exists($id, $corrected) ? $corrected[$id] : ($shown ? max($today, $began) : $began);

            if ($existing !== null) {
                // Another email's: change only what this one says about it.
                $said = array_filter(Arr::only($rule, ['time', 'detail', 'last_day']), fn (?string $value) => $value !== null);
                $ongoing = $this->ongoing($existing);

                if (($existing['email_id'] ?? null) === $emailId || ($ongoing && array_intersect_key($existing, $said) == $said)) {
                    continue;
                }

                $rule = $ongoing ? $said + Arr::only($existing, ['time', 'detail', 'last_day']) + $rule : $rule;
                $from = max($today, $began);
                $data = $this->endWeekly($data, $id);
            }

            $data['weekly'][$id] = ['id' => $id, 'from' => $from, 'email_id' => $emailId] + $rule;
        }

        return $data;
    }

    private function endWeekly(array $data, string $id): array
    {
        $rule = $data['weekly'][$id] ?? null;
        unset($data['weekly'][$id]);

        if ($rule !== null && ($rule['from'] ?? '') < $this->today()) {
            $data['past_weekly'][] = ['until' => $this->today()] + $rule;
        }

        return $data;
    }

    private function ongoing(array $rule): bool
    {
        return ! isset($rule['last_day']) || $rule['last_day'] >= $this->today();
    }

    private function withoutQuote(array $rule): array
    {
        return Arr::except($rule, 'quote');
    }

    /**
     * Undo publish() for one email's topics and dates, leaving anything a later
     * email changed.
     */
    private function takeBack(array $data, array $extraction): array
    {
        $monday = $extraction['week_commencing'];

        foreach (WeekExtraction::TOPICS as $topic) {
            if ($monday !== null && $extraction[$topic] !== null && ($data['weeks'][$monday][$topic] ?? null) === $extraction[$topic]) {
                unset($data['weeks'][$monday][$topic]);
            }
        }

        if ($monday !== null && Arr::only($data['weeks'][$monday] ?? [], WeekExtraction::TOPICS) === []) {
            unset($data['weeks'][$monday]);
        }

        foreach ($extraction['events'] as $event) {
            $id = $this->id($event['date'], $event['title']);

            if (Arr::except($data['events'][$id] ?? [], 'id') === $event) {
                unset($data['events'][$id]);
            }
        }

        return $data;
    }

    /**
     * The first day a reminder is known to apply, or null when nothing says.
     */
    private function began(array $extraction, ?array $email): ?string
    {
        $dates = array_filter([$extraction['week_commencing'], $email === null ? null : $this->day($email['sent_at'])->format('Y-m-d')]);

        return $dates === [] ? null : min($dates);
    }

    /**
     * What is kept of approved emails, with any approved before this was kept.
     */
    private function sourcesIn(array $data): array
    {
        $approved = array_filter($data['emails'] ?? [], fn (array $email) => ($email['status'] ?? null) === 'approved');

        return ($data['sources'] ?? []) + array_map(fn (array $email) => [
            'subject' => $email['subject'],
            'sent_at' => $email['sent_at'],
            'weeks' => $this->weeksOf($email['extraction'], $email['sent_at']),
        ], $approved);
    }

    /**
     * The week an email describes and the weeks of its dates. One with neither
     * belongs to the week it was sent.
     *
     * @return list<string>
     */
    private function weeksOf(array $extraction, int $sentAt): array
    {
        $weeks = array_map(
            fn (string $date) => CarbonImmutable::parse($date)->startOfWeek()->format('Y-m-d'),
            array_filter([$extraction['week_commencing'], ...array_column($extraction['events'], 'date')]),
        );
        sort($weeks);

        return array_values(array_unique($weeks)) ?: [$this->day($sentAt)->startOfWeek()->format('Y-m-d')];
    }

    private function today(): string
    {
        return CarbonImmutable::now(config('bus.timezone'))->format('Y-m-d');
    }

    private function day(int $timestamp): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($timestamp, config('bus.timezone'));
    }

    private function withoutOldEmails(array $data): array
    {
        return ['sources' => $this->sourcesIn($data), 'emails' => $this->recent($data['emails'] ?? [])] + $data;
    }

    private function id(string $when, string $title): string
    {
        return substr(sha1($when.'|'.Str::slug($title)), 0, 12);
    }

    /**
     * The emails to keep: the newest ones, up to an age and a number. Those
     * nobody asked for have a lower number of their own, so they cannot push
     * out the rest.
     */
    private function recent(array $emails): array
    {
        $oldest = now()->subDays(config('school.keep_emails_days'))->getTimestamp();
        $emails = array_filter($emails, fn (array $email) => $email['received_at'] >= $oldest);
        [$ignored, $others] = Arr::partition($emails, fn (array $email) => ($email['status'] ?? null) === 'ignored');
        $kept = $this->newest($ignored, config('school.max_ignored_emails')) + $this->newest($others, config('school.max_emails'));

        return array_intersect_key($emails, $kept);
    }

    private function newest(array $emails, int $count): array
    {
        uasort($emails, fn (array $a, array $b) => $a['received_at'] <=> $b['received_at']);

        return array_slice($emails, -$count, preserve_keys: true);
    }
}
