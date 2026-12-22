<?php

use App\Livewire\SchoolDetails;
use App\Livewire\SchoolSenders;
use App\School\SchoolStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/London'));
    Http::fake(['www.gov.uk/bank-holidays.json' => Http::response(['england-and-wales' => ['events' => [['title' => 'Early May bank holiday', 'date' => '2027-05-03']]]])]);
    $this->actingAs(makeAdmin());
});

it('sets the school up from nothing', function () {
    Livewire::test(SchoolDetails::class)
        ->assertDontSee('You have changes to save.')
        ->call('addTerm')
        ->set('form.terms.0', ['start' => '2027-01-04', 'end' => '2027-02-12'])
        ->set('dayOff', '2027-01-22')
        ->call('addDayOff')
        ->assertHasNoErrors()
        ->assertSee('You have changes to save.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Saved.');

    $settings = app(SchoolStore::class)->settings();

    expect($settings->terms)->toBe([['start' => '2027-01-04', 'end' => '2027-02-12']])->and($settings->closed)->toBe(['2027-01-22']);
});

it('leaves the timeline, senders and stops alone', function () {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings());

    Livewire::test(SchoolDetails::class)->set('form.class', 'Year 1')->call('removeTerm', 1)->call('save')->assertHasNoErrors();

    $terms = [schoolSettings()['terms'][0]];
    expect($store->rawSettings())->toEqual(schoolSettings(['class' => 'Year 1', 'terms' => $terms]));
});

it('puts each problem next to its field and saves nothing', function () {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings());
    $before = $store->rawSettings();

    Livewire::test(SchoolDetails::class)
        ->set('form.terms.0.end', '2026-01-01')
        ->set('form.closed.0.date', 'soon')
        ->call('save')
        ->assertHasErrors(['form.terms.0.end', 'form.closed.0.date'])
        ->assertSet('editing', 0)
        ->assertSee('A term cannot end before it starts.')
        ->assertSee('Not saved.');

    expect($store->rawSettings())->toBe($before);
});

it('saves who can send emails from the emails page', function () {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings());
    $this->get('/admin/emails')->assertOk()->assertSeeLivewire(SchoolSenders::class);

    Livewire::test(SchoolSenders::class)
        ->assertSet('senders', "school.test\nme@home.test")
        ->set('senders', "school.test\n other.test, me@home.test")
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Saved.')
        ->set('senders', str_repeat('a', 201))
        ->call('save')
        ->assertHasErrors('senders');

    expect($store->rawSettings())->toEqual(schoolSettings(['allowed_senders' => ['school.test', 'other.test', 'me@home.test']]));
});

it('turns a school day into a day off and back', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(SchoolDetails::class)
        ->call('toggleDay', '2026-11-20')
        ->assertSet('form.closed', [['date' => '2026-10-12'], ['date' => '2026-11-20']])
        ->assertSee('Friday 20 November, day off')
        ->call('toggleDay', '2026-11-20')
        ->assertSet('form.closed', [['date' => '2026-10-12']])
        // A weekend, a holiday and nonsense change nothing.
        ->call('toggleDay', '2026-11-21')
        ->call('toggleDay', '2026-10-28')
        ->call('toggleDay', 'x')
        ->assertDontSee('You have changes to save.');
});

it('says why a day cannot be added as a day off', function (string $date, string $problem) {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(SchoolDetails::class)->set('dayOff', $date)->call('addDayOff')->assertSee($problem)->assertDontSee('You have changes to save.');
})->with([['', 'Pick a date.'], ['2026-11-21', 'a weekend'], ['2026-10-28', 'not in a term']]);

it('undoes every change since the last save', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(SchoolDetails::class)
        ->call('addTerm')
        ->call('toggleDay', '2026-11-20')
        ->assertSee('Undo all changes')
        ->call('revert')
        ->assertSet('editing', null)
        ->assertDontSee('Undo all changes');
});

it('follows a term to its school year', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(SchoolDetails::class)
        ->assertSee('2026 to 2027')
        ->call('addTerm')
        ->set('form.terms.2.start', '0202-09-01')
        ->assertSet('year', 2026)
        ->set('form.terms.2.start', '2027-09-01')
        ->assertSet('year', 2027)
        ->assertSee('Term without both dates yet')
        ->set('form.terms.2.end', '2027-10-22')
        ->assertDontSee('Term without both dates yet')
        ->assertSee('Autumn term');
});

it('shows the page without bank holiday names when GOV.UK is down', function () {
    Http::swap(new Factory);
    Http::fake(['www.gov.uk/*' => Http::response('', 500)]);

    $this->get('/admin/school')->assertOk();
    $this->get('/admin/school')->assertOk();

    Http::assertSentCount(1);
});
