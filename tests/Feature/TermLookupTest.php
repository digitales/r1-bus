<?php

use App\Exceptions\LookupFailed;
use App\Livewire\SchoolDetails;
use App\Livewire\Setup;
use App\Livewire\TermLookup;
use App\School\SchoolStore;
use App\School\TermPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const COUNCIL = 'https://www.council.test/schools/term-dates';

function html(string $body)
{
    return Http::response("<!doctype html><html><body>{$body}</body></html>", 200, ['Content-Type' => 'text/html; charset=utf-8']);
}

function termAnswer(array $terms, array $closed = [])
{
    return Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['terms' => $terms, 'closed' => $closed])]]]]);
}

/**
 * Every site the lookup uses. Later entries in $overrides win.
 */
function fakeSites(array $overrides = []): void
{
    fakeHosts();
    Http::fake($overrides + [
        'get-information-schools.service.gov.uk/Establishments/*' => html('<dl><dt>Address</dt><dd>1 Hill Road, Oldtown, ZZ1 1ZZ</dd><dt>Website</dt><dd id="website-value"><a href="https://hilltop.test">Site</a></dd></dl><dl><dt>Address</dt><dd>Owner, YY9 9YY</dd></dl>'),
        'get-information-schools.service.gov.uk/Search/*' => Http::response([
            ['urn' => 1, 'name' => 'Hilltop School', 'addressCityOrTown' => 'Oldtown', 'addressPostCode' => 'ZZ1 1ZZ', 'closed' => true],
            ['urn' => 2, 'name' => 'Hilltop School', 'addressCityOrTown' => 'Oldtown', 'addressPostCode' => 'ZZ1 1ZZ', 'closed' => false],
        ]),
        'www.gov.uk/api/local-authority*' => Http::response(['local_authority' => ['name' => 'Oldtown', 'slug' => 'oldtown']]),
        'www.gov.uk/school-term-holiday-dates/oldtown' => html('<a href="/elsewhere">No</a><p id="get-started"><a class="gem-c-button" href="'.COUNCIL.'">Go</a></p>'),
        'www.gov.uk/bank-holidays.json' => Http::response(['england-and-wales' => ['events' => [
            ['title' => 'New Year’s Day', 'date' => '2027-01-01'],
            ['title' => 'Early May bank holiday', 'date' => '2027-05-03'],
        ]]]),
        COUNCIL => html('<nav>Menu</nav><main><ul>
            <li><a href="/schools/term-dates/2025-2026">Term dates 2025 to 2026</a></li>
            <li><a href="term-dates/this-year">Term dates 2026 to 2027</a></li>
            <li><a href="/schools/term-dates/2027%20to%202028">Next year</a></li>
            <li><a href="https://elsewhere.test/2026-2027">2026-2027</a></li></ul></main>'),
        'https://www.council.test/schools/term-dates/this-year' => html('<main><h1>2026 to 2027</h1><table><tr><td>Term 1</td><td>Wed 2 Sep</td><td>Fri 23 Oct</td></tr><tr><td>Term 3</td><td>Mon 4 Jan</td><td>Fri 12 Feb</td></tr></table>
            <p>Term 5: Monday 12 April to Friday 28 May</p></main>'),
        'https://www.council.test/schools/term-dates/2027%20to%202028' => html('<main>Not agreed yet</main>'),
        'openrouter.ai/*' => termAnswer([
            ['start' => '2027-04-12', 'end' => '2027-05-28', 'quote' => 'Monday 12 April to Friday 28 May'],
            ['start' => '2027-01-04', 'end' => '2027-02-12', 'quote' => 'Mon 4 Jan | Fri 12 Feb'],
            ['start' => '2026-09-02', 'end' => '2026-10-23', 'quote' => 'Wed 2 Sep | Fri 23 Oct'],
            ['start' => '2026-06-01', 'end' => '2026-07-21', 'quote' => 'last school year'],
            ['start' => '2027-02-30', 'end' => '2027-03-25', 'quote' => 'x'],
        ], [
            ['date' => '2027-01-22', 'reason' => 'INSET day'],
            ['date' => '2027-01-23', 'reason' => 'A Saturday'],
            ['date' => '2027-08-02', 'reason' => 'Not in a term'],
        ]),
    ]);
}

function lookupFor(?string $page = null)
{
    app(SchoolStore::class)->saveTermSource(['urn' => 2, 'name' => 'Hilltop School', 'address' => 'Oldtown, ZZ1 1ZZ', 'postcode' => 'ZZ1 1ZZ', 'website' => null], $page);

    return Livewire::test(TermLookup::class);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/London'));
    config(['services.openrouter.key' => 'or-key']);
    $this->actingAs(makeAdmin());
});

it('remembers the school picked from the open ones on the register', function () {
    fakeSites();

    Livewire::test(TermLookup::class)
        ->set('query', 'hilltop')
        ->call('search')
        ->assertCount('schools', 1)
        ->call('choose', 1)
        ->assertSet('school', null)
        ->call('choose', 2)
        ->assertSet('school', ['urn' => 2, 'name' => 'Hilltop School', 'address' => '1 Hill Road, Oldtown, ZZ1 1ZZ', 'postcode' => 'ZZ1 1ZZ', 'website' => 'https://hilltop.test'])
        ->assertSee('Look up term dates');

    Livewire::test(TermLookup::class)->assertSee('Hilltop School')->call('forget');

    expect(app(SchoolStore::class)->termSource())->toBe(['school' => null, 'page' => null]);
});

it('says when the register gives no address, or may have more schools', function () {
    fakeSites([
        'get-information-schools.service.gov.uk/Establishments/*' => html('<p>Maintenance</p>'),
        'get-information-schools.service.gov.uk/Search/*' => Http::response(array_map(fn (int $urn) => ['urn' => $urn, 'name' => "St Mary's {$urn}"], range(1, 10))),
    ]);

    Livewire::test(TermLookup::class)
        ->set('query', 'st mary')
        ->call('search')
        ->assertSee('Type more of the name')
        ->call('choose', 3)
        ->assertSet('school', null)
        ->assertSee('did not give an address');
});

it('finds the council page through GOV.UK and reads all of this year and next', function () {
    fakeSites();

    lookupFor()->call('lookUp')
        ->assertSet('problem', null)
        ->assertSet('found.terms', [
            ['start' => '2026-09-02', 'end' => '2026-10-23', 'warning' => null],
            ['start' => '2027-01-04', 'end' => '2027-02-12', 'warning' => null],
            ['start' => '2027-04-12', 'end' => '2027-05-28', 'warning' => null],
        ])
        ->assertSet('found.closed', [
            ['date' => '2027-01-22', 'reason' => 'INSET day'],
            ['date' => '2027-05-03', 'reason' => 'Early May bank holiday'],
        ])
        ->assertSee('Found 3 terms and 2 days off');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'openrouter')
        && str_contains($request['messages'][1]['content'], 'Term 3 | Mon 4 Jan | Fri 12 Feb')
        && ! str_contains($request['messages'][1]['content'], 'Menu'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '2025-2026') || str_contains($request->url(), 'elsewhere'));
});

