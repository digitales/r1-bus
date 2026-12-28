<?php

use App\Enums\Direction;
use App\Enums\Slot;
use App\Livewire\BusStops;
use App\School\SchoolStore;
use App\Services\StopList;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function tflStop(string $id, string $name, ?string $letter, ?string $towards, array $children = []): array
{
    return [
        'naptanId' => $id,
        'commonName' => $name,
        'stopType' => 'NaptanPublicBusCoachTram',
        'stopLetter' => $letter,
        'additionalProperties' => $towards === null ? [] : [['key' => 'Towards', 'value' => $towards]],
        'children' => $children,
    ];
}

function fakeVictoria(): void
{
    Http::fake([
        'api.tfl.gov.uk/StopPoint/Search/*' => Http::response(['matches' => [
            ['id' => 'HUBVIC', 'name' => 'Victoria'],
            ['id' => '490000248G', 'name' => 'Victoria Station', 'towards' => 'Battersea'],
        ]]),
        'api.tfl.gov.uk/StopPoint/HUBVIC,490000248G*' => Http::response([
            [
                'naptanId' => 'HUBVIC',
                'commonName' => 'Victoria',
                'stopType' => 'TransportInterchange',
                'children' => [
                    tflStop('490014050A', 'Victoria Bus Station', 'A', 'Green Park'),
                    tflStop('490014050B', 'Victoria Bus Station', 'B', 'Pimlico'),
                ],
            ],
            tflStop('490000248G', 'Victoria Station', 'G', 'Battersea'),
        ]),
    ]);
}

function searchVictoria(): Testable
{
    fakeVictoria();

    return Livewire::test(BusStops::class)->set('query', ' victoria ')->call('search');
}

beforeEach(function () {
    $this->actingAs(makeAdmin());
});

it('has its own page, and lists where each stop is shown', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());
    app(StopList::class)->assign(Slot::Morning, Direction::Inward, 'back');
    app(StopList::class)->add(['naptan_id' => '490000001A', 'name' => 'Old Street', 'stop_letter' => null, 'towards' => null]);

    $this->get('/admin/buses')
        ->assertOk()
        ->assertSeeLivewire(BusStops::class)
        ->assertSeeInOrder(['Angel Station, Stop F', 'Also used for: 08:20 to 09:00, 14:30 to 15:15.'])
        ->assertSeeInOrder(['Holborn Station', '15:15 to 16:00, R1 morning inward.'])
        ->assertSeeInOrder(['Old Street', 'On your dashboard.'])
        ->assertDontSee('Remove Angel Station')
        ->assertSee('Remove Old Street');
});

it('lists every stop it finds with its letter and destination', function () {
    searchVictoria()
        ->assertSee('Found 3 stops for "victoria".', false)
        ->assertSeeInOrder(['Victoria Bus Station', 'Stop A', 'towards Green Park'])
        ->assertSeeInOrder(['Victoria Station', 'Stop G', 'towards Battersea'])
        ->call('clearSearch')
        ->assertSet('found', [])
        ->assertDontSee('Green Park');

    expect(app(StopList::class)->all())->toBe([]);
});

it('says so when a search finds nothing', function () {
    Http::fake(['api.tfl.gov.uk/*' => Http::response(['matches' => []])]);

    Livewire::test(BusStops::class)
        ->set('query', 'zzzz')
        ->call('search')
        ->assertSet('problem', 'No stops found for "zzzz". Check the spelling or try a nearby landmark.');
});

it('says so when the matching places have no bus stops', function () {
    Http::fake([
        'api.tfl.gov.uk/StopPoint/Search/*' => Http::response(['matches' => [['id' => '940GZZLUVIC', 'name' => 'Victoria Underground']]]),
        'api.tfl.gov.uk/StopPoint/940GZZLUVIC*' => Http::response(['naptanId' => '940GZZLUVIC', 'commonName' => 'Victoria Underground', 'stopType' => 'NaptanMetroStation']),
    ]);

    Livewire::test(BusStops::class)
        ->set('query', 'victoria underground')
        ->call('search')
        ->assertSet('problem', 'No stops found for "victoria underground". Check the spelling or try a nearby landmark.');
});

