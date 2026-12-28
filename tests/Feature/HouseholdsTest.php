<?php

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use App\Accounts\People;
use App\Livewire\DashboardDays;
use App\Livewire\DashboardTravel;
use App\Livewire\Members;
use App\Livewire\Reminders;
use App\School\ReminderStore;
use App\School\SchoolStore;
use App\Services\DeviceToken;
use App\Services\StopList;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    // As in a real request: only who is signed in, or a token, says whose data it is.
    app(CurrentHousehold::class)->use(null);
    $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00', 'Europe/London'));
    Http::fake(['*' => Http::response([])]);
});

/**
 * Invite someone and use the invitation. Without a household they start one.
 */
function joinAs(string $email, ?string $household = null): Authenticatable
{
    $people = app(People::class);
    $people->accept($people->invite($email, $household), Hash::make('correct-horse-battery'));

    return Auth::getProvider()->retrieveByCredentials(['email' => $email]);
}

function household(Authenticatable $user, callable $work): mixed
{
    return app(CurrentHousehold::class)->during($user->household, $work);
}

function remind(Authenticatable $user, string $title): void
{
    household($user, fn () => app(ReminderStore::class)->save($title, null, '2026-10-05', null, false));
}

function dashboardLink(Authenticatable $user): string
{
    return route('dashboard.show', ['link' => app(People::class)->link($user->person)]);
}

it('refuses to guess whose data is wanted', function () {
    makeAdmin();

    expect(fn () => app(SchoolStore::class)->emails())->toThrow(LogicException::class)
        ->and(fn () => app(StopList::class)->all())->toThrow(LogicException::class);
});

it('takes nothing but a household id into a path', function (string $id) {
    expect(fn () => Households::path($id))->toThrow(InvalidArgumentException::class);
})->with(['', '..', '../households/aaaaaaaaaaaaaaaa', 'aaaaaaaaaaaaaaa/', "aaaaaaaaaaaaaaaa\n"]);

it('shows each household only its own data', function () {
    $ross = makeAdmin();
    $other = joinAs('other@example.com');
    remind($ross, 'Violin');
    remind($other, 'Swimming');

    // Straight after each other, so anything cached for one would show for the other.
    foreach ([[$ross, 'Violin', 'Swimming'], [$other, 'Swimming', 'Violin'], [$ross, 'Violin', 'Swimming']] as [$user, $own, $notOwn]) {
        Livewire::actingAs($user)->test(DashboardDays::class)->assertSee($own)->assertDontSee($notOwn);
        Livewire::actingAs($user)->test(Reminders::class)->assertSee($own)->assertDontSee($notOwn);
    }

    Storage::disk()->assertExists(['reminders.json', "households/{$other->household}/reminders.json"]);
});

it('cannot change a reminder of another household by its id', function () {
    $ross = makeAdmin();
    remind($ross, 'Violin');
    $id = household($ross, fn () => app(ReminderStore::class)->current())[0]['id'];

    Livewire::actingAs(joinAs('other@example.com'))->test(Reminders::class)->call('edit', $id)->assertSet('editing', null)->call('remove', $id);

    expect(household($ross, fn () => app(ReminderStore::class)->current()))->toHaveCount(1);
});

it('keeps every admin page to the household of whoever is signed in', function (string $path) {
    $ross = makeAdmin();
    household($ross, function () {
        app(SchoolStore::class)->saveSettings(schoolSettings(['class' => 'Hedgehogs']));
        app(ReminderStore::class)->save('Violin', null, '2026-10-05', null, false);
    });
    $tokens = household($ross, fn () => [app(DeviceToken::class)->current(), app(SchoolStore::class)->readerToken()]);

    $page = $this->actingAs(joinAs('other@example.com'))->get($path)->assertOk();

    foreach (['Hedgehogs', 'Violin', 'Angel Station', 'ross@example.com', ...$tokens] as $private) {
        $page->assertDontSee($private);
    }
})->with(['/admin', '/admin/reminders', '/admin/emails', '/admin/weeks', '/admin/school', '/admin/buses', '/admin/trains', '/admin/day', '/admin/devices', '/setup', '/admin/reader/layout', '/admin/reader/setup', '/admin/preview', '/admin/r1', '/admin/people']);

