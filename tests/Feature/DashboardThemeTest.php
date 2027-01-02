<?php

use App\Accounts\Households;
use App\Accounts\People;
use App\Enums\DashboardTheme;
use App\Livewire\DashboardDays;
use App\Livewire\DashboardTravel;
use App\School\ReminderStore;
use App\School\SchoolStore;
use App\Support\Pictogram;
use App\Trains\Journey;
use App\Trains\Station;
use App\Trains\TrainStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:30', 'Europe/London'));
    Http::fake([
        'api.tfl.gov.uk/StopPoint/490000007F/Arrivals*' => Http::response([tflPrediction('73', 'Oxford Circus', now()->addMinutes(5)->addSeconds(10))]),
        'api1.raildata.org.uk/*' => Http::response(trainBoard([trainService('08:42', '08:47')])),
        '*' => Http::response([]),
    ]);
    config(['services.national_rail' => ['key' => 'secret-key', 'base_url' => 'https://api1.raildata.org.uk/ldbws']]);
    $this->user = makeAdmin();
});

it('keeps the white and red look until someone picks another', function () {
    $this->actingAs($this->user)->followingRedirects()->get('/dashboard')->assertOk()->assertSee('data-theme="classic"', false);
});

it('opens the dashboard in the theme that was picked', function (DashboardTheme $theme) {
    $link = route('dashboard.show', ['link' => app(People::class)->link($this->user->person)]);

    $this->actingAs($this->user)->post('/dashboard/theme', ['theme' => $theme->value])->assertRedirect($link);

    // Read again, as the next request would.
    $user = Auth::getProvider()->retrieveById($this->user->getAuthIdentifier());
    $this->actingAs($user)->get($link)->assertOk()
        ->assertSee("data-theme=\"{$theme->value}\"", false)
        ->assertSee($theme->colour(), false);
    $this->get('/admin')->assertOk()->assertDontSee('data-theme', false);
})->with(DashboardTheme::cases());

it('changes only the dashboard of the person who picked', function () {
    $people = app(People::class);
    $people->accept($people->invite('gran@example.com', Households::FIRST), Hash::make('correct-horse-battery'));

    $this->actingAs($this->user)->post('/dashboard/theme', ['theme' => 'board']);

    expect(Auth::getProvider()->retrieveByCredentials(['email' => 'ross@example.com'])->theme)->toBe(DashboardTheme::Board)
        ->and(Auth::getProvider()->retrieveByCredentials(['email' => 'gran@example.com'])->theme)->toBe(DashboardTheme::Classic);
});

it('takes only a theme there is, from someone signed in', function () {
    $this->post('/dashboard/theme', ['theme' => 'board'])->assertRedirect('/login');
    $this->actingAs($this->user)->post('/dashboard/theme', ['theme' => 'nope'])->assertSessionHasErrors('theme');
    $this->post('/dashboard/theme')->assertSessionHasErrors('theme');

    expect(app(People::class)->find($this->user->person))->not->toHaveKey('theme');
});

it('falls back when the saved theme is no longer there', function () {
    $people = savedJson('people.json');
    $people['people'][$this->user->person]['theme'] = 'retired';
    Storage::disk()->put('people.json', json_encode($people));
    Cache::flush();

    expect(Auth::getProvider()->retrieveByCredentials(['email' => 'ross@example.com'])->theme)->toBe(DashboardTheme::Classic);
});

it('says the same buses, trains and days in every theme', function (DashboardTheme $theme) {
    app(SchoolStore::class)->saveSettings(schoolSettings());
    app(ReminderStore::class)->save('Violin', '16:00', '2026-10-05', null, false);
    app(TrainStore::class)->add(new Journey(new Station('KGX', 'London Kings Cross'), new Station('CBG', 'Cambridge')));

    Livewire::actingAs($this->user)->withoutLazyLoading()->test(DashboardTravel::class, ['theme' => $theme])
        ->assertSeeInOrder(['To Holborn', '73', 'Oxford Circus', '5 min', 'To Angel', 'No buses due', 'Trains from London Kings Cross', '08:42', 'Platform 4, arrives 09:00', 'Expected 08:47']);
    Livewire::actingAs($this->user)->test(DashboardDays::class, ['theme' => $theme])
        ->assertSeeInOrder(['Today', 'Violin 16:00', 'Tomorrow', 'Nothing extra to bring']);
})->with(DashboardTheme::cases());

it('draws a bus further from the stop the longer it has to go', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());

    Livewire::actingAs($this->user)->withoutLazyLoading()->test(DashboardTravel::class, ['theme' => DashboardTheme::Picture])
        ->assertSeeHtml('style="--away: 0.25"');
});

it('does not let the page change the theme of a part of it', function () {
    Livewire::actingAs($this->user)->test(DashboardDays::class)->set('theme', 'board');
})->throws(CannotUpdateLockedPropertyException::class);

it('picks a drawing by the words of a reminder', function (string $text, string $name) {
    expect(Pictogram::for($text))->toBe($name);
})->with([
    ['Swimming kit', 'swim'], ['PE kit', 'kit'], ['Library book', 'book'], ['School trip to the farm', 'trip'],
    ['Violin 16:00', 'music'], ['Packed lunch', 'food'], ['Birthday party', 'party'], ['Dentist 14:00', 'health'],
    ['Speak to the office', 'bell'], ['Expect a letter', 'bell'], ['', 'bell'],
]);
