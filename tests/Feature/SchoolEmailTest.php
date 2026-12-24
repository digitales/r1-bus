<?php

use App\Livewire\ReaderSetup;
use App\Livewire\SchoolEmails;
use App\School\SchoolStore;
use App\School\WeekExtraction;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function modelAnswer(array $data, string $finish = 'stop'): array
{
    return ['choices' => [['finish_reason' => $finish, 'message' => ['content' => json_encode($data)]]]];
}

function modelWeek(): array
{
    return [
        'week_commencing' => '2026-10-05',
        'book' => ['text' => 'A made-up book', 'detail' => null, 'quote' => 'Focus book: A made-up book'],
        'phonics' => null,
        'maths' => null,
        'events' => [['date' => '2026-10-09', 'title' => 'School finishes', 'time' => '13:45', 'detail' => null, 'kind' => 'early_finish', 'quote' => 'finish at 1:45pm']],
        'weekly' => [['weekday' => 'wednesday', 'title' => 'Return book pack', 'quote' => 'not in there']],
    ];
}

function inbound(array $overrides = [], string $secret = 's3cret')
{
    return test()->withToken($secret)->postJson('/api/inbound/school-email', $overrides + [
        'message_id' => '<1@school.test>',
        'from' => 'office@school.test',
        'envelope_from' => 'bounce@mailer.test',
        'subject' => 'Next week',
        'text' => "Focus book: A made-up book\nNext Friday we finish at 1:45pm.",
        'date' => 'Fri, 02 Oct 2026 15:00:00 +0100',
        'attachments' => 0,
    ]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-02 15:01', 'Europe/London'));
    config(['school.inbound_secret' => 's3cret', 'services.openrouter.key' => 'or-key']);
    app(SchoolStore::class)->saveSettings(schoolSettings());
});

it('refuses email without the right secret, or while none is set', function () {
    inbound(secret: 'wrong')->assertUnauthorized();
    config(['school.inbound_secret' => null]);
    inbound(secret: '')->assertUnauthorized();
    expect(app(SchoolStore::class)->emails())->toBe([]);
});

it('asks for private, structured output and holds the answer for review', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);

    inbound()->assertStatus(202)->assertJson(['status' => 'review']);

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer or-key')
        && $request['provider'] === ['require_parameters' => true, 'zdr' => true, 'data_collection' => 'deny']
        && $request['response_format']['json_schema']['strict'] === true
        && str_contains($request['messages'][1]['content'], 'Sent: Friday 2 October 2026')
        && str_contains($request['messages'][0]['content'], 'Reception'));

    // Nothing reaches the reader until it is approved.
    expect(app(SchoolStore::class)->weeks())->toBe([])
        ->and(app(SchoolStore::class)->events())->toBe([]);
});

it('does not send an unknown sender\'s email to the model', function () {
    Http::fake();

    inbound(['from' => 'someone@else.test'])->assertJson(['status' => 'ignored']);

    Http::assertNothingSent();
    expect(app(SchoolStore::class)->emails())->toHaveCount(1);
});

it('does not send an email to the model when its sender could not be confirmed', function (?array $verified, string $status, string $shown) {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);

    inbound(['verified' => $verified])->assertJson(['status' => $status]);

    Http::assertSentCount($status === 'review' ? 1 : 0);
    $page = Livewire::actingAs(makeAdmin())->test(SchoolEmails::class);
    $status === 'review' && $page->call('open', app(SchoolStore::class)->emails()[0]['id'])->assertSee('bounce@mailer.test');
    $page->assertSee('office@school.test')->assertSee($shown);
})->with([
    'confirmed' => [['from' => true, 'envelope_from' => false], 'review', 'The sender was confirmed.'],
    // The envelope address is confirmed, but it is not the one on the list.
    'someone else confirmed' => [['from' => false, 'envelope_from' => true], 'ignored', 'may be someone pretending'],
    'not confirmed' => [['from' => false, 'envelope_from' => false], 'ignored', 'may be someone pretending'],
    'not checked' => [null, 'review', 'The sender was not confirmed'],
]);

it('takes a genuine email even after another used its id', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);
    inbound(['from' => 'someone@else.test', 'text' => 'Nonsense'])->assertJson(['status' => 'ignored']);

    inbound()->assertJson(['status' => 'review']);

    expect(app(SchoolStore::class)->emails())->toHaveCount(1)
        ->and(app(SchoolStore::class)->emails()[0]['text'])->toContain('Focus book');

    inbound(['from' => 'someone@else.test', 'text' => 'Nonsense'])->assertJson(['status' => 'review']);
    expect(app(SchoolStore::class)->emails()[0]['text'])->toContain('Focus book');
});