it('gives each device the data of the household its token belongs to', function () {
    $ross = makeAdmin();
    $other = joinAs('other@example.com');
    $tokens = [];

    foreach ([[$ross, 'Badgers'], [$other, 'Hedgehogs']] as [$user, $class]) {
        $tokens[$class] = household($user, function () use ($class) {
            app(SchoolStore::class)->saveSettings(schoolSettings(['class' => $class]));

            return [app(SchoolStore::class)->readerToken(), app(DeviceToken::class)->current()];
        });
    }

    foreach ($tokens as $class => [$reader, $r1]) {
        $this->withToken($reader)->getJson('/api/reader/screen')->assertOk()->assertJsonPath('subheading', $class);
        $this->get("/r1/{$r1}")->assertOk();
    }

    $this->withToken('wrong')->getJson('/api/reader/screen')->assertUnauthorized();
    $this->withToken('')->getJson('/api/reader/screen')->assertUnauthorized();
    $this->get('/r1/wrong')->assertNotFound();
});

it('goes by the token even when someone else is signed in', function () {
    $ross = makeAdmin();
    $other = joinAs('other@example.com');
    household($ross, fn () => app(SchoolStore::class)->saveSettings(schoolSettings(['class' => 'Badgers'])));
    $token = household($ross, fn () => app(SchoolStore::class)->readerToken());

    $this->actingAs($other)->withToken($token)->getJson('/api/reader/screen')->assertJsonPath('subheading', 'Badgers');
});

it('keeps devices working when another household\'s file is broken', function () {
    $token = household(makeAdmin(), fn () => app(SchoolStore::class)->readerToken());
    $other = joinAs('other@example.com');
    Storage::disk()->put("households/{$other->household}/school.json", '{broken');

    $this->withToken($token)->getJson('/api/reader/screen')->assertOk();
});

it('gives school email that names no household to nobody once there are two', function () {
    config(['school.inbound_secret' => 'secret']);
    $other = joinAs('other@example.com');

    $this->withToken('secret')->postJson('/api/inbound/school-email', ['message_id' => '<a@school.test>', 'subject' => 'Hello'])->assertNotFound();

    expect(household(makeAdmin(), fn () => app(SchoolStore::class)->emails()))->toBe([])
        ->and(household($other, fn () => app(SchoolStore::class)->emails()))->toBe([]);
});

// Dashboard links

it('takes everyone to their own dashboard after signing in', function () {
    $user = makeAdmin();

    $this->followingRedirects()->post('/login', ['email' => 'ross@example.com', 'password' => 'correct-horse-battery'])->assertOk()->assertViewIs('dashboard');
    $this->get('/dashboard')->assertRedirect(dashboardLink($user));

    expect(basename(dashboardLink($user)))->toHaveLength(40);
});

it('asks for a login before a dashboard link says anything', function () {
    $user = makeAdmin();

    $this->get(dashboardLink($user))->assertRedirect('/login');
    $this->get('/d/nobody-has-this')->assertRedirect('/login');
    $this->post('/login', ['email' => 'ross@example.com', 'password' => 'correct-horse-battery'])->assertRedirect('/d/nobody-has-this');
});

it('opens a dashboard link only for the person it belongs to', function () {
    $ross = makeAdmin();
    $partner = joinAs('partner@example.com', Households::FIRST);
    $other = joinAs('other@example.com');

    $this->actingAs($ross)->get(dashboardLink($ross))->assertOk();

    foreach ([$partner, $other] as $someoneElse) {
        $theirs = $this->actingAs($someoneElse)->get(dashboardLink($ross))->assertNotFound()->getContent();
        expect($theirs)->toBe($this->get('/d/nobody-has-this')->assertNotFound()->getContent());
    }
});

