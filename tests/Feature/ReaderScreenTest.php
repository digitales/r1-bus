<?php

use App\Enums\TextSize;
use App\School\ReminderStore;
use App\School\SchoolStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

function extraction(array $overrides = []): array
{
    return $overrides + ['week_commencing' => null, 'book' => null, 'phonics' => null, 'maths' => null, 'events' => [], 'weekly' => []];
}

function schoolEvent(string $date, string $title, ?string $time = null, string $kind = 'event', ?string $detail = null): array
{
    return ['date' => $date, 'title' => $title, 'time' => $time, 'detail' => $detail, 'kind' => $kind, 'quote' => null];
}

beforeEach(function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());
    Http::fake(['api.tfl.gov.uk/*' => Http::response([])]);
});

it('needs the reader token', function () {
    $this->getJson('/api/reader/screen')->assertUnauthorized();
    $this->withToken('wrong')->getJson('/api/reader/screen')->assertUnauthorized();
    $this->withToken(app(SchoolStore::class)->readerToken())->getJson('/api/reader/screen')
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
});

it('stops accepting a token once it is regenerated', function () {
    $old = app(SchoolStore::class)->readerToken();
    app(SchoolStore::class)->regenerateReaderToken();

    $this->withToken($old)->getJson('/api/reader/screen')->assertUnauthorized();
});

it('follows the school day', function (string $time, string $mode, string $heading) {
    screenAt($time)->assertOk()->assertJsonPath('mode', $mode)->assertJsonPath('heading', $heading);
})->with([
    'early morning' => ['2026-10-05 07:00', 'day', 'Today'],
    'first buses' => ['2026-10-05 08:20', 'buses', 'To Holborn'],
    'last minute of the first buses' => ['2026-10-05 08:58:59', 'buses', 'To Holborn'],
    'way back' => ['2026-10-05 09:00', 'buses', 'To Angel'],
    'daytime' => ['2026-10-05 09:30', 'week', 'Week of 5 October'],
    'afternoon' => ['2026-10-05 14:30', 'buses', 'To Holborn'],
    'home time' => ['2026-10-05 15:15', 'buses', 'To Angel'],
    'evening' => ['2026-10-05 16:00', 'day', 'Tomorrow'],
    'Friday evening' => ['2026-10-02 18:00', 'idle', 'No school'],
    'Saturday' => ['2026-10-03 08:30', 'idle', 'No school'],
    'Sunday' => ['2026-10-04 08:30', 'day', 'Tomorrow'],
    'half term' => ['2026-10-28 08:30', 'idle', 'No school'],
    'a day off in the settings' => ['2026-10-12 08:30', 'day', 'Tomorrow'],
    'after the last term' => ['2026-12-19 08:30', 'idle', 'No school'],
    'winter time' => ['2026-11-02 08:20', 'buses', 'To Holborn'],
]);

it('shows the bus period to a reader that wakes a minute early', function () {
    screenAt('2026-10-05 08:19:02')->assertJsonPath('mode', 'buses');
    screenAt('2026-10-05 08:18:30')->assertJsonPath('mode', 'day');
});

it('says when school is back', function () {
    screenAt('2026-10-28 08:30')->assertJsonPath('subheading', 'Back Monday 2 November');
    screenAt('2026-12-19 08:30')->assertJsonPath('subheading', 'Add the next term dates on the website.');
});

it('shows the next school day and its week on days off', function () {
    screenAt('2026-10-28 08:30')
        ->assertJsonPath('mode', 'idle')
        ->assertJsonPath('message', 'No school email for that week yet. It shows here once one is approved.')
        ->assertJsonPath('footer', 'First buses 08:20');

    // Approved during the holiday.
    app(SchoolStore::class)->publish(extraction([
        'week_commencing' => '2026-11-02',
        'book' => ['text' => 'A made-up book', 'detail' => null, 'quote' => null],
        'events' => [schoolEvent('2026-11-04', 'Trip'), schoolEvent('2026-11-10', 'The week after')],
        'weekly' => [['weekday' => 'monday', 'title' => 'PE kit', 'detail' => null, 'quote' => null]],
    ]), 'x');

    foreach (['2026-10-28 08:30', '2026-10-30 18:00', '2026-10-31 12:00'] as $dayOff) {
        screenAt($dayOff)
            ->assertJsonPath('mode', 'day')
            ->assertJsonPath('heading', 'Back Monday')
            ->assertJsonPath('subheading', '2 November')
            ->assertJsonPath('message', 'No school until then.')
            ->assertJsonPath('topics.0.text', 'A made-up book')
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.label', 'Mon 2')
            ->assertJsonPath('rows.1.text', 'Trip')
            ->assertJsonPath('footer', 'First buses 08:20')
            ->assertJsonPath('refresh_seconds', 3600);
    }

    screenAt('2026-11-01 12:00')->assertJsonPath('heading', 'Tomorrow')->assertJsonPath('topics.0.text', 'A made-up book')->assertJsonCount(2, 'rows');
    // After an ordinary school day it is tomorrow alone.
    screenAt('2026-11-03 18:00')->assertJsonPath('heading', 'Tomorrow')->assertJsonPath('topics', [])->assertJsonCount(1, 'rows');
});

