<?php

use App\Livewire\Reminders;
use App\Livewire\SchoolWeeks;
use App\School\ReminderStore;
use App\School\SchoolStore;
use App\School\ScreenImage;
use App\School\WeekExtraction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function remindOnce(string $title, string $date, ?string $time = null): void
{
    app(ReminderStore::class)->save($title, $time, $date, null, true);
}

function remindWeekly(string $title, string $weekday, bool $schoolDays = true, ?string $time = null): void
{
    app(ReminderStore::class)->save($title, $time, null, $weekday, $schoolDays);
}

function ownOn(string $date, bool $schoolDay = true): array
{
    return array_column(app(ReminderStore::class)->on(CarbonImmutable::parse($date, 'Europe/London'), $schoolDay), 'title');
}

beforeEach(function () {
    // A Friday in term.
    $this->travelTo(CarbonImmutable::parse('2026-10-02 07:00', 'Europe/London'));
    app(SchoolStore::class)->saveSettings(schoolSettings());
    Http::fake(['api.tfl.gov.uk/*' => Http::response([])]);
});

it('adds, changes and removes reminders on the admin page', function () {
    $this->get('/admin/reminders')->assertRedirect('/login');
    $this->actingAs(makeAdmin())->get('/admin/reminders')->assertOk()->assertSee('None yet.');

    $page = Livewire::test(Reminders::class)
        ->set(['title' => '  Bring “the” form ', 'date' => '2026-10-06', 'time' => '14:00'])->call('save')
        ->assertHasNoErrors()->assertSee('Added Bring "the" form.')->assertSet('title', '')
        ->set(['title' => 'PE kit', 'repeats' => 'weekly', 'weekday' => 'thursday'])->call('save')
        ->assertHasNoErrors()
        ->assertSeeInOrder(['Tue 6 Oct 2026', 'Bring "the" form 14:00', 'Every Thursday', 'PE kit', 'School days only']);

    $page->call('edit', app(ReminderStore::class)->current()[0]['id'])
        ->assertSet('date', '2026-10-06')->assertSet('time', '14:00')
        ->set('time', '15:30')->call('save')
        ->assertSee('form 15:30')->assertDontSee('form 14:00');

    $page->call('remove', app(ReminderStore::class)->current()[0]['id'])->assertDontSee('form 15:30');
    expect(array_column(app(ReminderStore::class)->current(), 'title'))->toBe(['PE kit']);
});

it('refuses what the screen could not show', function (array $fields, string $error) {
    Livewire::actingAs(makeAdmin())->test(Reminders::class)
        ->set($fields + ['title' => 'Something', 'date' => '2026-10-06'])->call('save')->assertHasErrors($error);
    expect(app(ReminderStore::class)->current())->toBe([]);
})->with([
    'no words' => [['title' => ' '], 'title'],
    'too long' => [['title' => str_repeat('a', 61)], 'title'],
    'no day' => [['date' => ''], 'date'],
    'a day gone by' => [['date' => '2026-10-01'], 'date'],
    'not a weekday' => [['repeats' => 'weekly', 'weekday' => 'someday'], 'weekday'],
    'not a time' => [['time' => '25:00'], 'time'],
]);

it('does not bring back a reminder removed while it was being changed', function () {
    remindOnce('Form', '2026-10-06');
    $id = app(ReminderStore::class)->current()[0]['id'];
    $page = Livewire::actingAs(makeAdmin())->test(Reminders::class)->call('edit', $id);
    app(ReminderStore::class)->remove($id);

    $page->call('save')->assertHasErrors('title');
    expect(app(ReminderStore::class)->current())->toBe([]);
});

it('leaves past days alone when a weekly reminder is changed or removed', function () {
    remindWeekly('PE kit', 'monday');
    $this->travelTo(CarbonImmutable::parse('2026-10-19 08:00', 'Europe/London'));
    $store = app(ReminderStore::class);
    $store->save('Swimming kit', null, null, 'monday', true, $store->current()[0]['id']);

    expect(ownOn('2026-09-28'))->toBe([])
        ->and(ownOn('2026-10-05'))->toBe(['PE kit'])
        ->and(ownOn('2026-10-19'))->toBe(['Swimming kit']);

    $store->remove($store->current()[0]['id']);
    expect(ownOn('2026-10-05'))->toBe(['PE kit'])->and(ownOn('2026-10-19'))->toBe([])->and($store->current())->toBe([]);
});

it('keeps a weekly reminder to school days only when asked', function () {
    remindWeekly('PE kit', 'monday');
    remindWeekly('Bins out', 'monday', schoolDays: false);
    remindWeekly('Swimming', 'saturday');

    expect(ownOn('2026-10-12', false))->toBe(['Bins out'])->and(ownOn('2026-10-10', false))->toBe(['Swimming']);
});

