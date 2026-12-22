<?php

use App\Enums\Slot;
use App\Livewire\R1Settings;
use App\Services\DeviceToken;
use App\Services\StopList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
});

it('renders with both slots and the R1 link', function () {
    $this->get('/admin/r1')
        ->assertOk()
        ->assertSeeLivewire(R1Settings::class)
        ->assertSeeInOrder(['Morning, 06:30 to 09:00', 'Outward', 'Add a stop in Bus times first', 'Inward', 'Afternoon, 14:30 to 15:30', 'Outward', 'Inward'])
        ->assertSee(route('r1.show', ['token' => app(DeviceToken::class)->current()]));
});

it('uses the chosen stop on the next device request', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-05 07:00:00', 'Europe/London'));
    Http::fake(['api.tfl.gov.uk/StopPoint/490000007F/Arrivals*' => Http::response([])]);
    $key = app(StopList::class)->add(['naptan_id' => '490000007F', 'name' => 'Angel Station', 'stop_letter' => 'F', 'towards' => 'Holborn']);

    $this->getJson(deviceUrl('/arrivals'))->assertJsonPath('state', 'no_stop');

    $page = Livewire::test(R1Settings::class)
        ->assertSee('Angel Station, Stop F, towards Holborn')
        ->call('choose', 'morning', 'outward', $key)
        ->assertSet('saved', 'morning.outward');

    $this->getJson(deviceUrl('/arrivals'))->assertJsonPath('state', 'live')->assertJsonPath('stop.name', 'Angel Station')->assertJsonPath('stop.towards', 'Holborn');
    expect(app(StopList::class)->assigned())->toBe(['morning' => ['outward' => $key]]);

    $page->call('choose', 'morning', 'outward', '');
    $this->getJson(deviceUrl('/arrivals'))->assertJsonPath('state', 'no_stop');
});

it('ignores a stop, slot or direction it does not know', function () {
    saveStop(Slot::Morning, '490000007F', 'Angel Station');
    $before = app(StopList::class)->assigned();

    Livewire::test(R1Settings::class)
        ->call('choose', 'morning', 'outward', 'nowhere')
        ->call('choose', 'evening', 'outward', 'angel-station')
        ->call('choose', 'morning', 'sideways', 'angel-station')
        ->assertSet('saved', null);

    expect(app(StopList::class)->assigned())->toBe($before);
});

it('replaces the R1 link', function () {
    $tokens = app(DeviceToken::class);
    $old = $tokens->current();

    Livewire::test(R1Settings::class)->call('regenerateToken')->assertDontSee($old);

    expect($tokens->matches($old))->toBeFalse();
});