it('puts your own reminders for a day off before the next school week', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-26 10:00', 'Europe/London'));
    app(ReminderStore::class)->save('Dentist', '14:00', '2026-10-28', null, false);
    app(ReminderStore::class)->save('Swimming', null, '2026-11-02', null, false);

    screenAt('2026-10-28 08:30')
        ->assertJsonPath('heading', 'Today')
        ->assertJsonPath('message', 'No school. Back Monday 2 November.')
        ->assertJsonPath('rows.0.text', 'Dentist 14:00')
        ->assertJsonPath('rows.1.label', 'Mon 2');
    // Tomorrow's reminder is in both lists, and shows once.
    app(ReminderStore::class)->save('Party', null, '2026-11-01', null, false);
    screenAt('2026-11-01 08:30')->assertJsonPath('heading', 'Today and tomorrow')->assertJsonCount(2, 'rows');
});

it('shows only the routes asked for, soonest first', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:30:00', 'Europe/London'));
    Http::swap(new Factory);
    Http::fake(['api.tfl.gov.uk/StopPoint/490000007F/Arrivals*' => Http::response([
        tflPrediction('SL9', 'Heathrow', now()->addMinutes(9)),
        tflPrediction('19', 'Battersea', now()->addMinutes(2)),
        tflPrediction('73', 'Oxford Circus', now()->addMinutes(4)),
    ])]);

    screenAt('2026-10-05 08:30:00')
        ->assertJsonCount(2, 'buses')
        ->assertJsonPath('buses.0', ['route' => '73', 'destination' => 'Oxford Circus', 'due_at' => now()->addMinutes(4)->getTimestamp(), 'minutes' => 4])
        ->assertJsonPath('buses.1.route', 'SL9')
        ->assertJsonPath('subheading', 'Angel Station, Stop F')
        ->assertJsonPath('message', null)
        ->assertJsonPath('refresh_seconds', 60);
});

it('says so when there are no buses or no answer from TfL', function () {
    screenAt('2026-10-05 08:30')->assertJsonPath('message', 'No buses due.');

    Http::swap(new Factory);
    Http::fake(['api.tfl.gov.uk/*' => Http::response('', 502)]);
    screenAt('2026-10-05 09:10')
        ->assertOk()
        ->assertJsonPath('mode', 'buses')
        ->assertJsonPath('message', 'TfL is not answering. Trying again every minute.');
});

it('moves the afternoon buses when school finishes early', function () {
    app(SchoolStore::class)->publish(extraction(['events' => [schoolEvent('2026-12-18', 'School finishes', '13:45', 'early_finish')]]), 'x');

    screenAt('2026-12-18 08:30')->assertJsonPath('heading', 'To Holborn');
    screenAt('2026-12-18 12:58')->assertJsonPath('mode', 'week')->assertJsonPath('footer', 'Next buses 13:00');
    screenAt('2026-12-18 13:00')->assertJsonPath('heading', 'To Holborn');
    screenAt('2026-12-18 13:45')->assertJsonPath('heading', 'To Angel');
    screenAt('2026-12-18 14:30')->assertJsonPath('mode', 'idle');
    screenAt('2026-12-17 13:00')->assertJsonPath('mode', 'week');
});

it('treats an approved closure as a day off', function () {
    app(SchoolStore::class)->publish(extraction(['events' => [schoolEvent('2026-10-06', 'Staff training day', kind: 'closed')]]), 'x');

    screenAt('2026-10-06 08:30')->assertJsonPath('mode', 'day')->assertJsonPath('heading', 'Tomorrow');
    screenAt('2026-10-05 18:00')->assertJsonPath('heading', 'No school')->assertJsonPath('subheading', 'Back Wednesday 7 October');
});

