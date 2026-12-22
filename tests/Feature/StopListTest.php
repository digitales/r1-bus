<?php

use App\Enums\Direction;
use App\Enums\Slot;
use App\School\SchoolStore;
use App\Services\DeviceToken;
use App\Services\StopList;
use Illuminate\Support\Facades\Storage;

/**
 * Both files as they were when each device kept its own stops.
 */
function earlierStops(): void
{
    $stop = fn (string $id, string $name, ?string $letter, ?string $towards) => ['naptan_id' => $id, 'name' => $name, 'stop_letter' => $letter, 'towards' => $towards];

    Storage::disk()->put('school.json', json_encode(['reader_token' => 'reader-token', 'settings' => schoolSettings()]));
    Storage::disk()->put('bus.json', json_encode([
        'device_token' => 'device-token',
        'stops' => [
            'morning' => ['outward' => $stop('490000007F', 'Angel Station (TfL)', 'F', 'Holborn'), 'inward' => $stop('490000129X', 'Holborn Station', '->SE', 'Angel')],
            'afternoon' => ['outward' => $stop('490000129X', 'Holborn Station', '->SE', 'Angel'), 'inward' => ['name' => 'No id']],
            'evening' => ['outward' => $stop('490000001A', 'Unknown slot', null, null)],
        ],
    ]));
}

it('starts from the stops each device had, once each', function () {
    earlierStops();
    $stops = app(StopList::class);

    expect(array_keys($stops->all()))->toBe(['out', 'back', 'holborn-station'])
        ->and($stops->all()['out'])->toMatchArray(['name' => 'Angel Station', 'heading' => 'To Holborn', 'routes' => ['73', 'sl9'], 'towards' => 'Holborn'])
        ->and($stops->all()['holborn-station'])->toMatchArray(['letter' => '->SE', 'heading' => 'To Angel', 'routes' => []])
        ->and($stops->assigned())->toBe(['morning' => ['outward' => 'out', 'inward' => 'holborn-station'], 'afternoon' => ['outward' => 'holborn-station']])
        ->and(app(SchoolStore::class)->settings()->periods[1]['stop'])->toBe('back');

    Storage::disk()->assertMissing('stops.json');
});

it('keeps them, the choices and both tokens after either page saves', function (string $page) {
    earlierStops();
    $before = [app(StopList::class)->all(), app(StopList::class)->assigned()];

    match ($page) {
        'R1' => app(StopList::class)->assign(Slot::Morning, Direction::Outward, 'out'),
        'settings without stops' => app(SchoolStore::class)->changeSettings(['class' => 'Year 1']),
        'settings with stops' => app(SchoolStore::class)->saveSettings(schoolSettings()),
    };
    Storage::disk()->assertExists('stops.json');

    expect([app(StopList::class)->all(), app(StopList::class)->assigned()])->toBe($before)
        ->and(app(SchoolStore::class)->settings()->stops)->toHaveKeys(['out', 'back'])
        ->and(app(SchoolStore::class)->readerToken())->toBe('reader-token')
        ->and(app(DeviceToken::class)->current())->toBe('device-token');
})->with(['R1', 'settings without stops', 'settings with stops']);

it('keeps the older stops out once the list is empty', function () {
    earlierStops();
    $stops = app(StopList::class);
    array_map($stops->remove(...), array_keys($stops->all()));

    expect($stops->all())->toBe([])->and($stops->assigned())->toBe([])->and($stops->forR1(Slot::Morning, Direction::Outward))->toBeNull();
});

it('gives stops with the same name their own keys', function () {
    $stops = app(StopList::class);
    $angel = ['naptan_id' => '1A', 'name' => 'Angel Station', 'stop_letter' => 'A', 'towards' => null];

    expect([$stops->add($angel), $stops->add(['naptan_id' => '1B'] + $angel)])->toBe(['angel-station', 'angel-station-2'])
        ->and($stops->all()['angel-station']['heading'])->toBe('Angel Station');
});
