<?php

use App\Livewire\SchoolEmails;
use App\Livewire\SchoolWeeks;
use App\School\SchoolStore;
use App\School\WeekExtraction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Keep an email and approve it, the way the review page would.
 */
function approveEmail(string $id, string $sent, array $extraction, string $text = 'The words of the email'): void
{
    $store = app(SchoolStore::class);

    if ($store->email($id) === null) {
        $store->saveEmail([
            'id' => $id, 'from' => 'office@school.test', 'subject' => "Letter {$id}", 'text' => $text,
            'sent_at' => CarbonImmutable::parse($sent.' 15:00', 'Europe/London')->getTimestamp(), 'received_at' => now()->getTimestamp(),
            'attachments' => 0, 'status' => 'review', 'problem' => null, 'extraction' => null,
        ]);
    }

    $store->publish(WeekExtraction::clean($extraction), $id);
}

function remindersOn(string $date): array
{
    return array_column(app(SchoolStore::class)->remindersOn(CarbonImmutable::parse($date, 'Europe/London')), 'title');
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-02 15:01', 'Europe/London'));
    app(SchoolStore::class)->saveSettings(schoolSettings());
});

it('ties an email to the weeks it is about, not the week it came', function (array $extraction, array $weeks) {
    approveEmail('a', '2026-10-02', $extraction);

    expect(app(SchoolStore::class)->sources()['a'])->toMatchArray(['subject' => 'Letter a', 'weeks' => $weeks]);
})->with([
    'the week it describes' => [['week_commencing' => '2026-10-05', 'book' => ['text' => 'A made-up book']], ['2026-10-05']],
    'and the weeks of its dates' => [['week_commencing' => '2026-10-05', 'events' => [['date' => '2026-10-20', 'title' => 'Trip'], ['date' => '2026-10-09', 'title' => 'Cake sale']]], ['2026-10-05', '2026-10-19']],
    'only dates' => [['events' => [['date' => '2026-11-05', 'title' => 'Fireworks']]], ['2026-11-02']],
    'neither' => [['weekly' => [['weekday' => 'monday', 'title' => 'PE kit']]], ['2026-09-28']],
]);

it('shows each day of a past week and the emails it came from', function () {
    approveEmail('a', '2026-10-02', [
        'week_commencing' => '2026-10-05',
        'book' => ['text' => 'A made-up book'],
        'events' => [['date' => '2026-10-06', 'title' => 'Bring a hat', 'detail' => 'Named'], ['date' => '2026-10-14', 'title' => 'Another week']],
        'weekly' => [['weekday' => 'wednesday', 'title' => 'Return book pack']],
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'Europe/London'));

    $this->get('/admin/weeks')->assertRedirect('/login');
    Livewire::actingAs(makeAdmin())->test(SchoolWeeks::class)
        ->assertSee('Week of 16 November 2026')
        ->set('date', '2026-10-07')
        ->assertSee('Week of 5 October 2026')
        ->assertSeeInOrder(['Mon 5 Oct', 'Nothing extra', 'Tue 6 Oct', 'Bring a hat', 'Named', 'Wed 7 Oct', 'Return book pack', 'every week', 'A made-up book', 'Letter a', 'Sent Fri 2 Oct 2026', 'The words of the email'])
        ->assertDontSee('Another week')
        ->set('date', '2026-10-12')
        ->assertSeeInOrder(['Mon 12 Oct', 'No school', 'Wed 14 Oct', 'Another week']);
    $this->get('/admin/weeks?date=2026-10-07')->assertOk()->assertSee('Week of 5 October 2026');
    $this->get('/admin/weeks?date=rubbish')->assertOk()->assertSee('Week of 16 November 2026');
});

it('keeps the week and its email\'s subject after the text is deleted', function () {
    approveEmail('a', '2026-10-02', ['week_commencing' => '2026-10-05', 'book' => ['text' => 'A made-up book']]);
    $this->travel(91)->days();

    Livewire::actingAs(makeAdmin())->test(SchoolWeeks::class, ['date' => '2026-10-05'])
        ->assertSeeInOrder(['A made-up book', 'Letter a', 'Text deleted'])
        ->assertDontSee('The words of the email');
    expect(app(SchoolStore::class)->emails())->toBe([]);
});