it('asks for a name instead of calling TfL when the search is blank', function () {
    Http::fake();

    Livewire::test(BusStops::class)->set('query', '   ')->call('search')->assertSet('problem', 'Type a stop name to search.');

    Http::assertNothingSent();
});

it('says so when TfL is down', function () {
    Http::fake(['api.tfl.gov.uk/*' => Http::response('Bad gateway', 502)]);

    Livewire::test(BusStops::class)->set('query', 'angel')->call('search')->assertSet('problem', 'TfL is not answering. Try again in a moment.');
});

it('adds the stop that was picked at once, and keeps what is typed in the others', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    searchVictoria()
        ->set('form.0.heading', 'Half typed')
        ->call('add', '490014050B')
        ->assertSee('Added Victoria Bus Station.')
        ->assertSet('found', [])
        ->assertSet('form.0.heading', 'Half typed')
        ->assertSet('form.2.heading', 'To Pimlico');

    expect(app(StopList::class)->all()['victoria-bus-station'])->toBe([
        'naptan_id' => '490014050B', 'name' => 'Victoria Bus Station', 'letter' => 'B', 'towards' => 'Pimlico', 'heading' => 'To Pimlico', 'routes' => [],
    ])->and(app(StopList::class)->all()['out']['heading'])->toBe('To Holborn');
});

it('ignores a stop that was not offered', function () {
    searchVictoria()->call('add', '490000007F')->assertCount('found', 3);

    expect(app(StopList::class)->all())->toBe([]);
});

it('saves the title, name and routes for both devices', function () {
    haveDevices();
    app(SchoolStore::class)->saveSettings(schoolSettings());
    app(StopList::class)->assign(Slot::Morning, Direction::Outward, 'out');

    Livewire::test(BusStops::class)
        ->assertDontSee('You have changes to save.')
        ->set('form.0.heading', ' To town ')
        ->set('form.0.name', 'Angel')
        ->set('form.0.routes', '19, 38')
        ->assertSee('You have changes to save.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Saved. Your devices');

    expect(app(SchoolStore::class)->settings()->stops['out'])->toBe(['naptan_id' => '490000007F', 'name' => 'Angel', 'letter' => 'F', 'heading' => 'To town', 'routes' => ['19', '38']])
        ->and(app(StopList::class)->forR1(Slot::Morning, Direction::Outward)->name)->toBe('Angel');
});

it('puts each problem next to its field and saves nothing', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());
    $before = app(StopList::class)->all();

    Livewire::test(BusStops::class)
        ->set('form.0.name', 'Angel')
        ->set('form.1.heading', '')
        ->set('form.1.routes', '38, toolongaroute')
        ->call('save')
        ->assertHasErrors(['form.1.heading', 'form.1.routes'])
        ->assertHasNoErrors(['form.0.name'])
        ->assertSee('Not saved.');

    expect(app(StopList::class)->all())->toBe($before);
});

it('removes a stop only when nothing shows it', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());
    $key = app(StopList::class)->add(['naptan_id' => '490000001A', 'name' => 'Old Street', 'stop_letter' => null, 'towards' => null]);
    app(StopList::class)->assign(Slot::Afternoon, Direction::Outward, $key);

    $page = Livewire::test(BusStops::class)->call('remove', 'out')->call('remove', $key);
    expect(app(StopList::class)->all())->toHaveCount(3);

    app(StopList::class)->assign(Slot::Afternoon, Direction::Outward, null);
    $page->call('remove', $key)->assertDontSee('Old Street')->assertCount('form', 2);
    expect(array_keys(app(StopList::class)->all()))->toBe(['out', 'back']);
});
