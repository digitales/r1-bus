<?php

namespace App\School;

use App\Services\JsonFile;
use App\Services\StopList;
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

    public function readerToken(): string
    {
        return $this->json->read()['reader_token'] ?? $this->regenerateReaderToken();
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
            $data['emails'] = $this->recent($data['emails']);

            return $data;
        });
    }

    public function deleteEmail(string $id): void
    {
        $this->json->write(function (array $data) use ($id) {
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
            $this->json->write(fn (array $data) => ['emails' => $this->recent($data['emails'] ?? [])] + $data);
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
     * @return list<array{id: string, weekday: string, title: string}>
     */
    public function weekly(): array
    {
        return array_values($this->json->read()['weekly'] ?? []);
    }

    /**
     * Add an approved email to what is already there. A later email changes
     * only what it mentions: an empty topic keeps the earlier one, and an event
     * replaces another only when the date and title are the same.
     */
    public function publish(array $extraction, string $emailId): void
    {
        $this->json->write(function (array $data) use ($extraction, $emailId) {
            $email = $data['emails'][$emailId] ?? null;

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

            foreach ($extraction['weekly'] as $rule) {
                $id = $this->id($rule['weekday'], $rule['title']);
                $data['weekly'][$id] = ['id' => $id] + $rule;
            }

            if ($email !== null) {
                $data['emails'][$emailId]['status'] = 'approved';
                $data['emails'][$emailId]['extraction'] = $extraction;
            }

            return $data;
        });
    }

    public function removeEvent(string $id): void
    {
        $this->remove('events', $id);
    }

    public function removeWeekly(string $id): void
    {
        $this->remove('weekly', $id);
    }

    private function remove(string $list, string $id): void
    {
        $this->json->write(function (array $data) use ($list, $id) {
            unset($data[$list][$id]);

            return $data;
        });
    }

    private function id(string $when, string $title): string
    {
        return substr(sha1($when.'|'.Str::slug($title)), 0, 12);
    }

    private function recent(array $emails): array
    {
        $oldest = now()->subDays(config('school.keep_emails_days'))->getTimestamp();

        return array_filter($emails, fn (array $email) => $email['received_at'] >= $oldest);
    }
}
