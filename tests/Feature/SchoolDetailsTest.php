<?php

use App\Livewire\SchoolDetails;
use App\Livewire\SchoolSenders;
use App\School\SchoolStore;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
});

it('sets the school up from nothing', function () {
    Livewire::test(SchoolDetails::class)
        ->assertDontSee('You have changes to save.')
        ->call('addRow', 'terms')
        ->set('form.terms.0', ['start' => '2027-01-04', 'end' => '2027-02-12'])
        ->call('addRow', 'closed')
        ->set('form.closed.0.date', '2027-01-22')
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

    Livewire::test(SchoolDetails::class)->set('form.class', 'Year 1')->call('removeRow', 'terms', 1)->call('save')->assertHasNoErrors();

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