it('keeps private pages out of caches, referrers and search engines', function () {
    $this->actingAs($user = makeAdmin());

    foreach ([dashboardLink($user), '/admin', '/join/anything'] as $url) {
        $page = $this->get($url)->assertHeader('Referrer-Policy', 'same-origin')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        expect($page->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    }
});

// People

it('lets the people of a household see and change the same things', function () {
    $ross = makeAdmin();
    $gran = joinAs('gran@example.com', Households::FIRST);

    Livewire::actingAs($gran)->test(Reminders::class)->set('title', 'Swimming kit')->set('date', '2026-10-06')->call('save')->assertHasNoErrors();
    Livewire::actingAs($ross)->test(DashboardDays::class)->assertSee('Swimming kit');
    Livewire::actingAs($gran)->test(DashboardDays::class)->assertSee('Swimming kit');
});

it('invites someone, who picks a password and is signed in', function () {
    $page = Livewire::actingAs(makeAdmin())->test(Members::class)->set('email', 'gran@example.com')->call('invite')->assertHasNoErrors();
    $link = $page->get('invitation');
    Auth::logout();
    $password = ['password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password'];

    // Nobody can sign in with an address that was only invited.
    $this->post('/login', ['email' => 'gran@example.com', 'password' => ''])->assertSessionHasErrors();
    expect(json_encode(savedJson('people.json')))->not->toContain(basename($link));

    $this->get($link)->assertOk()->assertSee('gran@example.com');
    $this->post($link, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    $this->post($link, $password)->assertRedirect('/dashboard');
    $this->assertAuthenticated();
    expect(Auth::user()->household)->toBe(Households::FIRST)->and(Auth::user()->organiser)->toBeFalse();

    Auth::logout();
    $this->get($link)->assertOk()->assertSee('This invitation has ended')->assertDontSee('gran@example.com');
    $this->post($link, $password)->assertRedirect($link);
    $this->assertGuest();
});

it('ends an invitation after a few days', function () {
    makeAdmin();
    $token = app(People::class)->invite('gran@example.com', Households::FIRST);

    $this->travel(People::INVITE_DAYS)->days();

    expect(app(People::class)->invited($token))->toBeNull()
        ->and(app(People::class)->accept($token, 'hash'))->toBeNull();
});

it('gives a new sign-in link that ends the old password and logins', function () {
    $ross = makeAdmin();
    $gran = joinAs('gran@example.com', Households::FIRST);

    $link = Livewire::actingAs($ross)->test(Members::class)->call('inviteAgain', $gran->person)->get('invitation');
    expect(Auth::getProvider()->retrieveById($gran->getAuthIdentifier()))->not->toBeNull();

    $this->post($link, ['password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password']);
    expect(Auth::getProvider()->retrieveById($gran->getAuthIdentifier()))->toBeNull()
        ->and(Auth::validate(['email' => 'gran@example.com', 'password' => 'correct-horse-battery']))->toBeFalse();
});

it('signs someone out at once when they are removed', function () {
    $ross = makeAdmin();
    $gran = joinAs('gran@example.com', Households::FIRST);
    $this->post('/login', ['email' => 'gran@example.com', 'password' => 'correct-horse-battery']);
    $session = session()->all();

    Livewire::actingAs($ross)->test(Members::class)->call('remove', $gran->person)->assertSee('Removed gran@example.com');
    Auth::forgetGuards();

    $this->withSession($session)->get('/admin')->assertRedirect('/login');
});

it('signs out only the person who asked', function () {
    $ross = makeAdmin();
    $gran = joinAs('gran@example.com', Households::FIRST);

    $this->actingAs($gran)->post('/logout');

    expect(Auth::getProvider()->retrieveById($ross->getAuthIdentifier()))->not->toBeNull()
        ->and(Auth::getProvider()->retrieveById($gran->getAuthIdentifier()))->toBeNull();
});

it('lets only the organiser change who is in a household', function () {
    $ross = makeAdmin();
    $gran = joinAs('gran@example.com', Households::FIRST);
    $page = Livewire::actingAs($gran)->test(Members::class)->assertSee('Only the organiser')->assertDontSee('Other households');

    $page->set('email', 'x@example.com')->call('invite')->assertForbidden();
    Livewire::actingAs($gran)->test(Members::class)->call('inviteAgain', $ross->person)->assertForbidden();
    Livewire::actingAs($gran)->test(Members::class)->call('remove', $ross->person)->assertForbidden();
    Livewire::actingAs($gran)->test(Members::class)->set('newHousehold', 'x@example.com')->call('startHousehold')->assertForbidden();
});

it('keeps organisers out of other households', function () {
    $ross = makeAdmin();
    $gran = joinAs('gran@example.com', Households::FIRST);
    $other = joinAs('other@example.com');

    foreach ([$ross, $gran] as $person) {
        Livewire::actingAs($other)->test(Members::class)->assertDontSee($person->email)->call('inviteAgain', $person->person)->assertForbidden();
        Livewire::actingAs($other)->test(Members::class)->call('remove', $person->person)->assertForbidden();
    }

    Livewire::actingAs($other)->test(Members::class)->call('deleteHousehold', Households::FIRST)->assertForbidden();
    Livewire::actingAs($ross)->test(Members::class)->call('remove', $other->person)->assertForbidden();
});

it('lets the owner start a household and delete everything in it', function () {
    $ross = makeAdmin();
    Livewire::actingAs($ross)->test(Members::class)->set('newHousehold', 'other@example.com')->call('startHousehold')->assertHasNoErrors()->assertSee('/join/');
    $household = app(People::class)->withEmail('other@example.com')['household'];
    $token = app(CurrentHousehold::class)->during($household, fn () => app(SchoolStore::class)->readerToken());
    $this->withToken($token)->getJson('/api/reader/screen')->assertOk();
    app(CurrentHousehold::class)->use(null);

    Livewire::actingAs($ross)->test(Members::class)->call('deleteHousehold', Households::FIRST)->assertForbidden();
    Livewire::actingAs($ross)->test(Members::class)->call('deleteHousehold', $household)->assertSee('Deleted that household');

    expect(Storage::disk()->allFiles('households'))->toBe([])
        ->and(app(People::class)->withEmail('other@example.com'))->toBeNull()
        ->and(app(CurrentHousehold::class)->during($household, fn () => app(SchoolStore::class)->savedReaderToken()))->toBeNull();
    $this->withToken($token)->getJson('/api/reader/screen')->assertUnauthorized();
});

it('uses each address once, whatever its capitals', function () {
    $ross = makeAdmin();
    joinAs('other@example.com');

    Livewire::actingAs($ross)->test(Members::class)->set('email', 'Other@Example.com')->call('invite')->assertHasErrors('email')->assertSet('invitation', null);
    $this->artisan('bus:make-admin', ['email' => 'OTHER@example.com', '--password' => 'new-password-new'])->assertFailed();
});

it('limits how many people a household has', function () {
    makeAdmin();

    foreach (range(2, People::MAX_IN_HOUSEHOLD) as $number) {
        expect(app(People::class)->invite("person{$number}@example.com", Households::FIRST))->not->toBeNull();
    }

    expect(app(People::class)->invite('one-more@example.com', Households::FIRST))->toBeNull();
});

it('carries over the one login there was before', function () {
    Storage::disk()->put('bus.json', json_encode(['device_token' => 'token', 'admin' => ['email' => 'ross@example.com', 'password' => Hash::make('correct-horse-battery'), 'session_key' => 'key']]));
    // A session from before still works.
    expect(Auth::getProvider()->retrieveById('ross@example.com|key'))->owner->toBeTrue();

    $this->post('/login', ['email' => 'ross@example.com', 'password' => 'correct-horse-battery'])->assertRedirect('/dashboard');
    $link = $this->get('/dashboard')->headers->get('Location');
    $this->get($link)->assertOk();
    $this->get('/dashboard')->assertRedirect($link);

    $this->post('/logout');
    expect(Auth::getProvider()->retrieveById('ross@example.com|key'))->toBeNull();
    $this->get('/r1/token')->assertOk();
});

// The dashboard

it('shows today first, then the days with something on', function () {
    $ross = makeAdmin();
    household($ross, function () {
        app(SchoolStore::class)->saveSettings(schoolSettings());
        app(ReminderStore::class)->save('Violin', '16:00', '2026-10-05', null, false);
        app(ReminderStore::class)->save('Party', null, '2026-10-10', null, false);
    });

    Livewire::actingAs($ross)->test(DashboardDays::class)
        ->assertSeeInOrder(['Today', 'Monday 5 October. First buses 08:20', 'Violin 16:00', 'Tomorrow', 'Nothing extra to bring', 'Wednesday']);

    $this->travelTo(CarbonImmutable::parse('2026-10-24 10:00', 'Europe/London'));
    Livewire::actingAs($ross)->test(DashboardDays::class)->assertSeeInOrder(['Today', 'No school', 'Monday', '2 November']);
});

it('shows reminders before there are any term dates', function () {
    $other = joinAs('other@example.com');
    remind($other, 'Swimming');

    Livewire::actingAs($other)->test(DashboardDays::class)->assertSeeInOrder(['Today', 'Swimming']);
    Livewire::actingAs($other)->withoutLazyLoading()->test(DashboardTravel::class)->assertSee('Add your first stop');
});

it('puts the stop for this time of day first', function () {
    $ross = makeAdmin();
    household($ross, fn () => app(SchoolStore::class)->saveSettings(schoolSettings()));

    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:30', 'Europe/London'));
    Livewire::actingAs($ross)->withoutLazyLoading()->test(DashboardTravel::class)->assertSeeInOrder(['To Holborn', 'To Angel']);
    $this->travelTo(CarbonImmutable::parse('2026-10-05 09:10', 'Europe/London'));
    Livewire::actingAs($ross)->withoutLazyLoading()->test(DashboardTravel::class)->assertSeeInOrder(['To Angel', 'To Holborn']);
});

it('shows the next buses, and says so when TfL does not answer', function () {
    $ross = makeAdmin();
    household($ross, fn () => app(SchoolStore::class)->saveSettings(schoolSettings()));
    Http::swap(new Factory);
    Http::fake([
        'api.tfl.gov.uk/StopPoint/490000007F/Arrivals*' => Http::response([tflPrediction('73', 'Oxford Circus', now()->addMinutes(6))]),
        'api.tfl.gov.uk/StopPoint/490000129E/Arrivals*' => Http::response(status: 500),
        '*' => Http::response([]),
    ]);

    Livewire::actingAs($ross)->withoutLazyLoading()->test(DashboardTravel::class)
        ->assertSeeInOrder(['To Holborn', '73', 'Oxford Circus', '6 min', 'To Angel', 'TfL is not answering']);
});
