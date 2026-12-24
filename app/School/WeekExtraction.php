<?php

namespace App\School;

use App\Support\NearbyDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * The shape the model fills in, and the checks on what comes back. Nothing from
 * the model or the review form reaches the store without going through clean().
 */
final class WeekExtraction
{
    public const TOPICS = ['book', 'phonics', 'maths'];

    public const KINDS = ['event', 'early_finish', 'closed'];

    public const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];

    /**
     * Strict JSON schema: every key is required, and null means "not said".
     */
    public static function schema(): array
    {
        $nullable = ['type' => ['string', 'null']];
        $string = ['type' => 'string'];

        $topic = ['anyOf' => [
            self::object(['text' => $string, 'detail' => $nullable, 'quote' => $string]),
            ['type' => 'null'],
        ]];

        return self::object([
            'week_commencing' => $nullable,
            'book' => $topic,
            'phonics' => $topic,
            'maths' => $topic,
            'events' => ['type' => 'array', 'items' => self::object([
                'date' => $string,
                'title' => $string,
                'time' => $nullable,
                'detail' => $nullable,
                'kind' => ['type' => 'string', 'enum' => self::KINDS],
                'quote' => $string,
            ])],
            'weekly' => ['type' => 'array', 'items' => self::object([
                'weekday' => ['type' => 'string', 'enum' => self::WEEKDAYS],
                'title' => $string,
                'last_day' => $nullable,
                'quote' => $string,
            ])],
        ]);
    }

    public static function clean(array $data): array
    {
        $week = self::date($data['week_commencing'] ?? null);
        $clean = ['week_commencing' => $week?->startOfWeek()->format('Y-m-d')];

        foreach (self::TOPICS as $topic) {
            $value = is_array($data[$topic] ?? null) ? $data[$topic] : [];
            $text = self::text($value['text'] ?? null, 60);

            $clean[$topic] = $text === null ? null : [
                'text' => $text,
                'detail' => self::text($value['detail'] ?? null, 80),
                'quote' => self::text($value['quote'] ?? null, 400),
            ];
        }

        $clean['events'] = [];

        foreach (self::rows($data['events'] ?? null) as $event) {
            $date = self::date($event['date'] ?? null);
            $title = self::text($event['title'] ?? null, 60);
            $kind = in_array($event['kind'] ?? null, self::KINDS, true) ? $event['kind'] : 'event';
            $time = self::time($event['time'] ?? null);

            // An early finish without a time cannot move the buses.
            if ($kind === 'early_finish' && $time === null) {
                $kind = 'event';
            }

            if ($date !== null && $title !== null) {
                $clean['events'][] = [
                    'date' => $date->format('Y-m-d'),
                    'title' => $title,
                    'time' => $time,
                    'detail' => self::text($event['detail'] ?? null, 100),
                    'kind' => $kind,
                    'quote' => self::text($event['quote'] ?? null, 400),
                ];
            }
        }

        $clean['weekly'] = [];

        foreach (self::rows($data['weekly'] ?? null) as $rule) {
            $title = self::text($rule['title'] ?? null, 60);

            if ($title !== null && in_array($rule['weekday'] ?? null, self::WEEKDAYS, true)) {
                $clean['weekly'][] = [
                    'weekday' => $rule['weekday'],
                    'title' => $title,
                    // Only from the review form: the model is not asked for these two.
                    'time' => self::time($rule['time'] ?? null),
                    'detail' => self::text($rule['detail'] ?? null, 100),
                    'last_day' => self::date($rule['last_day'] ?? null)?->format('Y-m-d'),
                    'quote' => self::text($rule['quote'] ?? null, 400),
                ];
            }
        }

        return $clean;
    }

    /**
     * Whether a quote really is in the email, ignoring spacing, case and the
     * style of quote marks. The review page warns when it is not.
     */
    public static function quoted(?string $quote, string $email): bool
    {
        $plain = fn (string $text) => Str::lower(preg_replace('/[^\p{L}\p{N}]+/u', '', $text) ?? '');

        return $quote !== null && $plain($quote) !== '' && str_contains($plain($email), $plain($quote));
    }

    private static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    private static function rows(mixed $rows): array
    {
        return array_slice(array_filter(is_array($rows) ? $rows : [], is_array(...)), 0, 40);
    }

    /**
     * One line of plain text for the screen, or null when there is none.
     */
    public static function text(mixed $value, int $limit): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        // The reader's font is plain, so quotes, dashes and ellipses are too.
        $value = strtr($value, ['‘' => "'", '’' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '…' => '...']);

        return Str::limit(Str::squish($value), $limit, '...');
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, config('bus.timezone'));
        } catch (Throwable) {
            return null;
        }

        return $date->format('Y-m-d') === $value && NearbyDates::include($value) ? $date : null;
    }

    private static function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : null;
    }
}
