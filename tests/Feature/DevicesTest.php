<?php

use App\Enums\Device;
use App\Livewire\DayTimeline;
use App\Livewire\DeviceChoice;
use App\Livewire\Overview;
use App\School\SchoolStore;
use App\Services\Devices;
use App\Services\DeviceToken;
use App\Trains\Journey;
use App\Trains\Station;
use App\Trains\TrainStore;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
    Http::fake(['www.gov.uk/*' => Http::response([])]);
});

it('says nothing about devices to a household without one', function (string $path) {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    $this->get($path)->assertOk()->assertDontSeeText('X4 Pro')->assertDontSeeText('R1');
})->with(['/admin', '/admin/day', '/admin/buses', '/admin/school', '/admin/emails', '/admin/reminders', '/admin/people', '/admin/trains', '/admin/weeks']);

it('lists a device in the menu once the household has it, and hides it again', function () {
    Livewire::test(DeviceChoice::class)->call('choose', 'r1', true)->assertRedirect('/admin/devices');
    $this->get('/admin/people')->assertSee('Rabbit R1')->assertDontSee('Xteink X4 Pro');

    $token = app(DeviceToken::class)->current();
    Livewire::test(DeviceChoice::class)->call('choose', 'r1', false);

    $this->get('/admin/people')->assertDontSee('Rabbit R1');
    // Hiding it must not break the one on the shelf.
    $this->get("/r1/{$token}")->assertOk();
});

it('ignores a device that does not exist', function () {
    Livewire::test(DeviceChoice::class)->call('choose', 'toaster', true)->assertNoRedirect();

    expect(app(Devices::class)->all())->toBe([]);
});

it('keeps the devices a household had set up before it was asked', function () {
    app(DeviceToken::class)->current();
    expect(app(Devices::class)->all())->toBe([Device::R1]);

    app(SchoolStore::class)->readerToken();
    expect(app(Devices::class)->all())->toBe([Device::Reader, Device::R1]);

    app(Devices::class)->choose(Device::R1, false);
    expect(app(Devices::class)->all())->toBe([Device::Reader]);
});

it('only asks for the stops of an R1 the household has', function () {
    Livewire::test(Overview::class)->assertSee('Add the term dates')->assertDontSee('stops are not set');

    haveDevices(Device::R1);

    Livewire::test(Overview::class)->assertSee('4 of the R1\'s 4 stops are not set')->assertDontSee('X4 Pro');
});

it('offers only buses and trains on the day of a household without a reader', function () {
    app(TrainStore::class)->add(new Journey(new Station('KGX', 'London Kings Cross'), new Station('CBG', 'Cambridge')));

    Livewire::test(DayTimeline::class)
        ->call('addBlock', '08:20', '09:00')
        ->assertSet('form.periods.0.view', 'trains')
        ->assertSet('form.periods.0.journey', 'kgx-cbg')
        ->assertDontSee('School week')
        ->assertDontSee('Check for changes')
        ->call('save')
        ->assertHasNoErrors();
});

it('still offers a school view that a block already has', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings(['periods' => [['start' => '12:00', 'end' => '13:00', 'view' => 'week']]]));

    Livewire::test(DayTimeline::class)->set('selected', 0)->assertSee('value="week"', false)->assertDontSee('value="today"', false);
});

it('sends the old address of the timeline to the reader', function () {
    $this->get('/admin/reader')->assertRedirect('/admin/reader/layout');
});
