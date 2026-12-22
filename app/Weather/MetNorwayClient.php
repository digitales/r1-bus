<?php

namespace App\Weather;

use App\Exceptions\WeatherUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * MET Norway's forecast, the one behind yr.no. It needs no key, but asks every
 * site to name itself and to credit it where the forecast is shown.
 */
final class MetNorwayClient
{
    /**
     * The hours from now to about two days ahead, keyed like 2026-10-05 08 in local time.
     *
     * @return array<string, array{rain: float, snow: bool, feels: float}>
     *
     * @throws WeatherUnavailable
     */
    public function hours(float $latitude, float $longitude): array
    {
        try {
            $response = Http::baseUrl(config('services.met_norway.base_url'))
                ->withUserAgent('r1-bus '.config('app.url'))
                ->acceptJson()
                ->timeout(4)
                ->retry(2, 200, throw: false)
                ->get('/weatherapi/locationforecast/2.0/complete', ['lat' => $latitude, 'lon' => $longitude]);
        } catch (ConnectionException $exception) {
            throw new WeatherUnavailable('Could not reach MET Norway.', previous: $exception);
        }

        if ($response->failed()) {
            throw new WeatherUnavailable("MET Norway answered {$response->status()}.");
        }

        $hours = [];

        try {
            foreach ($response->json('properties.timeseries') ?? [] as $step) {
                $next = $step['data']['next_1_hours'] ?? null;
                $feels = $step['data']['instant']['details']['apparent_air_temperature'] ?? null;

                // Further ahead it only forecasts six hours at a time.
                if ($next !== null && $feels !== null) {
                    $hours[CarbonImmutable::parse($step['time'])->setTimezone(config('bus.timezone'))->format('Y-m-d H')] = [
                        'rain' => (float) ($next['details']['precipitation_amount'] ?? 0),
                        'snow' => preg_match('/snow|sleet/', $next['summary']['symbol_code'] ?? '') === 1,
                        'feels' => (float) $feels,
                    ];
                }
            }
        } catch (Throwable $exception) {
            throw new WeatherUnavailable('MET Norway sent something that was not a forecast.', previous: $exception);
        }

        return $hours === [] ? throw new WeatherUnavailable('MET Norway sent no forecast.') : $hours;
    }
}
