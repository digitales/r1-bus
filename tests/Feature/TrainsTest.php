<?php

use App\Enums\ReaderView;
use App\Exceptions\TrainsUnavailable;
use App\Livewire\DayTimeline;
use App\Livewire\ReaderTimeline;
use App\Livewire\TrainJourneys;
use App\School\SchoolStore;
use App\Trains\DeparturesService;
use App\Trains\Journey;
use App\Trains\Station;
use App\Trains\Stations;
use App\Trains\Train;
use App\Trains\TrainStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function journey(): Journey
{
    return new Journey(new Station('KGX', 'London Kings Cross'), new Station('CBG', 'Cambridge'));
}

function trainTimes(array $services): array
{
    Http::swap(new Factory);
    Http::fake(['api1.raildata.org.uk/*' => Http::response(trainBoard($services))]);

    return app(DeparturesService::class)->next(journey())->trains;
}

function londonTime(string $time): int
{
    return CarbonImmutable::parse($time, 'Europe/London')->getTimestamp();
}

beforeEach(function () {
    config(['services.national_rail' => ['key' => 'secret-key', 'base_url' => 'https://api1.raildata.org.uk/ldbws']]);
    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:00:00', 'Europe/London'));
});

it('asks for the trains that call at the other station', function () {
    trainTimes([]);

    Http::assertSent(fn (Request $request) => $request->hasHeader('x-apikey', 'secret-key')
        && str_contains($request->url(), '/api/20220120/GetDepBoardWithDetails/KGX?')
        && $request['filterCrs'] === 'CBG' && $request['filterType'] === 'to');
});

it('reads on time, late, delayed and cancelled trains in timetable order', function () {
    $trains = trainTimes([
        trainService('08:42', 'Cancelled', ['isCancelled' => true, 'platform' => null]),
        trainService('08:12', '08:19'),
        trainService('08:10', 'On time', arrives: ['08:58', 'On time']),
        trainService('08:30', 'Delayed', arrives: ['09:20', 'Delayed']),
    ]);

    expect(array_map(fn (Train $train) => $train->status(), $trains))->toBe(['On time', 'Late', 'Delayed', 'Cancelled'])
        ->and($trains[0])->toEqual(new Train('Ely', londonTime('08:10'), londonTime('08:10'), false, '4', londonTime('08:58')))
        ->and($trains[1]->expectedAt)->toBe(londonTime('08:19'))
        ->and($trains[2]->expectedAt)->toBeNull()
        ->and($trains[2]->arrivesAt)->toBeNull()
        ->and($trains[3]->expectedAt)->toBeNull();
});

it('counts a train that skips the other station as cancelled', function () {
    expect(trainTimes([trainService('08:10', 'On time', ['filterLocationCancelled' => true])])[0]->cancelled)->toBeTrue();
});

it('finds the stop on either part of a train that divides', function () {
    $service = trainService('08:10', 'On time', arrives: ['08:58', '09:01']);
    array_unshift($service['subsequentCallingPoints'], ['callingPoint' => [['crs' => 'PBO', 'st' => '08:50', 'et' => 'On time']]]);
    $service['destination'][] = ['locationName' => 'Peterborough', 'crs' => 'PBO'];

    $train = trainTimes([$service])[0];

    expect($train->arrivesAt)->toBe(londonTime('09:01'))->and($train->destination)->toBe('Ely and Peterborough');
});

it('puts times past midnight on the next day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-05 23:40:00', 'Europe/London'));

    $trains = trainTimes([trainService('00:05', '00:10*'), trainService('23:38', '23:50')]);

    expect($trains[0]->scheduledAt)->toBe(londonTime('2026-10-05 23:38'))
        ->and($trains[1]->scheduledAt)->toBe(londonTime('2026-10-06 00:05'))
        ->and($trains[1]->expectedAt)->toBe(londonTime('2026-10-06 00:10'));
});

it('drops trains that have gone but keeps late ones', function () {
    config(['trains.cache_seconds' => 600]);
    trainTimes([trainService('08:01', 'On time'), trainService('08:02', '08:20'), trainService('08:03', 'Delayed')]);

    $this->travel(5)->minutes();
    $trains = app(DeparturesService::class)->next(journey())->trains;

    expect(array_map(fn (Train $train) => $train->status(), $trains))->toBe(['Late', 'Delayed']);
});

it('copes with a board that has no trains', function () {
    Http::fake(['api1.raildata.org.uk/*' => Http::response(['trainServices' => null] + trainBoard([]))]);

    expect(app(DeparturesService::class)->next(journey())->trains)->toBe([]);
});

it('asks once for a burst of requests, then uses old times while National Rail is down', function () {
    trainTimes([trainService('08:30', 'On time')]);
    app(DeparturesService::class)->next(journey());
    Http::assertSentCount(1);

    $this->travel(2)->minutes();
    Http::swap(new Factory);
    Http::fake(['api1.raildata.org.uk/*' => Http::response('', 500)]);
    $departures = app(DeparturesService::class)->next(journey());
    expect($departures->stale)->toBeTrue()->and($departures->trains)->toHaveCount(1);

    $this->travel(15)->minutes();
    app(DeparturesService::class)->next(journey());
})->throws(TrainsUnavailable::class, 'National Rail answered 500.');

