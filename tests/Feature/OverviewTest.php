<?php

use App\Enums\Direction;
use App\Enums\Slot;
use App\Livewire\Overview;
use App\Livewire\ReaderPreview;
use App\School\SchoolStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
    $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00:00', 'Europe/London'));
});

it('lists what a new install still needs', function () {
    haveDevices();
    config(['services.openrouter.key' => null]);

    Livewire::test(Overview::class)
        ->assertSee('Add the term dates')
        ->assertSee('4 of the R1\'s 4 stops are not set')
        ->assertSee('OPENROUTER_API_KEY is not set');
});

it('says so when nothing is waiting, and shows the day', function () {
    config(['services.openrouter.key' => 'sk-secret']);
    app(SchoolStore::class)->saveSettings(schoolSettings());

    foreach (Slot::cases() as $slot) {
        foreach (Direction::cases() as $direction) {
            saveStop($slot, '490000007F', 'Angel Station', $direction);
        }
    }

    Livewire::test(Overview::class)
        ->assertSee('Nothing needs you')
        ->assertSee('Today, Monday 5 October')
        ->assertSeeInOrder(['08:20 to 09:00', 'To Holborn, from Angel Station'])
        ->assertDontSee('OPENROUTER_API_KEY')
        ->assertDontSee('sk-secret');
});

it('moves on to the next school day after the last buses', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());
    $this->travelTo(CarbonImmutable::parse('2026-10-09 16:00:00', 'Europe/London'));

    // Monday 12 October is a day off.
    Livewire::test(Overview::class)->assertSee('Next school day, Tuesday 13 October');
});

it('counts the emails that are waiting', function () {
    haveDevices();
    $email = ['subject' => '', 'text' => '', 'from' => '', 'sent_at' => 0, 'received_at' => now()->getTimestamp(), 'attachments' => 0, 'problem' => null, 'extraction' => null];
    app(SchoolStore::class)->saveEmail(['id' => 'a', 'status' => 'review'] + $email);
    app(SchoolStore::class)->saveEmail(['id' => 'b', 'status' => 'failed'] + $email);

    Livewire::test(Overview::class)
        ->assertSee('1 school email to check before it goes on the X4 Pro')
        ->assertSee('1 school email could not be read');
});

it('previews the reader with the buses it would show', function () {
    app(SchoolStore::class)->saveSettings(schoolSettings());
    $now = CarbonImmutable::parse('2026-10-05 08:30:00', 'Europe/London');
    $this->travelTo($now);
    Http::fake(['api.tfl.gov.uk/*' => Http::response([
        tflPrediction('73', 'Victoria', $now->addMinutes(4)->addSeconds(5)),
        tflPrediction('73', 'Victoria', $now->addSeconds(10)),
    ])]);

    Livewire::withoutLazyLoading()->test(ReaderPreview::class)
        ->assertSeeInOrder(['To Holborn', 'Angel Station, Stop F', '73', 'due', '73'])
        ->assertSeeHtml('aria-label="4"');
});