it('keeps only a little of what strangers send', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);
    inbound(['text' => str_repeat('a', 30000)]);

    foreach (range(1, 25) as $number) {
        $this->travel(4)->seconds();
        inbound(['message_id' => "<{$number}@else.test>", 'from' => 'someone@else.test', 'subject' => "Number {$number}", 'text' => str_repeat('b', 30000)]);
    }

    $emails = app(SchoolStore::class)->emails();
    expect($emails)->toHaveCount(21)
        ->and($emails[0]['subject'])->toBe('Number 25')
        ->and(strlen($emails[0]['text']))->toBe(5000)
        ->and($emails[0]['cut'])->toBeTrue()
        ->and($emails[20]['status'])->toBe('review')
        ->and(strlen($emails[20]['text']))->toBe(20000);
});

it('does not let strangers use up the limit for the school', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);

    foreach (range(1, 20) as $number) {
        inbound(['message_id' => "<{$number}@else.test>", 'from' => 'someone@else.test'])->assertStatus(202);
    }

    inbound(['message_id' => '<21@else.test>', 'from' => 'someone@else.test'])->assertStatus(429);
    inbound()->assertStatus(202)->assertJson(['status' => 'review']);
});

it('leaves an email deleted that was deleted while the model read it', function () {
    Http::fake(['openrouter.ai/*' => function () {
        $store = app(SchoolStore::class);
        $store->deleteEmail($store->emails()[0]['id']);

        return Http::response(modelAnswer(modelWeek()));
    }]);

    inbound()->assertStatus(202);

    expect(app(SchoolStore::class)->emails())->toBe([]);
});

it('deletes old emails when the reader asks for its screen', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);
    inbound();
    $this->travel(91)->days();

    screenAt(now()->format('Y-m-d H:i'))->assertOk();

    expect(app(SchoolStore::class)->emails())->toBe([]);
});

it('matches senders by whole address or whole domain', function (string $from, string $status) {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);

    inbound(['from' => $from])->assertJson(['status' => $status]);
})->with([
    ['Office@School.test', 'review'],
    ['me@home.test', 'review'],
    ['you@home.test', 'ignored'],
    ['office@notschool.test', 'ignored'],
    ['office@school.test.evil.test', 'ignored'],
]);

it('reads the same email only once', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);

    inbound();
    inbound()->assertStatus(202);

    Http::assertSentCount(1);
    expect(app(SchoolStore::class)->emails())->toHaveCount(1);
});

it('keeps an email the model could not read, and can try again', function (mixed $response, string $problem) {
    Http::fakeSequence('openrouter.ai/*')->pushResponse($response)->push(modelAnswer(modelWeek()));

    inbound()->assertJson(['status' => 'failed']);
    $email = app(SchoolStore::class)->emails()[0];
    expect($email['problem'])->toContain($problem);

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)
        ->assertSee($problem)
        ->call('read', $email['id'])
        ->assertSet('reviewing', $email['id']);
})->with([
    'refused' => [fn () => Http::response(['error' => ['message' => 'No endpoints found']], 404), 'No endpoints found'],
    'cut short' => [fn () => Http::response(modelAnswer(modelWeek(), 'length')), 'ran out of room'],
    'not JSON' => [fn () => Http::response(['choices' => [['message' => ['content' => 'Sorry']]]]), 'format asked for'],
    'only thought' => [fn () => Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => null]]]]), 'empty answer'],
]);

it('leaves room for thinking, and reads JSON inside a code block', function () {
    Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => "Here it is:\n```json\n".json_encode(modelWeek())."\n```"]]]])]);

    inbound()->assertJson(['status' => 'review']);

    Http::assertSent(fn (Request $request) => $request['reasoning'] === ['effort' => 'low'] && $request['max_tokens'] >= 16000);
});

it('says when the key is missing', function () {
    config(['services.openrouter.key' => null]);
    Http::fake();

    inbound()->assertJson(['status' => 'failed']);
    expect(app(SchoolStore::class)->emails()[0]['problem'])->toContain('OPENROUTER_API_KEY');
});

