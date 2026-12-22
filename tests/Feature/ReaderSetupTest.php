<?php

use App\Livewire\ReaderSetup;
use App\School\SchoolStore;
use App\Services\StopList;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
});

it('adds and changes stops from pasted JSON but removes none', function () {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings());
    $new = ['naptan_id' => '490000001A', 'name' => 'Old Street', 'letter' => 'A', 'heading' => 'To Bank', 'routes' => []];

    Livewire::test(ReaderSetup::class)
        ->set('json', json_encode(schoolSettings(['stops' => ['new' => $new], 'periods' => [['start' => '08:20', 'end' => '09:00', 'stop' => 'new']]])))
        ->call('saveJson')
        ->assertSet('problems', [])
        ->assertSee('Saved.');

    expect(array_keys(app(StopList::class)->all()))->toBe(['out', 'back', 'new']);
});
