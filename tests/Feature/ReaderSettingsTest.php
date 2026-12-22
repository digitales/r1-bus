<?php

use App\Livewire\ReaderSettings;
use App\School\SchoolStore;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
});

it('saves the form without changing anything it did not touch', function () {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings(['note' => 'kept']));

    Livewire::test(ReaderSettings::class)
        ->assertDontSee('You have changes to save.')
        ->set('form.class', 'Year 1')
        ->assertSee('You have changes to save.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Saved.');

    // The form always writes follows_finish, which is optional in the JSON.
    $expected = schoolSettings(['class' => 'Year 1', 'note' => 'kept']);
    $expected['periods'] = array_map(fn (array $period) => $period + ['follows_finish' => false], $expected['periods']);

    expect($store->rawSettings())->toEqual($expected);
});

it('sets up a reader from nothing', function () {
    Http::fake([
        'api.tfl.gov.uk/StopPoint/Search/*' => Http::response(['matches' => [['id' => '490000007F', 'name' => 'Angel Station']]]),
        'api.tfl.gov.uk/StopPoint/490000007F*' => Http::response([
            'naptanId' => '490000007F', 'commonName' => 'Angel Station', 'stopType' => 'NaptanPublicBusCoachTram', 'stopLetter' => 'F',
            'additionalProperties' => [['key' => 'Towards', 'value' => 'Holborn']],
        ]),
    ]);

    Livewire::test(ReaderSettings::class)
        ->call('addRow', 'terms')
        ->set('form.terms.0', ['start' => '2027-01-04', 'end' => '2027-02-12'])
        ->call('addRow', 'closed')
        ->set('form.closed.0.date', '2027-01-22')
        ->set('stopQuery', 'angel')
        ->call('searchStops')
        ->call('addStop', '490000007F')
        ->assertSet('foundStops', [])
        ->set('form.stops.0.routes', '19, 38')
        ->call('addRow', 'periods')
        ->set('form.periods.0.start', '08:20')
        ->set('form.periods.0.end', '09:00')
        ->set('form.allowed_senders', "school.test\nme@home.test")
        ->call('save')
        ->assertHasNoErrors();

    $settings = app(SchoolStore::class)->settings();

    expect($settings->terms)->toBe([['start' => '2027-01-04', 'end' => '2027-02-12']])
        ->and($settings->closed)->toBe(['2027-01-22'])
        ->and($settings->stops)->toBe(['angel-station' => ['naptan_id' => '490000007F', 'name' => 'Angel Station', 'letter' => 'F', 'heading' => 'To Holborn', 'routes' => ['19', '38']]])
        ->and($settings->periods)->toBe([['start' => '08:20', 'end' => '09:00', 'stop' => 'angel-station', 'follows_finish' => false]])
        ->and($settings->allowedSenders)->toBe(['school.test', 'me@home.test']);
});

it('puts each problem next to its field and saves nothing', function () {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings());
    $before = $store->rawSettings();

    Livewire::test(ReaderSettings::class)
        ->set('form.terms.0.end', '2026-01-01')
        ->set('form.closed.0.date', 'soon')
        ->set('form.stops.1.heading', '')
        ->call('save')
        ->assertHasErrors(['form.terms.0.end', 'form.closed.0.date', 'form.stops.1.heading'])
        ->assertSee('A term cannot end before it starts.')
        ->assertSee('Not saved.');

    expect($store->rawSettings())->toBe($before);
});

it('asks for another stop when one in use is removed', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(ReaderSettings::class)
        ->call('removeRow', 'stops', 1)
        ->assertSet('form.periods.0.stop', 'out')
        ->assertSet('form.periods.1.stop', '')
        ->call('save')
        ->assertHasErrors(['form.periods.1.stop', 'form.periods.3.stop'])
        ->assertSee('Pick a stop for these times.');
});

it('gives two stops with the same name their own keys', function () {
    $stop = fn (string $id, string $letter) => ['naptan_id' => $id, 'name' => 'Angel Station', 'stop_letter' => $letter, 'towards' => null];

    Livewire::test(ReaderSettings::class)
        ->set('foundStops', [$stop('1A', 'A'), $stop('1B', 'B')])
        ->call('addStop', '1A')
        ->set('foundStops', [$stop('1A', 'A'), $stop('1B', 'B')])
        ->call('addStop', '1B')
        ->assertSet('form.stops.0.key', 'angel-station')
        ->assertSet('form.stops.1.key', 'angel-station-2');
});