it('keeps the link when the email is deleted by hand', function () {
    approveEmail('a', '2026-10-02', ['week_commencing' => '2026-10-05', 'book' => ['text' => 'A made-up book']]);
    app(SchoolStore::class)->deleteEmail('a');

    expect(app(SchoolStore::class)->sources()['a']['weeks'])->toBe(['2026-10-05']);
});

it('leaves past days alone when a weekly reminder is removed', function () {
    $rule = ['weekly' => [['weekday' => 'wednesday', 'title' => 'Return book pack']]];
    approveEmail('a', '2026-10-02', $rule);
    $id = app(SchoolStore::class)->weekly()[0]['id'];
    $this->travelTo(CarbonImmutable::parse('2026-10-14 08:00', 'Europe/London'));
    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)->call('removeWeekly', $id);

    expect(remindersOn('2026-09-30'))->toBe([])
        ->and(remindersOn('2026-10-07'))->toBe(['Return book pack'])
        ->and(remindersOn('2026-10-14'))->toBe([])
        ->and(app(SchoolStore::class)->weekly())->toBe([]);

    $this->travelTo(CarbonImmutable::parse('2026-11-06 08:00', 'Europe/London'));
    approveEmail('b', '2026-11-06', $rule);
    expect(remindersOn('2026-10-07'))->toBe(['Return book pack'])
        ->and(remindersOn('2026-11-04'))->toBe([])
        ->and(remindersOn('2026-11-11'))->toBe(['Return book pack']);
});

it('moves everything when an email is approved again for another week', function () {
    $extraction = [
        'week_commencing' => '2026-10-05',
        'book' => ['text' => 'A made-up book'],
        'events' => [['date' => '2026-10-06', 'title' => 'Bring a hat']],
        'weekly' => [['weekday' => 'monday', 'title' => 'PE kit']],
    ];
    approveEmail('a', '2026-10-02', $extraction);
    approveEmail('b', '2026-10-03', ['week_commencing' => '2026-10-05', 'maths' => ['text' => 'Counting']]);
    approveEmail('a', '2026-10-02', ['week_commencing' => '2026-10-19', 'events' => [['date' => '2026-10-20', 'title' => 'Bring a hat']], 'weekly' => []] + $extraction);

    $store = app(SchoolStore::class);
    expect($store->weeks()['2026-10-05'])->not->toHaveKey('book')->toHaveKey('maths')
        ->and($store->weeks()['2026-10-19']['book']['text'])->toBe('A made-up book')
        ->and(array_column($store->events(), 'date'))->toBe(['2026-10-20'])
        ->and($store->weekly())->toBe([])
        ->and($store->sources()['a']['weeks'])->toBe(['2026-10-19'])
        ->and($store->sources()['b']['weeks'])->toBe(['2026-10-05']);
});

it('links emails approved before this was kept', function () {
    approveEmail('a', '2026-10-02', ['week_commencing' => '2026-10-05', 'book' => ['text' => 'A made-up book']]);
    $data = json_decode(Storage::disk('local')->get('school.json'), true);
    unset($data['sources']);
    Storage::disk('local')->put('school.json', json_encode($data));
    cache()->flush();

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)->assertSeeInOrder(['Letter a', 'About the week of', '5 Oct']);
    $this->travel(91)->days();
    app(SchoolStore::class)->pruneEmails();
    expect(app(SchoolStore::class)->sources()['a']['weeks'])->toBe(['2026-10-05']);
});

/**
 * The titles shown on all of these days.
 */
function shownOn(string ...$dates): array
{
    return array_merge(...array_map(remindersOn(...), $dates));
}

