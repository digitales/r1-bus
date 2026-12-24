<?php

use App\Livewire\SchoolEmails;
use App\School\SchoolStore;
use App\School\WeekExtraction;
use App\Support\NearbyDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:30', 'Europe/London'));
    app(SchoolStore::class)->saveSettings(schoolSettings());
});

it('takes dates up to five years either side of today', function (string $date, bool $near) {
    expect(NearbyDates::include($date))->toBe($near)
        ->and(Validator::make(['date' => $date], ['date' => NearbyDates::rules()])->passes())->toBe($near)
        ->and(Validator::make(['date' => $date.'T23:59'], ['date' => NearbyDates::rules('Y-m-d\TH:i')])->passes())->toBe($near);
})->with([
    ['2021-10-04', false], ['2021-10-05', true], ['2026-10-05', true], ['2031-10-05', true], ['2031-10-06', false], ['0001-01-01', false], ['9999-12-31', false],
]);

it('turns down a far-off day from the reader and the R1 preview', function () {
    $this->withToken(app(SchoolStore::class)->readerToken())->getJson('/api/reader/screen?day=0001-01-01')->assertUnprocessable();
    $this->actingAs(makeAdmin())->get('/admin/r1/arrivals/0001-01-01T08:30')->assertNotFound();
});

it('shows today when the address bar holds a far-off date', function () {
    // A Saturday, so there are no buses to ask about.
    $this->travelTo(CarbonImmutable::parse('2026-10-10 08:30', 'Europe/London'));
    $this->actingAs(makeAdmin());

    $this->get('/admin/preview?date=0001-01-01&time=07:00')->assertOk()->assertSee('Saturday 10 October 2026, 07:00');
    $this->get('/admin/weeks?date=0001-01-01')->assertOk()->assertSee('5 October');
});

it('drops far-off dates from an email, and will not approve one', function () {
    $clean = WeekExtraction::clean(['week_commencing' => '0001-01-01', 'events' => [['date' => '9999-01-01', 'title' => 'Trip'], ['date' => '2026-10-09', 'title' => 'Trip']]]);

    expect($clean['week_commencing'])->toBeNull()->and($clean['events'])->toHaveCount(1);

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)->set('pasted', 'x')->set('pastedDate', '0001-01-01')->call('paste')->assertHasErrors('pastedDate');
});