it('shows them with the ones from school emails', function () {
    app(SchoolStore::class)->publish(WeekExtraction::clean(['events' => [['date' => '2026-10-06', 'title' => 'Bring a hat']], 'weekly' => [['weekday' => 'tuesday', 'title' => 'Return book pack']]]), 'x');
    remindOnce('Dentist', '2026-10-06', '14:00');
    remindWeekly('PE kit', 'tuesday');
    remindOnce('Party', '2026-10-10', '11:00');

    $row = fn (string $text) => ['label' => 'Tue 6', 'text' => $text, 'detail' => null, 'style' => 'plain'];
    screenAt('2026-10-06 07:00')->assertJsonPath('heading', 'Today')
        ->assertJsonPath('rows', array_map($row, ['Bring a hat', 'PE kit', 'Dentist 14:00', 'Return book pack']));
    screenAt('2026-10-05 10:00')->assertJsonPath('mode', 'week')->assertJsonPath('rows.4.text', 'Party 11:00');
});

it('shows one on a day off, and the evening before', function () {
    remindOnce('Party', '2026-10-10', '11:00');

    screenAt('2026-10-09 18:00')->assertJsonPath('mode', 'day')->assertJsonPath('heading', 'Tomorrow')
        ->assertJsonPath('subheading', 'Saturday 10 October')
        ->assertJsonPath('rows.0.text', 'Party 11:00')
        ->assertJsonPath('message', 'No school tomorrow. Back Tuesday 13 October.');
    screenAt('2026-10-10 08:30')->assertJsonPath('heading', 'Today')->assertJsonPath('message', 'No school. Back Tuesday 13 October.');
    screenAt('2026-10-11 08:30')->assertJsonPath('mode', 'idle')->assertJsonPath('rows', []);
});

it('shows today and tomorrow together when both have something', function () {
    remindOnce('Lunch with Gran', '2026-10-04');
    remindWeekly('PE kit', 'monday');

    screenAt('2026-10-04 08:30')->assertJsonPath('heading', 'Today and tomorrow')
        ->assertJsonPath('rows.0.label', 'Sun 4')->assertJsonPath('rows.1.label', 'Mon 5')
        ->assertJsonPath('message', null)->assertJsonPath('footer', 'First buses 08:20');
});

it('keeps this evening on the screen until its time has gone', function () {
    remindOnce('Choir', '2026-10-05', '18:30');
    remindOnce('PE kit', '2026-10-05');

    screenAt('2026-10-05 17:00')->assertJsonPath('heading', 'Today and tomorrow')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.text', 'Choir 18:30');
    screenAt('2026-10-05 19:00')->assertJsonPath('heading', 'Tomorrow')->assertJsonPath('rows', []);
});

it('still shows them when no term is left', function () {
    remindOnce('Dentist', '2026-12-19', '14:00');

    screenAt('2026-12-19 08:30')->assertJsonPath('rows.0.text', 'Dentist 14:00')->assertJsonPath('message', 'No school. Add the next term dates on the website.');
});

it('stops at days with one when paging through the days', function () {
    remindWeekly('Swimming', 'saturday');

    screenAt('2026-10-09 10:00')->assertJsonPath('next', '2026-10-10');
});

it('shows them in the school week they belong to', function () {
    remindOnce('Dentist', '2026-10-06', '14:00');

    Livewire::actingAs(makeAdmin())->test(SchoolWeeks::class)->set('date', '2026-10-06')->assertSeeInOrder(['Tue 6 Oct', 'Dentist 14:00', 'your reminder']);
});

it('draws them in the picture on every kind of day', function (string $time) {
    remindOnce('Dentist', '2026-10-06', '14:00');
    remindOnce('Party', '2026-10-10', '11:00');
    $screen = screenAt($time)->json();
    $without = app(ScreenImage::class)->png(['rows' => []] + $screen);

    expect($screen['image'])->toBeString()->not->toBe(base64_encode($without));
})->with(['the day itself' => '2026-10-06 07:00', 'the evening before' => '2026-10-05 19:00', 'the week' => '2026-10-05 10:00', 'a day off' => '2026-10-10 09:00']);

it('stops a weekly reminder after its last day', function () {
    $page = Livewire::actingAs(makeAdmin())->test(Reminders::class)
        ->set(['title' => 'Swimming bag', 'repeats' => 'weekly', 'weekday' => 'monday', 'lastDay' => '2026-10-01'])
        ->call('save')->assertHasErrors('lastDay')
        ->set('lastDay', '2026-10-19')->call('save')->assertHasNoErrors()
        ->assertSee('Until Mon 19 Oct 2026');
    $page->call('edit', app(ReminderStore::class)->current()[0]['id'])->assertSet('lastDay', '2026-10-19');

    expect(ownOn('2026-10-19'))->toBe(['Swimming bag'])->and(ownOn('2026-11-02'))->toBe([]);
    $this->travelTo(CarbonImmutable::parse('2026-10-20 08:00', 'Europe/London'));
    expect(app(ReminderStore::class)->current())->toBe([])->and(ownOn('2026-10-05'))->toBe(['Swimming bag']);
});