it('says when the key is missing or refused', function () {
    Http::fake(['api1.raildata.org.uk/*' => Http::response('', 401)]);
    expect(fn () => app(DeparturesService::class)->next(journey()))->toThrow(TrainsUnavailable::class, 'refused the key');

    config(['services.national_rail.key' => null]);
    expect(fn () => app(DeparturesService::class)->next(journey()))->toThrow(TrainsUnavailable::class, 'no National Rail key');
});

it('finds a station by name, code or both', function (string $typed, ?string $crs) {
    expect(app(Stations::class)->find($typed)?->crs)->toBe($crs);
})->with([
    ['Cambridge', 'CBG'], [' cambridge ', 'CBG'], ['cbg', 'CBG'], ['Cambridge (CBG)', 'CBG'], ['Camb', null], ['', null],
]);

it('needs a login', function () {
    $this->get('/admin/trains')->assertRedirect('/login');
    $this->actingAs(makeAdmin())->get('/admin/trains')->assertOk()->assertSee('Cambridge (CBG)');
});

it('adds a journey and the way back, and removes one', function () {
    Http::fake(['api1.raildata.org.uk/*' => Http::response(trainBoard([trainService('08:12', '08:19')]))]);

    $page = Livewire::test(TrainJourneys::class)
        ->set('from', 'London Kings Cross (KGX)')->set('to', 'Cambridge (CBG)')
        ->call('add')
        ->assertHasNoErrors()
        ->assertSee('London Kings Cross to Cambridge')
        ->assertSee('Cambridge to London Kings Cross')
        ->assertSeeInOrder(['08:12', '08:19', 'Ely']);

    expect(array_keys(app(TrainStore::class)->journeys()))->toBe(['kgx-cbg', 'cbg-kgx']);

    $page->call('remove', 'cbg-kgx');
    expect(array_keys(app(TrainStore::class)->journeys()))->toBe(['kgx-cbg']);
});

it('refuses stations that do not make a journey', function () {
    Livewire::test(TrainJourneys::class)->call('add')->assertHasErrors(['from', 'to'])
        ->set('from', 'Nowhere')->set('to', 'Cambridge')->call('add')->assertHasErrors('from')->assertHasNoErrors('to')
        ->set('from', 'cbg')->call('add')->assertHasErrors('to');

    expect(app(TrainStore::class)->journeys())->toBe([]);
});

it('explains how to get a key until there is one', function () {
    config(['services.national_rail.key' => null]);
    app(TrainStore::class)->add(journey());

    // Only the owner can do anything about it.
    Livewire::test(TrainJourneys::class)->assertDontSee('NATIONAL_RAIL_API_KEY');
    Livewire::actingAs(makeAdmin())->test(TrainJourneys::class)->assertSee('NATIONAL_RAIL_API_KEY')->assertSee('Times show here once train times are switched on.');
});

/** School settings with a train block from 08:20 to 09:00, and that journey saved. */
function trainPeriods(array $block = []): array
{
    app(TrainStore::class)->add(journey());

    return schoolSettings(['periods' => [$block + ['start' => '08:20', 'end' => '09:00', 'view' => 'trains', 'journey' => 'kgx-cbg']]]);
}

it('shows trains on the reader inside their block', function () {
    app(SchoolStore::class)->saveSettings(trainPeriods());
    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:30:00', 'Europe/London'));
    Http::fake(['api1.raildata.org.uk/*' => Http::response(trainBoard([
        trainService('08:35', 'On time'), trainService('08:41', '08:52', ['platform' => null]), trainService('08:50', 'Cancelled'),
    ]))]);

    $screen = screenAt('2026-10-05 08:30')
        ->assertJsonPath('mode', 'trains')
        ->assertJsonPath('heading', 'To Cambridge')
        ->assertJsonPath('subheading', 'From London Kings Cross')
        ->assertJsonPath('refresh_seconds', 300)
        ->assertJsonPath('trains.0', ['time' => '08:35', 'status' => 'On time', 'on_time' => true, 'cancelled' => false, 'detail' => 'Platform 4, arrives 09:00', 'destination' => 'Ely'])
        ->assertJsonPath('trains.1.status', 'Expected 08:52')
        ->assertJsonPath('trains.1.detail', 'Arrives 09:00')
        ->assertJsonPath('rows.2', ['label' => '08:50', 'text' => 'Cancelled', 'detail' => 'Platform 4', 'style' => 'bold']);

    expect(base64_decode($screen->json('image')))->toStartWith("\x89PNG");
});

it('fits the day around trains as it does around buses', function () {
    app(SchoolStore::class)->saveSettings(trainPeriods());

    screenAt('2026-10-05 07:00')->assertJsonPath('mode', 'day')->assertJsonPath('footer', 'First trains 08:20');
    screenAt('2026-10-05 10:00')->assertJsonPath('heading', 'Tomorrow')->assertJsonPath('footer', 'First trains 08:20');
});