it('shows the week with today in bold and an early finish picked out', function () {
    app(SchoolStore::class)->publish(extraction([
        'week_commencing' => '2026-10-05',
        'book' => ['text' => 'A made-up book', 'detail' => null, 'quote' => null],
        'maths' => ['text' => 'Counting', 'detail' => 'to ten', 'quote' => null],
        'events' => [
            schoolEvent('2026-10-05', 'Gone by'),
            schoolEvent('2026-10-06', 'Bring a hat', detail: 'Named'),
            schoolEvent('2026-10-09', 'Cake sale'),
            schoolEvent('2026-10-09', 'School finishes', '13:45', 'early_finish'),
            schoolEvent('2026-10-13', 'Next week'),
        ],
        'weekly' => [['weekday' => 'wednesday', 'title' => 'Return book pack', 'quote' => null], ['weekday' => 'monday', 'title' => 'PE kit', 'quote' => null]],
    ]), 'x');

    screenAt('2026-10-06 10:00')
        ->assertJsonPath('rows', [
            ['label' => 'Tue 6', 'text' => 'Bring a hat', 'detail' => 'Named', 'style' => 'bold'],
            ['label' => 'Wed 7', 'text' => 'Return book pack', 'detail' => null, 'style' => 'plain'],
            ['label' => 'Fri 9', 'text' => 'School finishes 13:45', 'detail' => null, 'style' => 'alert'],
            ['label' => 'Fri 9', 'text' => 'Cake sale', 'detail' => null, 'style' => 'plain'],
        ])
        ->assertJsonPath('topics', [
            ['key' => 'book', 'label' => 'Focus book', 'text' => 'A made-up book', 'detail' => null],
            ['key' => 'maths', 'label' => 'Maths', 'text' => 'Counting', 'detail' => 'to ten'],
        ])
        ->assertJsonPath('message', null);
});

it('never shows an old week as this one', function () {
    app(SchoolStore::class)->publish(extraction(['week_commencing' => '2026-09-28', 'book' => ['text' => 'Old book', 'detail' => null, 'quote' => null]]), 'x');

    screenAt('2026-10-05 10:00')->assertJsonPath('topics', [])->assertJsonPath('message', 'No school email for this week yet.');
});

it('shows what tomorrow needs in the evening', function () {
    app(SchoolStore::class)->publish(extraction(['weekly' => [['weekday' => 'wednesday', 'title' => 'Return book pack', 'quote' => null]]]), 'x');

    screenAt('2026-10-06 19:00')
        ->assertJsonPath('subheading', 'Wednesday 7 October')
        ->assertJsonPath('rows.0.text', 'Return book pack')
        ->assertJsonPath('footer', 'First buses 08:20');
    screenAt('2026-10-07 19:00')->assertJsonPath('message', 'Nothing extra to bring or remember.');
});

/**
 * Follow the reader through a day, waking only when it is told to.
 *
 * @return array<string, string> the heading at each wake
 */
function wakes(string $date): array
{
    // The reader wakes on whole multiples of the interval, counted from midnight.
    $time = CarbonImmutable::parse($date, 'Europe/London');
    $seen = [];

    while ($time->format('Y-m-d') === $date) {
        app('cache')->store()->flush();
        $screen = screenAt($time->format('Y-m-d H:i:s'))->json();
        $seen[$time->format('H:i')] = $screen['heading'];
        $second = $time->secondsSinceMidnight();
        $time = $time->addSeconds($screen['refresh_seconds'] - $second % $screen['refresh_seconds']);
    }

    return $seen;
}

it('never tells the reader to sleep past a change', function () {
    $seen = wakes('2026-10-05');

    expect($seen['08:20'])->toBe('To Holborn')
        ->and($seen['09:00'])->toBe('To Angel')
        ->and($seen['14:30'])->toBe('To Holborn')
        ->and($seen['15:15'])->toBe('To Angel')
        ->and($seen['16:00'])->toBe('Tomorrow')
        ->and(count($seen))->toBeLessThan(200);
});

