<?php

use App\Enums\ReaderView;
use App\Livewire\DayTimeline;
use App\School\SchoolStore;
use App\Services\StopList;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
});

it('saves the blocks and leaves the other settings alone', function () {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings(['note' => 'kept']));

    Livewire::test(DayTimeline::class)
        ->assertDontSee('You have changes to save.')
        ->set('form.periods.0.end', '08:55')
        ->assertSee('You have changes to save.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Saved.');

    // The form always writes these, which are optional in the JSON.
    $expected = schoolSettings(['note' => 'kept']);
    $expected['periods'][0]['end'] = '08:55';
    $expected['periods'] = array_map(fn (array $period) => $period + ['follows_finish' => false, 'view' => 'buses', 'check_minutes' => null, 'journey' => null, 'every_day' => false], $expected['periods']);

    expect($store->rawSettings())->toEqual($expected);
});

it('keeps the shared stops when the timeline is saved', function () {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings());
    $page = Livewire::test(DayTimeline::class);

    // Changed on the bus times page while this one is open.
    app(StopList::class)->save(['out' => ['heading' => 'To town'] + app(StopList::class)->all()['out']]);
    $page->set('form.periods.0.end', '08:55')->call('save')->assertHasNoErrors()->assertSee('To town');

    expect($store->settings()->stops['out']['heading'])->toBe('To town');
});

it('adds a block to an empty timeline, with a stop when there is one', function () {
    haveDevices();
    Livewire::test(DayTimeline::class)->call('addBlock', '08:20', '09:00')->assertSet('form.periods.0.view', 'week');

    app(StopList::class)->add(['naptan_id' => '490000007F', 'name' => 'Angel Station', 'stop_letter' => 'F', 'towards' => 'Holborn']);

    Livewire::test(DayTimeline::class)->call('addBlock', '08:20', '09:00')->call('save')->assertHasNoErrors();

    expect(app(SchoolStore::class)->settings()->periods)->toBe([
        ['start' => '08:20', 'end' => '09:00', 'view' => ReaderView::Buses, 'stop' => 'angel-station', 'journey' => null, 'follows_finish' => false, 'every_day' => false, 'check_minutes' => null],
    ]);
});

it('removes a block', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(DayTimeline::class)->set('selected', 1)->call('removeBlock', 1)->assertSet('selected', null)->call('save')->assertHasNoErrors();

    expect(array_column(app(SchoolStore::class)->settings()->periods, 'start'))->toBe(['08:20', '14:30', '15:15']);
});

it('saves what a block shows and how often the reader checks', function () {
    haveDevices();
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::test(DayTimeline::class)
        ->call('addBlock', '12:00', '13:00')
        ->assertSet('selected', 4)
        ->set('form.periods.4.view', 'today')
        ->set('form.periods.4.check_minutes', '20')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('every 20 min');

    expect(app(SchoolStore::class)->settings()->periods[2])->toBe([
        'start' => '12:00', 'end' => '13:00', 'view' => ReaderView::Today, 'stop' => null, 'journey' => null, 'follows_finish' => false, 'every_day' => false, 'check_minutes' => 20,
    ]);
});

it('fills the gaps in the timeline with what the reader would show', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    $page = Livewire::test(DayTimeline::class);
    $gaps = fn () => array_map(fn (array $gap) => [$gap['start'], $gap['end'], $gap['label']], $page->viewData('timeline')['gaps']);

    expect($gaps())->toBe([[420, 500, 'What today needs'], [570, 870, 'School week'], [960, 1200, 'What is next']]);

    $page->set('form.periods.3.end', '20:30');
    expect($gaps())->toBe([[420, 500, 'What today needs'], [570, 870, 'School week'], [1230, 1260, 'What is next']]);
});

it('opens a block that cannot be saved', function (array $change, string $field) {
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings());
    $before = $store->rawSettings();
    $page = Livewire::test(DayTimeline::class);

    foreach ($change as $name => $value) {
        $page->set("form.periods.1.{$name}", $value);
    }

    $page->call('save')->assertHasErrors("form.periods.1.{$field}")->assertSet('selected', 1);
    expect($store->rawSettings())->toBe($before);
})->with([
    'overlap' => [['start' => '08:50'], 'start'],
    'backwards' => [['end' => '08:00'], 'end'],
    'half typed' => [['end' => ''], 'end'],
    'an interval the reader cannot keep' => [['check_minutes' => '7'], 'check_minutes'],
    'a view that does not exist' => [['view' => 'films'], 'view'],
]);