it('checks as often as the block says and wakes when it ends', function () {
    app(SchoolStore::class)->saveSettings(trainPeriods(['end' => '08:50', 'check_minutes' => 20]));
    Http::fake(['api1.raildata.org.uk/*' => Http::response(trainBoard([]))]);

    screenAt('2026-10-05 08:25')->assertJsonPath('refresh_seconds', 1200)->assertJsonPath('message', 'No direct trains in the next 2 hours.');
    screenAt('2026-10-05 08:45')->assertJsonPath('refresh_seconds', 600);
});

it('says why there are no trains on the reader', function () {
    app(SchoolStore::class)->saveSettings(trainPeriods());
    Http::fake(['api1.raildata.org.uk/*' => Http::response('', 500)]);
    screenAt('2026-10-05 08:30')->assertOk()->assertJsonPath('message', 'National Rail answered 500.');

    app(TrainStore::class)->remove('kgx-cbg');
    screenAt('2026-10-05 08:30')->assertOk()->assertJsonPath('mode', 'trains')->assertJsonPath('message', 'This journey was removed. Pick another on the timeline.');
});

it('needs a journey on a train block', function (?string $journey) {
    app(SchoolStore::class)->saveSettings(trainPeriods(['journey' => $journey]));
})->with([null, '', 'cambridge'])->throws(ValidationException::class);

it('lists trains among the changes of a day', function () {
    app(SchoolStore::class)->saveSettings(trainPeriods());
    Http::fake(['api1.raildata.org.uk/*' => Http::response(trainBoard([]))]);

    $page = Livewire::test(ReaderTimeline::class, ['date' => '2026-10-06', 'time' => '08:30'])->assertSee('National Rail only gives live times');

    expect($page->viewData('moments')[1])->toBe(['time' => '08:20', 'label' => 'To Cambridge']);
});

it('puts a journey on the timeline', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());
    app(TrainStore::class)->add(journey());

    $page = Livewire::test(DayTimeline::class)
        ->call('addBlock', '17:00', '18:00')
        ->set('form.periods.4.view', 'trains')
        ->assertSee('Pick a journey')
        ->call('save')
        ->assertHasErrors('form.periods.4.journey')
        ->set('form.periods.4.journey', 'kgx-cbg')
        ->call('save')
        ->assertHasNoErrors();

    expect(last(app(SchoolStore::class)->settings()->periods))->toMatchArray(['view' => ReaderView::Trains, 'stop' => null, 'journey' => 'kgx-cbg'])
        ->and(last($page->viewData('timeline')['blocks'])['label'])->toBe('To Cambridge');
});

it('shows only the trains marked for every day on days off', function (string $day, string $between) {
    app(SchoolStore::class)->saveSettings(array_merge_recursive(trainPeriods(['every_day' => true]), ['periods' => [
        ['start' => '09:00', 'end' => '09:30', 'view' => 'trains', 'journey' => 'kgx-cbg'],
        ['start' => '10:00', 'end' => '10:30', 'stop' => 'out'],
    ]]));
    Http::fake(['api1.raildata.org.uk/*' => Http::response(trainBoard([]))]);

    screenAt("{$day} 08:02")->assertJsonPath('heading', $between)->assertJsonPath('refresh_seconds', 1200);
    screenAt("{$day} 08:30")->assertJsonPath('mode', 'trains')->assertJsonPath('heading', 'To Cambridge');
    screenAt("{$day} 09:10")->assertJsonPath('heading', $between);
    screenAt("{$day} 10:10")->assertJsonPath('heading', $between);

    expect(Livewire::test(ReaderTimeline::class, ['date' => $day, 'time' => '12:00'])->viewData('moments'))->toBe([
        ['time' => '07:00', 'label' => 'What is next'],
        ['time' => '08:20', 'label' => 'To Cambridge'],
        ['time' => '09:00', 'label' => 'What is next'],
    ]);
})->with([
    'Saturday' => ['2026-10-03', 'No school'],
    'Sunday' => ['2026-10-04', 'Tomorrow'],
    'half term' => ['2026-10-28', 'No school'],
    'after the last term' => ['2026-12-22', 'No school'],
]);

it('marks a train block for every day, and forgets that when it shows something else', function () {
    app(SchoolStore::class)->saveSettings(trainPeriods());
    $everyDay = fn () => app(SchoolStore::class)->settings()->periods[0]['every_day'];

    $page = Livewire::test(DayTimeline::class)->set('selected', 0)->assertSee('Also on weekends and holidays')
        ->set('form.periods.0.every_day', true)->assertSee('To Cambridge, every day')
        ->call('save')->assertHasNoErrors();
    expect($everyDay())->toBeTrue();

    $page->set('form.periods.0.view', 'week')->assertDontSee('Also on weekends and holidays')->call('save')->assertHasNoErrors();
    expect($everyDay())->toBeFalse();
});