it('drops anything malformed from the model', function () {
    $clean = WeekExtraction::clean([
        'week_commencing' => '2026-10-07',
        'book' => 'just a string',
        'phonics' => ['text' => '  Phase 2 –  sounds ', 'detail' => ''],
        'events' => [
            ['date' => '2026-02-30', 'title' => 'No such day'],
            ['date' => 'next Friday', 'title' => 'Not a date'],
            ['date' => '2026-10-09', 'title' => 'Early finish', 'kind' => 'early_finish', 'time' => '1:45pm'],
            'nonsense',
        ],
        'weekly' => [['weekday' => 'sunday', 'title' => 'No']],
    ]);

    expect($clean['week_commencing'])->toBe('2026-10-05')
        ->and($clean['book'])->toBeNull()
        ->and($clean['phonics'])->toBe(['text' => 'Phase 2 - sounds', 'detail' => null, 'quote' => null])
        ->and($clean['events'])->toHaveCount(1)
        ->and($clean['events'][0])->toMatchArray(['kind' => 'event', 'time' => null])
        ->and($clean['weekly'])->toBe([]);
});

it('checks quotes against the email', function () {
    expect(WeekExtraction::quoted('We “finish” at 1:45pm', "we finish\nat 1:45PM."))->toBeTrue()
        ->and(WeekExtraction::quoted('Bring £5', 'Bring £1'))->toBeFalse()
        ->and(WeekExtraction::quoted('…', 'anything'))->toBeFalse();
});

it('publishes what was approved, with edits', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);
    inbound();
    $id = app(SchoolStore::class)->emails()[0]['id'];

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)
        ->call('open', $id)
        ->assertSee('Those words are not in the email')
        ->set('form.book.text', 'A better book')
        ->call('dropRow', 'weekly', 0)
        ->call('addEvent')
        ->set('form.events.1.date', '2026-10-06')
        ->set('form.events.1.title', 'Bring a hat')
        ->call('approve')
        ->assertHasNoErrors()
        ->assertSet('reviewing', null);

    $store = app(SchoolStore::class);
    expect($store->weeks()['2026-10-05']['book']['text'])->toBe('A better book')
        ->and(collect($store->events())->pluck('title')->all())->toBe(['School finishes', 'Bring a hat'])
        ->and($store->weekly())->toBe([])
        ->and($store->email($id)['status'])->toBe('approved');
});

it('will not approve an early finish without a time, or topics without a week', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);
    inbound();
    $page = Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)
        ->call('open', app(SchoolStore::class)->emails()[0]['id']);

    $page->set('form.events.0.time', '')->call('approve')->assertHasErrors('form.events.0.time');
    $page->set('form.events.0.time', '13:45')->set('form.week_commencing', '')->call('approve')->assertHasErrors('form.week_commencing');
    expect(app(SchoolStore::class)->events())->toBe([]);
});

it('merges a later email instead of replacing the week', function () {
    $store = app(SchoolStore::class);
    $store->publish(WeekExtraction::clean(modelWeek()), 'a');
    $store->publish(WeekExtraction::clean([
        'week_commencing' => '2026-10-05',
        'maths' => ['text' => 'Counting'],
        'events' => [['date' => '2026-10-09', 'title' => 'school finishes', 'time' => '14:00', 'kind' => 'early_finish']],
    ]), 'b');

    expect($store->weeks()['2026-10-05'])->toMatchArray(['maths' => ['text' => 'Counting', 'detail' => null, 'quote' => null]])
        ->and($store->weeks()['2026-10-05']['book']['text'])->toBe('A made-up book')
        ->and($store->events())->toHaveCount(1)
        ->and($store->events()[0]['time'])->toBe('14:00');
});

it('reads a pasted email', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)
        ->set('pasted', 'Focus book: A made-up book')
        ->set('pastedDate', '2026-10-01')
        ->call('paste')
        ->assertHasNoErrors()
        ->assertSee('Check this email');

    Http::assertSent(fn (Request $request) => str_contains($request['messages'][1]['content'], 'Sent: Thursday 1 October 2026'));
});

it('deletes raw emails after 90 days but keeps what was approved', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);
    inbound();
    $store = app(SchoolStore::class);
    $store->publish(WeekExtraction::clean(modelWeek()), $store->emails()[0]['id']);
    $this->travel(91)->days();

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class);

    expect($store->emails())->toBe([])->and($store->weeks())->toHaveCount(1);
});

