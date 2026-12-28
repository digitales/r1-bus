<?php

use App\Accounts\CurrentHousehold;
use App\Accounts\People;
use App\School\SchoolStore;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // As on a server at night: nobody is signed in to say whose data it is.
    app(CurrentHousehold::class)->use(null);
});

function neighbour(): Authenticatable
{
    $people = app(People::class);
    $people->accept($people->invite('neighbour@example.com'), Hash::make('correct-horse-battery'));

    return Auth::getProvider()->retrieveByCredentials(['email' => 'neighbour@example.com']);
}

function receive(Authenticatable $user, string $id, string $status = 'review'): void
{
    app(CurrentHousehold::class)->during($user->household, fn () => app(SchoolStore::class)->saveEmail([
        'id' => $id,
        'subject' => "Subject {$id}",
        'text' => "Text {$id}",
        'sent_at' => now()->getTimestamp(),
        'received_at' => now()->getTimestamp(),
        'status' => $status,
    ]));
}

function emailsKept(Authenticatable $user): array
{
    return app(CurrentHousehold::class)->during($user->household, fn () => array_column(app(SchoolStore::class)->emails(), 'id'));
}

it('deletes old emails in every household while nobody visits', function () {
    $households = [makeAdmin(), neighbour()];

    foreach ($households as $user) {
        receive($user, 'old');
        receive($user, 'old-ignored', 'ignored');
    }

    $this->travel(30)->days();
    array_map(fn (Authenticatable $user) => receive($user, 'newer'), $households);
    $this->travel(61)->days();
    expect(emailsKept($households[1]))->toBe(['newer', 'old-ignored', 'old']);

    $this->artisan('bus:delete-old-emails')->expectsOutputToContain('Households checked: 2.')->assertSuccessful();

    expect(array_map(emailsKept(...), $households))->toBe([['newer'], ['newer']]);
});

it('carries on past a household whose file is broken, and says so', function () {
    Exceptions::fake();
    makeAdmin();
    $neighbour = neighbour();
    receive($neighbour, 'old');
    Storage::disk()->put('school.json', '{broken');
    $this->travel(91)->days();

    $this->artisan('bus:delete-old-emails')->expectsOutputToContain('school.json')->assertFailed();

    expect(emailsKept($neighbour))->toBe([])
        ->and(Storage::disk()->get('school.json'))->toBe('{broken');
    Exceptions::assertReportedCount(1);
});

it('runs every night', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('bus:delete-old-emails')->assertSuccessful();
});
