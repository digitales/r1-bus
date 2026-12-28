<?php

use App\Accounts\CurrentHousehold;
use App\Accounts\People;
use App\Enums\ReaderView;
use App\Livewire\DashboardTravel;
use App\Livewire\Setup;
use App\School\SchoolStore;
use App\Services\StopList;
use App\Trains\Journey;
use App\Trains\Station;
use App\Trains\TrainStore;
use Livewire\Livewire;

const PICKED_PASSWORD = ['password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery'];

function addStop(string $id, string $name): string
{
    return app(StopList::class)->add(['naptan_id' => $id, 'name' => $name, 'stop_letter' => null, 'towards' => null]);
}

it('takes the organiser of a new household to the setup, and nobody else', function () {
    makeAdmin();
    app(CurrentHousehold::class)->use(null);
    $people = app(People::class);

    $this->post('/join/'.$people->invite('new@example.com'), PICKED_PASSWORD)->assertRedirect('/setup');
    auth()->logout();
    $household = $people->withEmail('new@example.com')['household'];
    $this->post('/join/'.$people->invite('gran@example.com', $household), PICKED_PASSWORD)->assertRedirect('/dashboard');
    auth()->logout();

    // A new sign-in link once there is something saved.
    app(CurrentHousehold::class)->during($household, fn () => addStop('490000007F', 'Angel Station'));
    $this->post('/join/'.$people->inviteAgain($people->withEmail('new@example.com')['id']), PICKED_PASSWORD)->assertRedirect('/dashboard');
});

it('offers the setup on the dashboard until something is saved', function () {
    $this->actingAs(makeAdmin());
    Livewire::withoutLazyLoading()->test(DashboardTravel::class)->assertSee('Set up in 3 steps');

    app(SchoolStore::class)->saveSettings(schoolSettings(['stops' => [], 'periods' => []]));
    Livewire::withoutLazyLoading()->test(DashboardTravel::class)->assertDontSee('Set up in 3 steps')->assertSee('Add a bus stop');
});

it('saves the school, with the terms that were looked up', function () {
    $this->actingAs(makeAdmin());
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(Setup::class)
        ->dispatch('term-dates-found', terms: [['start' => '2027-01-04', 'end' => '2027-03-25', 'warning' => 'Check this one.']], closed: ['2027-01-22'])
        ->assertSee('4 Jan 2027 to 25 Mar 2027')
        ->assertSee('Check this one.')
        ->set('finish', '15:30')
        ->call('saveSchool')
        ->assertHasNoErrors()
        ->assertSet('step', 2);

    $settings = app(SchoolStore::class)->rawSettings();
    expect($settings['normal_finish'])->toBe('15:30')
        // Earlier terms and days off stay.
        ->and(array_column($settings['terms'], 'start'))->toBe(['2026-09-02', '2026-11-02', '2027-01-04'])
        ->and($settings['closed'])->toBe(['2026-10-12', '2027-01-22'])
        ->and($settings['class'])->toBe('Reception');
});

it('will not go on with a finish time that is not one', function () {
    $this->actingAs(makeAdmin());

    Livewire::test(Setup::class)->set('finish', '')->call('saveSchool')->assertHasErrors('finish')->assertSet('step', 1);

    expect(app(SchoolStore::class)->rawSettings())->toBeNull();
});

it('saves a trip out and a trip home', function () {
    $this->actingAs(makeAdmin());
    $out = addStop('490000007F', 'Angel Station');
    app(TrainStore::class)->add(new Journey(new Station('KGX', 'London Kings Cross'), new Station('CBG', 'Cambridge')));

    Livewire::test(Setup::class)
        ->call('goTo', 3)
        ->assertSet('trips.out.travel', "stop:{$out}")
        ->assertSet('trips.home.start', '15:15')
        ->assertSet('trips.home.end', '16:15')
        ->set('trips.home.travel', 'journey:kgx-cbg')
        ->call('saveTrips')
        ->assertHasNoErrors()
        ->assertSee('Your dashboard is ready');

    $periods = app(SchoolStore::class)->settings()->periods;
    expect($periods[0])->toMatchArray(['start' => '08:00', 'end' => '09:00', 'view' => ReaderView::Buses, 'stop' => $out, 'follows_finish' => false])
        ->and($periods[1])->toMatchArray(['start' => '15:15', 'end' => '16:15', 'view' => ReaderView::Trains, 'journey' => 'kgx-cbg', 'follows_finish' => true]);
});

it('finishes without any trips', function () {
    $this->actingAs(makeAdmin());

    Livewire::test(Setup::class)->call('goTo', 3)->call('saveTrips')->assertSet('step', 4);

    expect(app(SchoolStore::class)->rawSettings())->toBeNull();
});

it('explains what is wrong with a trip and saves nothing', function (array $changes, string $error) {
    $this->actingAs(makeAdmin());
    addStop('490000007F', 'Angel Station');
    addStop('490000129E', 'Holborn Station');

    Livewire::test(Setup::class)->call('goTo', 3)->set($changes)->call('saveTrips')->assertHasErrors($error)->assertSet('step', 3);

    expect(app(SchoolStore::class)->rawSettings())->toBeNull();
})->with([
    'no time' => [['trips.out.start' => ''], 'trips.out.start'],
    'ends first' => [['trips.out.end' => '07:00'], 'trips.out.end'],
    'overlap' => [['trips.home.start' => '08:30'], 'trips.home.start'],
    'unknown stop' => [['trips.out.travel' => 'stop:nowhere'], 'trips.out.travel'],
]);

it('leaves a day that is already set as it is', function () {
    $this->actingAs(makeAdmin());
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(Setup::class)->call('goTo', 3)->assertSee('already set')->call('saveTrips')->assertSet('step', 4);
    Livewire::test(Setup::class)->call('removeStop', 'out');

    expect(app(SchoolStore::class)->rawSettings()['periods'])->toBe(schoolSettings()['periods'])
        ->and(app(StopList::class)->all())->toHaveKey('out');
});

it('takes back a stop picked by mistake', function () {
    $this->actingAs(makeAdmin());
    $wrong = addStop('490000007F', 'Angel Station');
    $right = addStop('490000129E', 'Holborn Station');

    Livewire::test(Setup::class)->call('removeStop', $wrong)->assertSet('trips.out.travel', "stop:{$right}");

    expect(array_keys(app(StopList::class)->all()))->toBe([$right]);
});