it('reads a pasted page instead of the council\'s, and remembers it', function () {
    fakeSites(['https://hilltop.test/dates' => html('<p>4 Jan to 12 Feb</p>')]);

    lookupFor()->set('page', ' https://hilltop.test/dates ')->call('lookUp')->assertSet('found.pages', ['https://hilltop.test/dates']);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'local-authority'));
    expect(app(SchoolStore::class)->termSource()['page'])->toBe('https://hilltop.test/dates');
});

it('warns about dates that are not on the page or skip a half term', function () {
    fakeSites(['openrouter.ai/*' => termAnswer([
        ['start' => '2027-01-04', 'end' => '2027-02-12', 'quote' => 'made up'],
        ['start' => '2027-04-12', 'end' => '2027-07-22', 'quote' => 'Monday 12 April to Friday 28 May'],
    ])]);

    lookupFor()->call('lookUp')
        ->assertSet('found.terms.0.warning', 'Check this one: its wording was not found on the page.')
        ->assertSet('found.terms.1.warning', 'Check this one: it seems to run through a half term.');
});

it('says what went wrong', function (array $sites, string $page, string $problem) {
    fakeSites(array_map(fn (Closure $response) => $response(), $sites));

    lookupFor($page)->call('lookUp')->assertSet('found', null)->assertSee($problem);
})->with([
    'postcode in two councils' => [['www.gov.uk/api/local-authority*' => fn () => Http::response(['addresses' => []])], '', 'could not match this school to one council'],
    'no council link' => [['www.gov.uk/school-term-holiday-dates/oldtown' => fn () => html('<p>Nothing</p>')], '', 'no term dates link'],
    'council page gone' => [[COUNCIL => fn () => Http::response('', 404)], '', 'www.council.test answered 404'],
    'a PDF' => [[COUNCIL => fn () => Http::response('%PDF', 200, ['Content-Type' => 'application/pdf'])], '', 'PDFs cannot be read'],
    'no dates' => [['openrouter.ai/*' => fn () => termAnswer([])], '', 'No term dates found on that page'],
    'model down' => [['openrouter.ai/*' => fn () => Http::response('', 500)], '', 'OpenRouter answered 500'],
    'no bank holidays' => [['www.gov.uk/bank-holidays.json' => fn () => Http::response('', 500)], '', 'Could not get the bank holidays'],
    'server address' => [[], 'http://169.254.169.254/latest', 'not a link to a website'],
    'not a link' => [[], 'hilltop', 'not a link to a website'],
]);