it('escapes email text on the page', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);
    inbound(['subject' => '<script>alert(1)</script>', 'text' => '<img src=x onerror=alert(2)>']);

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)
        ->call('open', app(SchoolStore::class)->emails()[0]['id'])
        ->assertDontSeeHtml('<script>alert(1)')
        ->assertDontSeeHtml('<img src=x');
});

it('keeps the reader page behind the login', function () {
    $this->get('/admin/reader/setup')->assertRedirect('/login');
    $this->actingAs(makeAdmin())->get('/admin/reader/setup')->assertOk()->assertSee('Download the app');
});

it('saves settings only when they make sense', function () {
    $page = Livewire::actingAs(makeAdmin())->test(ReaderSetup::class);
    $before = app(SchoolStore::class)->rawSettings();

    $page->set('json', '{nope')->call('saveJson')->assertSee('not valid JSON');
    $page->set('json', json_encode(schoolSettings(['periods' => [['start' => '08:00', 'end' => '09:00', 'stop' => 'nowhere']]])))
        ->call('saveJson')->assertSee('nowhere');
    $page->set('json', json_encode(schoolSettings(['terms' => [['start' => '2026-12-01', 'end' => '2026-09-01']]])))
        ->call('saveJson')->assertDontSee('Saved.');
    expect(app(SchoolStore::class)->rawSettings())->toBe($before);

    $page->set('json', json_encode(schoolSettings(['class' => 'Year 1'])))->call('saveJson')->assertSee('Saved.');
    expect(app(SchoolStore::class)->settings()->class)->toBe('Year 1');
});

it('switches an item between one day and every week while checking', function () {
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(['events' => [['date' => '2026-10-07', 'title' => 'Return reading pack', 'time' => '08:45', 'detail' => 'In the blue bag', 'kind' => 'event', 'quote' => 'x']]] + modelWeek()))]);
    inbound();
    $page = Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)->call('open', app(SchoolStore::class)->emails()[0]['id']);

    $page->call('makeWeekly', 0)
        ->assertSet('form.events', [])
        ->assertSet('form.weekly.1.weekday', 'wednesday')->assertSet('form.weekly.1.detail', 'In the blue bag')
        ->call('makeOnce', 0)
        ->assertSet('form.events.0.date', '2026-10-07')->assertSet('form.events.0.title', 'Return book pack')
        ->set('form.weekly.0.last_day', 'soon')->call('approve')->assertHasErrors('form.weekly.0.last_day')
        ->set('form.weekly.0.weekday', 'sunday')->call('approve')->assertHasErrors('form.weekly.0.weekday')
        ->set(['form.weekly.0.last_day' => '2026-10-23', 'form.weekly.0.weekday' => 'tuesday'])->call('approve')->assertHasNoErrors();

    screenAt('2026-10-12 19:00')->assertJsonPath('rows', [['label' => 'Tue 13', 'text' => 'Return reading pack 08:45', 'detail' => 'In the blue bag', 'style' => 'plain']]);
    screenAt('2026-11-02 19:00')->assertJsonPath('heading', 'Tomorrow')->assertJsonPath('rows', []);
});

it('picks the next such day when the email is about no week, or the date is not set', function () {
    // Sent on a Friday.
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(['week_commencing' => null, 'book' => null, 'events' => []] + modelWeek()))]);
    inbound();

    Livewire::actingAs(makeAdmin())->test(SchoolEmails::class)->call('open', app(SchoolStore::class)->emails()[0]['id'])
        ->call('makeOnce', 0)->assertSet('form.events.0.date', '2026-10-07')->assertSet('form.weekly', [])
        ->set('form.events.0.date', '')->call('makeWeekly', 0)->assertSet('form.weekly.0.weekday', 'monday');
});

it('tells the model which weekly reminders are still going', function () {
    app(SchoolStore::class)->publish(WeekExtraction::clean(['weekly' => [
        ['weekday' => 'monday', 'title' => 'PE kit', 'last_day' => '2026-10-19'],
        ['weekday' => 'tuesday', 'title' => 'Over already', 'last_day' => '2026-09-29'],
    ]]), 'x');
    Http::fake(['openrouter.ai/*' => Http::response(modelAnswer(modelWeek()))]);
    inbound();

    Http::assertSent(fn (Request $request) => str_contains($request['messages'][0]['content'], '- monday: PE kit (last day 2026-10-19)')
        && ! str_contains($request['messages'][0]['content'], 'Over already'));
});
