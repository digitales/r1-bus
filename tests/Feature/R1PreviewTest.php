<?php

use App\Enums\Slot;
use App\Livewire\Overview;
use App\Livewire\R1Preview;
use App\Livewire\ReaderPreview;
use App\School\SchoolStore;
use App\Services\DeviceToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
    // A Wednesday, between the two windows.
    $this->travelTo(CarbonImmutable::parse('2026-10-28 11:00', 'Europe/London'));
});

it('shows the R1 page now until a time is picked', function () {
    saveStop(Slot::Morning, '490000007F', 'Angel Station');

    $this->get('/admin/r1/preview')->assertOk()->assertSeeLivewire(R1Preview::class);
    Livewire::test(R1Preview::class)
        ->assertSee('Now, Wednesday 28 October 2026, 11:00')
        ->assertSee('Next buses, Wed 28 Oct, 14:30')
        ->assertSeeInOrder(['06:30', 'Morning buses, Angel Station', '09:00', 'Outside hours', '14:30', 'Afternoon buses, no outward stop set', '15:30'])
        ->assertSee(json_encode(route('r1.preview.arrivals')))
        ->call('show', '2026-10-29', '07:00')
        ->assertDontSee('Now, ')
        ->assertSee(json_encode(route('r1.preview.arrivals', ['at' => '2026-10-29T07:00'])))
        ->assertSee('the ones due now, not at 07:00');
});

it('writes the page into the frame, as the host refuses framed pages, without the R1 link', function (string $path) {
    $token = app(DeviceToken::class)->current();

    $this->get($path)->assertOk()->assertSee('<iframe', false)->assertSee('srcdoc="&lt;!DOCTYPE html&gt;', false)->assertDontSee($token);
})->with(['/admin/r1/preview', '/admin']);

it('has no changes on a weekend', function () {
    Livewire::test(R1Preview::class)
        ->call('show', '2026-10-31', '08:00')
        ->assertSee('The R1 only shows buses on weekdays')
        ->assertSee('Next buses, Mon 2 Nov, 06:30');
});

it('answers for the time asked about, with the buses due now', function () {
    saveStop(Slot::Morning, '490000007F', 'Angel Station');
    Http::fake(['api.tfl.gov.uk/StopPoint/490000007F/Arrivals*' => Http::response([tflPrediction('73', 'Stoke Newington', now()->addMinutes(6))])]);

    $this->getJson('/admin/r1/arrivals')->assertJsonPath('state', 'outside_window')->assertJsonPath('next_window_label', 'Next check 14:30');
    $this->getJson('/admin/r1/arrivals/2026-10-30T18:00')->assertJsonPath('state', 'outside_window')->assertJsonPath('next_window_label', 'Back Monday 06:30');
    $this->getJson('/admin/r1/arrivals/2026-10-29T07:00?direction=outward')
        ->assertJsonPath('state', 'live')
        ->assertJsonPath('arrivals.0.minutes', 6)
        ->assertJsonPath('fetched_label', '11:00')
        ->assertJsonPath('stale', false);
});

it('refuses a time that is not one, and visitors', function () {
    $this->getJson('/admin/r1/arrivals/2026-13-45T99:99')->assertNotFound();
    auth()->logout();
    $this->getJson('/admin/r1/arrivals')->assertUnauthorized();
    $this->get('/admin/r1/preview')->assertRedirect('/login');
});

it('previews both screens at a picked time on the overview', function () {
    haveDevices();
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(Overview::class)
        ->assertSee('On your devices now')
        ->call('show', '2026-10-05', '10:00')
        ->assertDontSee('On your devices now')
        ->assertSee('On your devices, Monday 5 October 2026, 10:00')
        ->assertSee(json_encode(route('r1.preview.arrivals', ['at' => '2026-10-05T10:00'])))
        ->assertSee(route('r1.preview', ['date' => '2026-10-05', 'time' => '10:00']))
        ->call('now')
        ->assertSee('On your devices now');

    Livewire::withoutLazyLoading()->test(ReaderPreview::class, ['moment' => '2026-10-05 10:00'])
        ->assertSee('Week of 5 October')
        ->assertSee('Updated 10:00');
});
