<?php

use App\Livewire\ReaderTimeline;
use App\School\SchoolStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
    app(SchoolStore::class)->saveSettings(schoolSettings());
    Http::fake(['api.tfl.gov.uk/*' => Http::response([])]);
    $this->travelTo(CarbonImmutable::parse('2026-10-28 11:00', 'Europe/London'));
});

it('shows now until a time is picked, and goes back to it', function () {
    Livewire::test(ReaderTimeline::class)
        ->assertSee('Now, Wednesday 28 October 2026, 11:00')
        ->assertSee('Back Monday 2 November')
        ->call('show', '2026-10-05', '10:00')
        ->assertDontSee('Now, ')
        ->assertSee('Week of 5 October')
        ->call('now')
        ->assertSee('Back Monday 2 November');
});

it('lists the changes of a school day and says the buses are live', function () {
    Livewire::test(ReaderTimeline::class)
        ->call('show', '2026-10-05', '08:20')
        ->assertSeeInOrder(['07:00', 'What today needs', '08:20', 'To Holborn', '09:00', 'To Angel', '09:30', 'School week', '14:30', '15:15', '16:00', 'What is next'])
        ->assertSee('the buses due now, not at 08:20');
});

it('moves to the next school day and steps in minutes', function () {
    Livewire::test(ReaderTimeline::class)
        ->assertSee('Next school day, Mon 2 Nov')
        ->call('show', '2026-10-05', '23:50')
        ->call('step', 15)
        ->assertSet('date', '2026-10-06')
        ->assertSet('time', '00:05');
});

it('copes with a half typed date or a strange address', function (string $date, string $time) {
    Livewire::withQueryParams(['date' => $date, 'time' => $time])->test(ReaderTimeline::class)->assertOk()->assertSee('October 2026');
})->with([['', '10:00'], ['2026-13-45', '99:99'], ['<b>', 'x']]);

it('works before anything is set up', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings(['terms' => []]));

    $this->get('/admin/preview')->assertOk()->assertSee('Not set up yet')->assertSee('None. This is not a school day');
});

it('names the blocks that show something other than buses', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings(['periods' => [
        ['start' => '06:30', 'end' => '08:20', 'view' => 'week'],
        ['start' => '08:20', 'end' => '09:00', 'stop' => 'out'],
    ]]));

    Livewire::test(ReaderTimeline::class)
        ->call('show', '2026-10-05', '06:30')
        ->assertSeeInOrder(['06:30', 'School week', '08:20', 'To Holborn', '09:00', 'What is next']);
    $this->travelTo(CarbonImmutable::parse('2026-10-05 07:00', 'Europe/London'));
    $this->get('/admin')->assertOk()->assertSeeInOrder(['06:30 to 08:20', 'School week', '08:20 to 09:00', 'To Holborn, from Angel Station']);
});
