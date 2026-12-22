<?php

use App\School\SchoolStore;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A disrupted line the way TfL sends it, with only the fields the app reads.
 */
function troubledLine(string $line, string $reason, array $status = [], string $category = 'RealTime', string $from = '2026-10-01T06:00:00Z', string $to = '2026-10-09T22:59:00Z'): array
{
    return ['id' => strtolower($line), 'name' => $line, 'lineStatuses' => [$status + [
        'statusSeverity' => 0,
        'statusSeverityDescription' => 'Special Service',
        'reason' => $reason,
        'validityPeriods' => [['fromDate' => $from, 'toDate' => $to, 'isNow' => false]],
        'disruption' => ['category' => $category],
    ]]];
}

function closedStop(array $overrides = []): array
{
    return $overrides + ['atcoCode' => '490000007F', 'type' => 'Closure', 'description' => 'Bus Stop Closed', 'fromDate' => '2026-10-01T06:00:00Z', 'toDate' => '2026-10-09T17:00:00Z'];
}

function tflSays(mixed $lines = [], mixed $stop = [], int $buses = 6): void
{
    test()->travelTo(now()->parse('2026-10-05 08:30', 'Europe/London'));
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'api.tfl.gov.uk/StopPoint/*/Arrivals*' => Http::response(array_map(fn (int $n) => tflPrediction('73', 'Oxford Circus', now()->addMinutes($n * 3)), $buses ? range(1, $buses) : [])),
        'api.tfl.gov.uk/Line/*' => is_array($lines) ? Http::response($lines) : $lines,
        'api.tfl.gov.uk/StopPoint/*/Disruption*' => is_array($stop) ? Http::response($stop) : $stop,
    ]);
}

beforeEach(fn () => app(SchoolStore::class)->saveSettings(schoolSettings()));

it('shows no warning while the routes run as normal', function () {
    tflSays([troubledLine('73', '', ['statusSeverity' => 10, 'statusSeverityDescription' => 'Good Service'])]);

    screenAt('2026-10-05 08:30')->assertJsonPath('rows', [])->assertJsonCount(5, 'buses');
});

it('asks about the routes saved with the stop', function () {
    tflSays();
    screenAt('2026-10-05 08:30');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/Line/73,SL9/Status'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/StopPoint/490000007F/Disruption'));
});

it('asks about the routes that are due when the stop shows every route', function () {
    $settings = schoolSettings();
    $settings['stops']['out']['routes'] = [];
    app(SchoolStore::class)->saveSettings($settings);
    tflSays();
    screenAt('2026-10-05 08:30');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/Line/73/Status'));
});

it('cuts what TfL says down to a line', function (string $reason, string $category, string $text, ?string $detail) {
    tflSays([troubledLine('73', $reason, category: $category)]);

    screenAt('2026-10-05 08:30')
        ->assertJsonPath('rows', [['label' => '73', 'text' => $text, 'detail' => $detail, 'style' => 'bold']])
        ->assertJsonCount(4, 'buses');
})->with([
    'a diversion' => ["MADE UP ROAD, N1: ROUTE 73 towards Oxford Circus is on diversion. Bus stop 'High Street' (B) will be missed.", 'RealTime', 'Diverted at Made Up Road', null],
    'a postcode with no comma' => ['MADE UP ROAD N1: ROUTE 73 is diverted.', 'RealTime', 'Diverted at Made Up Road', null],
    'planned work, which has a real end' => ['MADE UP ROAD, N1: Until 23:59 on Friday 9 October, ROUTE 73 is on diversion.', 'PlannedWork', 'Diverted at Made Up Road', 'Until Fri 9 Oct'],
    'a dash after the place' => ['HIGH HILL, TOWN, N1 - ROUTE 73 will be stopping short at the green.', 'RealTime', 'Cut short at High Hill', null],
    'a place in mixed case' => ['Made Up Road N1 Routes 73 19: Buses will be diverted.', 'RealTime', 'Diverted at Made Up Road', null],
    'missed stops' => ["MADE UP ROAD: Route 73 is not be serving stops 'High Street'.", 'RealTime', 'Missing stops at Made Up Road', null],
    'match days' => ['TOWN FC, N1: When there is a football match ROUTE 73 may be subject to diversion.', 'RealTime', 'May be diverted at Town Fc', null],
    'something else' => ['MADE UP BUS STATION: Closed overnight.', 'RealTime', 'Disruption at Made Up Bus Station', null],
    'no place' => ['ROUTE 73 is on diversion.', 'RealTime', 'Diverted', null],
    'planned work that starts tomorrow' => ['Made Up Road N1: Road will be closed from 08:00 6 October until 17:00 9 October. Buses will be diverted.', 'PlannedWork', 'Diverted at Made Up Road', 'From Tue 6 Oct until Fri 9 Oct'],
]);