it('shows each block and wakes for its start and end, however rarely it checks', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings(['periods' => [
        ['start' => '07:05', 'end' => '08:20', 'view' => 'week', 'check_minutes' => 60],
        ['start' => '08:20', 'end' => '09:00', 'stop' => 'out', 'check_minutes' => 10],
        ['start' => '12:10', 'end' => '12:50', 'view' => 'today', 'check_minutes' => 60],
        ['start' => '12:50', 'end' => '13:25', 'view' => 'tomorrow', 'check_minutes' => 30],
        ['start' => '15:15', 'end' => '16:00', 'stop' => 'back', 'check_minutes' => 60],
        ['start' => '18:35', 'end' => '19:05', 'view' => 'week'],
    ]]));

    $seen = wakes('2026-10-05');

    expect($seen['07:05'])->toBe('Week of 5 October')
        ->and(array_keys(array_filter($seen, fn (string $heading) => $heading === 'To Holborn')))->toBe(['08:20', '08:30', '08:40', '08:50'])
        ->and($seen['09:00'])->toBe('Week of 5 October')
        ->and($seen['12:10'])->toBe('Today')
        ->and($seen['12:50'])->toBe('Tomorrow')
        ->and($seen['13:25'])->toBe('Week of 5 October')
        ->and($seen['15:15'])->toBe('To Angel')
        ->and($seen['16:00'])->toBe('Tomorrow')
        ->and($seen['18:35'])->toBe('Week of 5 October')
        ->and($seen['19:05'])->toBe('Tomorrow');
});

it('lets buses moved by an early finish cover a block that stays', function () {
    $periods = [...schoolSettings()['periods'], ['start' => '09:30', 'end' => '14:30', 'view' => 'week'], ['start' => '13:10', 'end' => '13:20', 'view' => 'today']];
    app(SchoolStore::class)->saveSettings(schoolSettings(['periods' => $periods]));
    app(SchoolStore::class)->publish(extraction(['events' => [schoolEvent('2026-12-18', 'School finishes', '13:45', 'early_finish')]]), 'x');

    screenAt('2026-12-18 13:15')->assertJsonPath('heading', 'To Holborn');
    screenAt('2026-12-18 14:00')->assertJsonPath('heading', 'To Angel');
    screenAt('2026-12-17 13:15')->assertJsonPath('heading', 'Today')->assertJsonPath('footer', 'Next buses 14:30');
});

it('explains itself before it is set up', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings(['terms' => []]));

    screenAt('2026-10-05 08:30')->assertOk()->assertJsonPath('heading', 'Not set up yet');
});

it('sends the school screens as a picture and leaves the buses to the reader', function () {
    $image = screenAt('2026-10-05 10:00')->assertJsonPath('mode', 'week')->json('image');
    $size = getimagesizefromstring(base64_decode($image));

    expect([$size[0], $size[1], $size['mime'], $size['bits']])->toBe([480, 720, 'image/png', 8]);
    screenAt('2026-10-05 08:30')->assertJsonPath('mode', 'buses')->assertJsonPath('image', null);
});

it('says which email the week came from', function () {
    $store = app(SchoolStore::class);
    $week = extraction(['week_commencing' => '2026-10-05', 'book' => ['text' => 'A made-up book', 'detail' => null, 'quote' => null]]);

    $store->publish($week, 'pasted by hand');
    screenAt('2026-10-05 10:00')->assertJsonPath('source', null);

    $store->saveEmail(['id' => 'x', 'subject' => 'Next week', 'received_at' => now()->getTimestamp(), 'sent_at' => CarbonImmutable::parse('2026-10-02 16:00')->getTimestamp()]);
    $store->publish($week, 'x');
    screenAt('2026-10-05 10:00')->assertJsonPath('source', 'Email of Fri 2 Oct');
});

function readerDay(string $day): TestResponse
{
    return test()->withToken(app(SchoolStore::class)->readerToken())->getJson('/api/reader/screen?day='.$day);
}

it('says which days are either side, skipping those with nothing on', function () {
    app(SchoolStore::class)->publish(extraction(['events' => [schoolEvent('2026-10-10', 'Autumn fair')]]), 'x');

    screenAt('2026-10-09 10:00')->assertJsonPath('day', '2026-10-09')->assertJsonPath('previous', '2026-10-08')->assertJsonPath('next', '2026-10-10');
    // Sunday has nothing, and Monday the 12th is a day off.
    readerDay('2026-10-10')->assertJsonPath('heading', 'Tomorrow')->assertJsonPath('message', 'No school.')->assertJsonPath('rows.0.text', 'Autumn fair')->assertJsonPath('next', '2026-10-13');
    readerDay('2026-09-02')->assertJsonPath('previous', null);
    readerDay('2026-12-18')->assertJsonPath('next', null);
});

it('goes through today even when there is no school', function () {
    screenAt('2026-10-28 11:00')->assertJsonPath('previous', '2026-10-23')->assertJsonPath('next', '2026-11-02');
    readerDay('2026-11-02')->assertJsonPath('previous', '2026-10-28');
    screenAt('2026-08-20 11:00')->assertJsonPath('previous', null)->assertJsonPath('next', '2026-09-02');
});

