<?php

use App\Enums\TextSize;
use App\Livewire\ReaderLayout;
use App\School\SchoolStore;
use App\School\ScreenLayout;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(makeAdmin());
    $this->store = app(SchoolStore::class);
});

function layoutOrder(): array
{
    return array_column(app(SchoolStore::class)->layout()->modules, 'id');
}

it('starts with the standard layout and saves each move', function () {
    expect(layoutOrder())->toBe(['book', 'phonics', 'maths', 'dates']);

    Livewire::test(ReaderLayout::class)
        ->assertDontSee('Back to the standard layout')
        ->call('move', 'dates', 0)
        ->assertSee('Saved.')
        ->call('move', 'book', 3);

    expect(layoutOrder())->toBe(['dates', 'phonics', 'maths', 'book']);

    Livewire::test(ReaderLayout::class)->call('startAgain');
    expect(layoutOrder())->toBe(['book', 'phonics', 'maths', 'dates']);
});

it('ignores a move or a switch for a part that does not exist', function () {
    Livewire::test(ReaderLayout::class)->call('move', 'weather', 0)->call('toggle', 'weather', 'shown')->call('toggle', 'book', 'id');

    expect($this->store->layout()->modules)->toBe(ScreenLayout::from(null)->modules);
});

it('never hides the dates', function () {
    Livewire::test(ReaderLayout::class)->call('toggle', 'dates', 'shown')->call('toggle', 'dates', 'half');

    expect(collect($this->store->layout()->modules)->firstWhere('id', 'dates'))->toBe(['id' => 'dates', 'half' => false, 'shown' => true]);
});

it('mends a saved layout that is missing parts or has strange ones', function () {
    $layout = ScreenLayout::from([['id' => 'maths', 'half' => false], ['id' => 'gone'], ['id' => 'maths', 'half' => true], 'text']);

    expect(array_column($layout->modules, 'id'))->toBe(['maths', 'book', 'phonics', 'dates'])
        ->and($layout->modules[0])->toBe(['id' => 'maths', 'half' => false, 'shown' => true]);
});

it('sends the reader the chosen parts in order', function () {
    $this->store->saveSettings(schoolSettings());
    $topic = ['text' => 'Made up', 'detail' => null, 'quote' => null];
    $this->store->publish(['week_commencing' => '2026-10-05', 'book' => $topic, 'phonics' => $topic, 'maths' => $topic, 'events' => [], 'weekly' => []], 'x');
    Livewire::test(ReaderLayout::class)->call('move', 'maths', 0)->call('toggle', 'phonics', 'shown');
    $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00', 'Europe/London'));

    $screen = $this->withToken($this->store->readerToken())->getJson('/api/reader/screen')->json();

    expect(array_column($screen['topics'], 'key'))->toBe(['maths', 'book'])
        ->and(array_column($screen['modules'], 'id'))->toBe(['maths', 'book', 'dates']);
});

it('survives saving the settings', function () {
    $this->store->saveLayout($this->store->layout()->move('dates', 0));
    $this->store->saveSettings(schoolSettings());

    expect(layoutOrder()[0])->toBe('dates');
});

it('saves the text size and sends it to the reader', function () {
    $this->store->saveSettings(schoolSettings());
    $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00', 'Europe/London'));
    $ask = fn () => $this->withToken($this->store->readerToken())->getJson('/api/reader/screen')->json();
    $before = $ask();

    Livewire::test(ReaderLayout::class)->assertDontSee('1.4.0')->call('resize', 'largest')->assertSee('Saved.')->assertSee('1.4.0');
    $after = $ask();

    expect($before['text_size'])->toBe('standard')->and($after['text_size'])->toBe('largest')->and($after['image'])->not->toBe($before['image']);

    Livewire::test(ReaderLayout::class)->call('resize', 'gigantic');
    expect($this->store->textSize())->toBe(TextSize::Largest);
});