it('says how bad a delay is if TfL ever reports one', function () {
    tflSays([troubledLine('73', '', ['statusSeverity' => 6, 'statusSeverityDescription' => 'Severe Delays'])]);

    screenAt('2026-10-05 08:30')->assertJsonPath('rows.0.text', 'Severe delays');
});

it('leaves out what is not a problem today', function (array $line) {
    tflSays([$line]);

    screenAt('2026-10-05 08:30')->assertJsonPath('rows', []);
})->with([
    'over' => fn () => troubledLine('73', 'ROUTE 73 is on diversion.', to: '2026-10-05T06:00:00Z'),
    'not begun' => fn () => troubledLine('73', 'ROUTE 73 is on diversion.', from: '2026-10-05T12:00:00Z'),
    'listed days early' => fn () => troubledLine('73', 'MADE UP ROAD: On 8 October buses will be diverted.', category: 'PlannedWork'),
    'advice' => fn () => troubledLine('73', 'MADE UP STATION: For step free access stay on to stop H.', category: 'Information'),
]);

it('picks out a warning that names this stop', function (string $missed, string $style) {
    tflSays([troubledLine('73', "MADE UP ROAD, N1: ROUTE 73 is on diversion. {$missed}")]);

    screenAt('2026-10-05 08:30')
        ->assertJsonPath('rows.0.style', $style)
        ->assertJsonPath('rows.0.text', $style === 'alert' ? 'May miss this stop' : 'Diverted at Made Up Road')
        ->assertJsonPath('rows.0.detail', $style === 'alert' ? 'Diverted at Made Up Road' : null);
})->with([
    'by letter' => ['Bus stops ‘Angel Station’ (F) and ‘High Street’ (B) will be missed.', 'alert'],
    'in quotes' => ["Not serving stops from Angel Station 'F' to High Street 'B'.", 'alert'],
    'no letter' => ['STOPS NOT SERVED: High Street, Angel Station.', 'alert'],
    'the stop over the road' => ["Bus stop 'Angel Station' (G) will be missed.", 'bold'],
    'a longer name' => ['STOPS NOT SERVED: Angel Station Road (F).', 'bold'],
    'as the one to use' => ['Not serving High Street (B). Use next stop, Angel Station (F).', 'bold'],
    'no stops missed' => ['Passing Angel Station. No stops will be missed.', 'bold'],
]);

it('says it once when two routes have the same problem', function () {
    tflSays([troubledLine('73', 'MADE UP ROAD: ROUTE 73 is diverted.'), troubledLine('SL9', 'MADE UP ROAD: ROUTE SL9 is diverted both ways.')]);

    screenAt('2026-10-05 08:30')
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.label', 'Buses')
        ->assertJsonPath('rows.0.text', '73 and SL9 diverted at Made Up Road');
});

it('puts a closed stop first and keeps to two warnings', function () {
    tflSays([troubledLine('73', 'ONE ROAD: ROUTE 73 is diverted.'), troubledLine('SL9', 'TWO ROAD: ROUTE SL9 is diverted.')], [closedStop()]);

    screenAt('2026-10-05 08:30')
        ->assertJsonCount(2, 'rows')
        ->assertJsonPath('rows.0', ['label' => 'Stop', 'text' => 'This stop is closed', 'detail' => 'Until Fri 9 Oct', 'style' => 'alert'])
        ->assertJsonPath('rows.1.text', 'Diverted at One Road')
        ->assertJsonCount(3, 'buses');
});

it('gives the time a stop opens again today, by London clocks', function () {
    tflSays(stop: [closedStop(['toDate' => '2026-10-05T17:00:00Z'])]);

    screenAt('2026-10-05 08:30')->assertJsonPath('rows.0.detail', 'Until 18:00 today');
});

it('ignores a stop closure that is over, or a notice that is not one', function () {
    tflSays(stop: [closedStop(['toDate' => '2026-10-05T06:00:00Z']), closedStop(['type' => 'Information'])]);

    screenAt('2026-10-05 08:30')->assertJsonPath('rows', []);
});

it('warns when no buses are due', function () {
    tflSays(stop: [closedStop()], buses: 0);

    screenAt('2026-10-05 08:30')->assertJsonPath('rows.0.text', 'This stop is closed')->assertJsonPath('message', 'No buses due.');
});

it('still shows the buses when TfL cannot say what is wrong', function () {
    tflSays(Http::response('', 404), Http::failedConnection());

    screenAt('2026-10-05 08:30')->assertOk()->assertJsonPath('rows', [])->assertJsonCount(5, 'buses');
    // One try each, and none at the next refresh.
    Http::assertSentCount(3);
    screenAt('2026-10-05 08:31');
    Http::assertSentCount(4);
});

it('keeps the last warning while TfL is not answering', function () {
    tflSays([troubledLine('73', 'MADE UP ROAD: ROUTE 73 is diverted.')]);
    screenAt('2026-10-05 08:30');

    tflSays(Http::response('', 502));
    screenAt('2026-10-05 08:40')->assertJsonPath('rows.0.text', 'Diverted at Made Up Road');
});