it('goes back past the first saved term to the first thing it knows', function () {
    $book = ['text' => 'A made-up book', 'detail' => null, 'quote' => null];
    app(SchoolStore::class)->publish(extraction([
        'week_commencing' => '2026-06-15',
        'book' => $book,
        'events' => [schoolEvent('2026-06-19', 'Closed for repairs', null, 'closed'), schoolEvent('2026-07-03', 'Summer fair')],
        'weekly' => [['weekday' => 'tuesday', 'title' => 'PE kit', 'detail' => null, 'quote' => null]],
    ]), 'x');

    // The live screen still goes by the saved terms.
    screenAt('2026-08-20 11:00')->assertJsonPath('heading', 'No school')->assertJsonPath('previous', '2026-07-03');
    readerDay('2026-07-03')->assertJsonPath('rows.0.text', 'Summer fair')->assertJsonPath('message', null)->assertJsonPath('previous', '2026-06-19');
    readerDay('2026-06-19')->assertJsonPath('message', 'No school.')->assertJsonPath('topics', [])->assertJsonPath('previous', '2026-06-18');
    readerDay('2026-06-16')->assertJsonPath('rows.0.text', 'PE kit')->assertJsonPath('topics.0.text', 'A made-up book')->assertJsonPath('next', '2026-06-17');
    readerDay('2026-06-15')->assertJsonPath('message', 'Nothing extra to bring or remember.')->assertJsonPath('previous', null);
});

it('goes back to a reminder of your own and gives the year when it is another one', function () {
    $this->travelTo(CarbonImmutable::parse('2025-11-05 10:00', 'Europe/London'));
    app(ReminderStore::class)->save('Return the form', null, '2025-11-06', null, false);

    screenAt('2026-08-20 11:00')->assertJsonPath('previous', '2025-11-06');
    readerDay('2025-11-06')->assertJsonPath('subheading', '6 November 2025')->assertJsonPath('rows.0.text', 'Return the form')->assertJsonPath('previous', null);
});

it('goes back through a weekly reminder that has ended to the day it began', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-07 10:00', 'Europe/London'));
    app(ReminderStore::class)->save('Swimming', null, null, 'wednesday', false, lastDay: '2026-07-15');

    screenAt('2026-08-20 11:00')->assertJsonPath('previous', '2026-07-15');
    readerDay('2026-07-15')->assertJsonPath('rows.0.text', 'Swimming')->assertJsonPath('previous', '2026-07-08')->assertJsonPath('next', '2026-08-20');
    readerDay('2026-07-08')->assertJsonPath('rows.0.text', 'Swimming')->assertJsonPath('previous', null);
});

it('shows another day with what it needs, that week\'s topics and its first buses', function () {
    app(SchoolStore::class)->publish(extraction([
        'week_commencing' => '2026-10-05',
        'book' => ['text' => 'A made-up book', 'detail' => null, 'quote' => null],
        'events' => [schoolEvent('2026-10-08', 'School finishes', '13:45', 'early_finish')],
    ]), 'x');
    screenAt('2026-10-06 10:00');

    readerDay('2026-10-08')
        ->assertJsonPath('mode', 'day')
        ->assertJsonPath('heading', 'Thursday')
        ->assertJsonPath('subheading', '8 October')
        ->assertJsonPath('rows.0.text', 'School finishes 13:45')
        ->assertJsonPath('topics.0.text', 'A made-up book')
        ->assertJsonPath('source', 'First buses 08:20');
    readerDay('2026-10-05')->assertJsonPath('heading', 'Yesterday')->assertJsonPath('message', 'Nothing extra to bring or remember.');
    readerDay('2026-10-13')->assertJsonPath('topics', []);
});

it('gives the live screen for today and refuses a day that is not a date', function () {
    screenAt('2026-10-05 08:30');

    readerDay('2026-10-05')->assertJsonPath('mode', 'buses');
    readerDay('tomorrow')->assertUnprocessable();
});

it('sends larger buses as a picture, but only to an app that can use one', function () {
    $ask = fn (array $headers = []) => $this->withToken(app(SchoolStore::class)->readerToken())->withHeaders($headers)->getJson('/api/reader/screen');
    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:30', 'Europe/London'));
    $ask(['X-Reader-Pictures' => 'buses'])->assertJsonPath('mode', 'buses')->assertJsonPath('image', null);

    app(SchoolStore::class)->saveTextSize(TextSize::Large);

    expect(base64_decode($ask(['X-Reader-Pictures' => 'buses'])->json('image')))->toStartWith("\x89PNG");
    $ask(['X-Reader-Pictures' => ''])->assertJsonPath('mode', 'buses')->assertJsonPath('image', null);
});
