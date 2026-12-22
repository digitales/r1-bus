<?php

namespace App\Weather;

use App\Exceptions\TflUnavailable;
use App\Exceptions\WeatherUnavailable;
use App\School\DayPlan;
use App\Services\TflClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * What to wear today: one row for the morning screen, covering the first trip
 * out to the last one home. The place is the day's first bus stop.
 */
final class MorningWeather
{
    public const CREDIT = 'Weather from MET Norway';

    public function __construct(private MetNorwayClient $client, private TflClient $tfl) {}

    /**
     * Null when there is no forecast. The weather is never worth an error on the screen.
     *
     * @param  array<string, array{naptan_id: string}>  $stops
     * @return array{label: string, text: string, detail: ?string, style: string}|null
     */
    public function row(CarbonImmutable $now, DayPlan $plan, array $stops): ?array
    {
        [$from, $to] = $plan->travelHours() ?? [null, null];
        $stop = $stops[$plan->firstStop() ?? ''] ?? null;
        $from = $from?->max($now);

        if ($stop === null || $from->gte($to)) {
            return null;
        }

        try {
            $forecast = $this->forecast($stop['naptan_id']);
        } catch (TflUnavailable|WeatherUnavailable $exception) {
            report($exception);

            return null;
        }

        $hours = [];

        // The last trip's hour counts only if the trip runs into it.
        for ($hour = $from->hour; $hour <= $to->subSecond()->hour; $hour++) {
            $hours[$hour] = $forecast[$now->setTime($hour, 0)->format('Y-m-d H')] ?? null;
        }

        // A preview of another day can be too far ahead, or already gone.
        return in_array(null, $hours, true) ? null : $this->describe($hours);
    }

    /**
     * @param  non-empty-array<int, array{rain: float, snow: bool, feels: float}>  $hours  keyed by hour
     */
    private function describe(array $hours): array
    {
        $feels = array_column($hours, 'feels');
        [$low, $high] = [(int) round(min($feels)), (int) round(max($feels))];
        $wet = array_keys(array_filter($hours, fn (array $hour) => $hour['rain'] >= config('weather.wet_at')));
        [$kind, $temperature] = match (true) {
            $low <= config('weather.cold_at') => ['Cold', "Feels like {$low}°C, hats and gloves"],
            $high >= config('weather.hot_at') => ['Hot', "Feels like {$high}°C, sun hats and water"],
            default => ['Dry', 'Feels like '.($low === $high ? $low : "{$low} to {$high}").'°C'],
        };

        if ($wet === []) {
            return ['label' => $kind, 'text' => $temperature, 'detail' => null, 'style' => $kind === 'Dry' ? 'plain' : 'bold'];
        }

        $snow = array_filter($wet, fn (int $hour) => $hours[$hour]['snow']) !== [];

        return [
            'label' => $snow ? 'Snow' : 'Rain',
            'text' => 'Likely '.$this->when($wet, array_key_last($hours)).', take coats',
            'detail' => $temperature,
            'style' => 'bold',
        ];
    }

    /**
     * @param  non-empty-list<int>  $wet  hours in order
     * @param  int  $last  the last hour that matters
     */
    private function when(array $wet, int $last): string
    {
        $clock = fn (int $hour) => sprintf('%02d:00', $hour);
        $end = $wet[array_key_last($wet)];

        return match (true) {
            count($wet) <= $end - $wet[0] => 'on and off from '.$clock($wet[0]),
            $end === $last => 'from '.$clock($wet[0]),
            default => $clock($wet[0]).' to '.$clock($end + 1),
        };
    }

    /**
     * @throws TflUnavailable|WeatherUnavailable
     */
    private function forecast(string $naptanId): array
    {
        $key = "weather:{$naptanId}";

        if ($fresh = Cache::get("{$key}:fresh")) {
            return $fresh;
        }

        try {
            $place = Cache::remember("stop-place:{$naptanId}", now()->addMonth(), fn () => $this->tfl->place($naptanId));
            // To about a kilometre: enough for the weather, and no closer to where someone waits.
            $hours = $this->client->hours(round($place['latitude'], 2), round($place['longitude'], 2));
        } catch (TflUnavailable|WeatherUnavailable $exception) {
            return Cache::get("{$key}:last-good") ?? throw $exception;
        }

        Cache::put("{$key}:fresh", $hours, config('weather.cache_seconds'));
        Cache::put("{$key}:last-good", $hours, now()->addMinutes(config('weather.stale_minutes')));

        return $hours;
    }
}