it('keeps past weeks when an approved email is opened again and its weekly reminder changed', function () {
    $rule = ['weekday' => 'wednesday', 'title' => 'Return book pack'];
    approveEmail('a', '2026-10-02', ['weekly' => [$rule]]);
    $this->travelTo(CarbonImmutable::parse('2026-10-14 08:00', 'Europe/London'));

    // Moved to Thursdays, and then given an end, on the same day.
    approveEmail('a', '2026-10-02', ['weekly' => [['weekday' => 'thursday'] + $rule]]);
    approveEmail('a', '2026-10-02', ['weekly' => [['weekday' => 'thursday', 'last_day' => '2026-10-22'] + $rule]]);

    expect(remindersOn('2026-10-07'))->toBe(['Return book pack'])
        ->and(shownOn('2026-10-08', '2026-10-14'))->toBe([])
        ->and(remindersOn('2026-10-15'))->toBe(['Return book pack'])
        ->and(remindersOn('2026-10-22'))->toBe(['Return book pack'])
        ->and(remindersOn('2026-11-05'))->toBe([]);

    // Extending it after it stopped does not fill in the weeks between.
    $this->travelTo(CarbonImmutable::parse('2026-11-10 08:00', 'Europe/London'));
    expect(app(SchoolStore::class)->weekly())->toBe([]);
    approveEmail('a', '2026-10-02', ['weekly' => [['weekday' => 'thursday'] + $rule]]);
    expect(remindersOn('2026-10-22'))->toBe(['Return book pack'])
        ->and(remindersOn('2026-11-05'))->toBe([])
        ->and(remindersOn('2026-11-12'))->toBe(['Return book pack']);
});

it('leaves a weekly reminder alone when the email is approved again without changing it', function () {
    $extraction = ['weekly' => [['weekday' => 'wednesday', 'title' => 'Return book pack']]];
    approveEmail('a', '2026-10-02', $extraction);
    $before = app(SchoolStore::class)->weekly();
    $this->travelTo(CarbonImmutable::parse('2026-10-14 08:00', 'Europe/London'));
    approveEmail('a', '2026-10-02', $extraction + ['events' => [['date' => '2026-10-20', 'title' => 'Trip']]]);

    expect(app(SchoolStore::class)->weekly())->toBe($before)->and(remindersOn('2026-10-07'))->toBe(['Return book pack']);
});

it('corrects a weekly reminder outright on the day it was first approved', function () {
    approveEmail('a', '2026-09-04', ['weekly' => [['weekday' => 'wednesday', 'title' => 'Return book pack']]]);
    approveEmail('a', '2026-09-04', ['weekly' => [['weekday' => 'thursday', 'title' => 'Return book pack']]]);

    expect(shownOn('2026-09-09', '2026-10-07'))->toBe([])->and(shownOn('2026-09-10', '2026-10-08'))->toHaveCount(2);
});

it('lets a later email end a weekly reminder, but not drop its end by staying silent', function () {
    $rule = ['weekday' => 'wednesday', 'title' => 'Return book pack'];
    approveEmail('a', '2026-10-02', ['weekly' => [$rule]]);
    $this->travelTo(CarbonImmutable::parse('2026-10-09 08:00', 'Europe/London'));
    approveEmail('b', '2026-10-09', ['weekly' => [['last_day' => '2026-10-14'] + $rule]]);
    approveEmail('c', '2026-10-09', ['weekly' => [$rule]]);

    expect(shownOn('2026-10-07', '2026-10-14', '2026-10-21'))->toHaveCount(2)->and(remindersOn('2026-10-21'))->toBe([]);

    // Taking the end off again in the email that gave it.
    approveEmail('b', '2026-10-09', ['weekly' => [$rule]]);
    expect(shownOn('2026-10-07', '2026-10-14', '2026-10-21'))->toHaveCount(3);
});

it('keeps weekly reminders approved before last days were kept', function () {
    approveEmail('a', '2026-10-02', ['weekly' => [['weekday' => 'wednesday', 'title' => 'Return book pack']]]);
    $data = json_decode(Storage::disk('local')->get('school.json'), true);
    unset($data['emails']['a']['approved_on']);

    foreach (['time', 'detail', 'last_day'] as $key) {
        unset($data['emails']['a']['extraction']['weekly'][0][$key], $data['weekly'][array_key_first($data['weekly'])][$key]);
    }
    Storage::disk('local')->put('school.json', json_encode($data));
    cache()->flush();
    $this->travelTo(CarbonImmutable::parse('2026-10-14 08:00', 'Europe/London'));

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)
        ->assertSee('Return book pack')
        ->call('open', 'a')
        ->set('form.weekly.0.weekday', 'friday')
        ->set('form.weekly.0.last_day', '2026-10-23')
        ->call('approve')->assertHasNoErrors()
        ->assertSee('until Fri 23 Oct');
    expect(remindersOn('2026-10-07'))->toBe(['Return book pack'])
        ->and(remindersOn('2026-10-09'))->toBe([])
        ->and(remindersOn('2026-10-16'))->toBe(['Return book pack'])
        ->and(remindersOn('2026-10-21'))->toBe([]);
});
