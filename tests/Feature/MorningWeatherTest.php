<?php

use App\School\SchoolStore;
use App\Weather\MorningWeather;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A forecast for one school day, in the shape MET Norway sends it.
 *
 * @param  array<int, float>  $rain  millimetres by local hour
 * @param  array<int, float>  $feels  degrees by local hour, 12 for the rest
 */
function forecast(array $rain = [], array $feels = [], string $symbol = 'rain', string $day = '2026-10-05'): array
{
    return ['properties' => ['timeseries' => array_map(fn (int $hour) => [
        'time' => CarbonImmutable::parse("{$day} {$hour}:00", 'Europe/London')->utc()->format('Y-m-d\TH:i:s\Z'),
        'data' => [
            'instant' => ['details' => ['apparent_air_temperature' => $feels[$hour] ?? 12.0]],
            'next_1_hours' => ['summary' => ['symbol_code' => isset($rain[$hour]) ? $symbol : 'cloudy'], 'details' => ['precipitation_amount' => $rain[$hour] ?? 0.0]],
        ],
    ], range(5, 23))]];
}

function fakeWeather(mixed $forecast): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'api.tfl.gov.uk/StopPoint/490000007F' => Http::response(['lat' => 51.53374, 'lon' => -0.10546]),
        'api.tfl.gov.uk/*' => Http::response([]),
        'api.met.no/*' => is_array($forecast) ? Http::response($forecast) : $forecast,
    ]);
}

beforeEach(fn () => app(SchoolStore::class)->saveSettings(schoolSettings()));

it('says what to wear between the first trip and the last', function (array $forecast, string $label, string $text, ?string $detail) {
    fakeWeather($forecast);

    screenAt('2026-10-05 07:00')
        ->assertJsonPath('rows', [['label' => $label, 'text' => $text, 'detail' => $detail, 'style' => $label === 'Dry' ? 'plain' : 'bold']])
        ->assertJsonPath('message', null)
        ->assertJsonPath('source', MorningWeather::CREDIT);
})->with([
    'dry' => [fn () => forecast(feels: [8 => 9.4, 15 => 13.2]), 'Dry', 'Feels like 9 to 13°C', 'Nothing extra to bring or remember.'],
    'the same all day' => [fn () => forecast(), 'Dry', 'Feels like 12°C', 'Nothing extra to bring or remember.'],
    'rain on the way out' => [fn () => forecast([8 => 1.0]), 'Rain', 'Likely 08:00 to 09:00, take coats', 'Feels like 12°C'],
    'rain for the way home' => [fn () => forecast([14 => 1.0, 15 => 1.0]), 'Rain', 'Likely from 14:00, take coats', 'Feels like 12°C'],
    'showers' => [fn () => forecast([9 => 0.4, 13 => 0.4]), 'Rain', 'Likely on and off from 09:00, take coats', 'Feels like 12°C'],
    'rain only outside the trips' => [fn () => forecast([7 => 2.0, 16 => 2.0]), 'Dry', 'Feels like 12°C', 'Nothing extra to bring or remember.'],
    'a few drops' => [fn () => forecast([9 => 0.1]), 'Dry', 'Feels like 12°C', 'Nothing extra to bring or remember.'],
    'snow' => [fn () => forecast([8 => 1.0], [8 => -2.4], 'lightsnowshowers_day'), 'Snow', 'Likely 08:00 to 09:00, take coats', 'Feels like -2°C, hats and gloves'],
    'cold' => [fn () => forecast(feels: [8 => 2.0]), 'Cold', 'Feels like 2°C, hats and gloves', null],
    'hot' => [fn () => forecast(feels: [14 => 27.0]), 'Hot', 'Feels like 27°C, sun hats and water', null],
]);

it('comes after an early finish and before the rest', function () {
    fakeWeather(forecast());
    $event = ['date' => '2026-10-05', 'time' => null, 'detail' => null, 'quote' => null];
    app(SchoolStore::class)->publish([
        'week_commencing' => null, 'book' => null, 'phonics' => null, 'maths' => null, 'weekly' => [],
        'events' => [
            ['title' => 'Cake sale', 'kind' => 'event'] + $event,
            ['title' => 'School finishes', 'time' => '13:45', 'kind' => 'early_finish'] + $event,
        ],
    ], 'x');

    expect(array_column(screenAt('2026-10-05 07:00')->json('rows'), 'text'))
        ->toBe(['School finishes 13:45', 'Feels like 12°C', 'Cake sale']);
});

it('asks for the first stop to about a kilometre, at most every three hours', function () {
    config(['app.url' => 'https://commute.test']);
    fakeWeather(forecast());

    screenAt('2026-10-05 05:00');
    screenAt('2026-10-05 07:30');
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.met.no/weatherapi/locationforecast/2.0/complete?lat=51.53&lon=-0.11'
        && $request->hasHeader('User-Agent', 'r1-bus https://commute.test'));

    // The place is remembered, so only the forecast is asked for again.
    screenAt('2026-10-05 08:05');
    Http::assertSentCount(3);
});

it('has no weather for a day the forecast does not cover', function () {
    fakeWeather(forecast(day: '2026-10-05'));

    screenAt('2026-10-06 07:00')->assertOk()->assertJsonPath('source', null);
});

it('only asks for the morning screen of a school day', function (string $time) {
    fakeWeather(forecast());

    screenAt($time)->assertOk();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'met.no'));
})->with(['buses' => '2026-10-05 08:30', 'week' => '2026-10-05 10:00', 'evening' => '2026-10-05 18:00', 'Saturday' => '2026-10-03 07:00']);

it('leaves the weather out when there is no answer', function (mixed $answer) {
    fakeWeather($answer);

    screenAt('2026-10-05 07:00')->assertOk()->assertJsonPath('rows', [])->assertJsonPath('source', null)
        ->assertJsonPath('message', 'Nothing extra to bring or remember.');
})->with([
    'an error' => [fn () => Http::response('', 403)],
    'no forecast' => [fn () => Http::response(['properties' => []])],
    'no connection' => [fn () => Http::failedConnection()],
]);

it('uses the last forecast for a while when there is no answer', function () {
    fakeWeather(forecast([15 => 1.0]));
    screenAt('2026-10-05 05:00')->assertJsonPath('rows.0.text', 'Likely from 15:00, take coats');

    fakeWeather(Http::response('', 502));
    screenAt('2026-10-05 07:00')->assertJsonPath('rows.0.text', 'Likely from 15:00, take coats');
});

it('has no weather on a day with no buses', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings(['periods' => []]));
    fakeWeather(forecast());

    screenAt('2026-10-05 07:00')->assertOk()->assertJsonPath('source', null);
    Http::assertNothingSent();
});