it('puts the dates on the calendar to be saved', function () {
    fakeSites();

    lookupFor()->call('lookUp')
        ->assertDispatchedTo(SchoolDetails::class, 'term-dates-found',
            terms: [['start' => '2026-09-02', 'end' => '2026-10-23', 'warning' => null], ['start' => '2027-01-04', 'end' => '2027-02-12', 'warning' => null], ['start' => '2027-04-12', 'end' => '2027-05-28', 'warning' => null]],
            closed: ['2027-01-22', '2027-05-03'])
        ->assertSee('press Save');
});

it('gives the dates to the setup when it is part of that, also after changing school', function () {
    fakeSites();
    lookupFor();
    $school = app(SchoolStore::class)->termSource()['school'];

    Livewire::test(TermLookup::class, ['inSetup' => true])->call('forget')->assertSet('inSetup', true);
    app(SchoolStore::class)->saveTermSource($school, null);

    Livewire::test(TermLookup::class, ['inSetup' => true])->call('lookUp')
        ->assertDispatchedTo(Setup::class, 'term-dates-found')
        ->assertDontSee('press Save');
});

it('replaces only the terms it covers and keeps days off', function () {
    Http::fake();
    $store = app(SchoolStore::class);
    $store->saveSettings(schoolSettings(['terms' => [
        ['start' => '2026-11-02', 'end' => '2026-12-18'],
        ['start' => '2027-01-05', 'end' => '2027-02-12'],
    ]]));

    $form = Livewire::test(SchoolDetails::class)
        ->dispatch('term-dates-found', terms: [['start' => '2027-01-04', 'end' => '2027-02-12', 'warning' => 'Check this one.']], closed: ['2027-01-22'])
        ->assertSee('Check this one.')
        ->assertSee('Not saved')
        ->assertSee('You have changes to save.');

    expect($store->settings()->closed)->toBe(['2026-10-12']);

    $form->call('save')->assertHasNoErrors()->assertDontSee('Check this one.');

    expect($store->settings()->terms)->toBe([['start' => '2026-11-02', 'end' => '2026-12-18'], ['start' => '2027-01-04', 'end' => '2027-02-12']])
        ->and($store->settings()->closed)->toBe(['2026-10-12', '2027-01-22']);
});

it('follows a redirect to another public website', function () {
    fakeHosts();
    Http::fake([
        'https://old.test/dates' => Http::response('', 301, ['Location' => 'https://new.test/dates']),
        'https://new.test/dates' => Http::response('', 302, ['Location' => '/dates/all']),
        'https://new.test/dates/all' => html('<main>Term 1</main>'),
    ]);

    expect(app(TermPage::class)->read('https://old.test/dates'))->toBe(['https://old.test/dates' => 'Term 1']);
});

it('never asks an address that is not a public website', function (string $url, array $hosts, string $target = '') {
    fakeHosts($hosts);
    Http::fake(['https://old.test/*' => Http::response('', 302, ['Location' => $target]), '*' => html('<main>Private</main>')]);

    expect(fn () => app(TermPage::class)->read($url))->toThrow(LookupFailed::class);

    Http::assertNotSent(fn (Request $request) => ! str_starts_with($request->url(), 'https://old.test/'));
})->with([
    'a name for a private address' => ['https://inside.test/', ['inside.test' => ['10.0.0.5']]],
    'one of several addresses' => ['https://inside.test/', ['inside.test' => ['93.184.215.14', '127.0.0.1']]],
    'link-local' => ['http://inside.test/', ['inside.test' => ['169.254.169.254']]],
    'no such host' => ['https://nowhere.test/', ['nowhere.test' => []]],
    'another port' => ['https://public.test:8080/', []],
    'a sign-in in the link' => ['https://me@public.test/', []],
    'a redirect to an address' => ['https://old.test/a', [], 'http://169.254.169.254/latest'],
    'a redirect to a private name' => ['https://old.test/a', ['inside.test' => ['192.168.1.1']], 'https://inside.test/'],
    'a redirect to a file' => ['https://old.test/a', [], 'file:///etc/passwd'],
    'redirects without end' => ['https://old.test/a', [], 'https://old.test/a'],
]);
