<?php

use App\Data\Stop;
use App\Enums\Direction;
use App\Enums\Slot;
use App\Services\BusStore;
use App\Services\DeviceToken;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->beforeEach(function () {
        Http::preventStrayRequests();
        Storage::fake('local');
        // The app has no database. Anything that reaches for one fails loudly.
        config(['database.default' => 'none']);
        Sleep::fake();
        // So the suite passes without a front end build.
        $this->withoutVite();
    })
    ->in('Feature', 'Unit');

/**
 * A TfL arrival prediction with only the fields the app reads.
 */
function tflPrediction(string $line, string $destination, DateTimeInterface $expected): array
{
    return [
        'lineName' => $line,
        'destinationName' => $destination,
        'expectedArrival' => gmdate('Y-m-d\TH:i:s\Z', $expected->getTimestamp()),
        'timeToStation' => $expected->getTimestamp() - now()->getTimestamp(),
    ];
}

function deviceUrl(string $path = ''): string
{
    return '/r1/'.app(DeviceToken::class)->current().$path;
}

/**
 * Save a stop the way the admin page would.
 */
function saveStop(Slot $slot, string $naptanId, string $name, Direction $direction = Direction::Outward): Stop
{
    $stop = new Stop($slot, $direction, $naptanId, $name, 'F', 'Holborn');
    app(BusStore::class)->saveStop($stop);

    return $stop;
}

/**
 * Every saved stop, in slot then direction order.
 *
 * @return list<Stop>
 */
function savedStops(): array
{
    return collect(app(BusStore::class)->stops())->flatten()->all();
}

/**
 * Store an admin login and return the user the app would sign in.
 */
function makeAdmin(string $email = 'ross@example.com', string $password = 'correct-horse-battery'): Authenticatable
{
    app(BusStore::class)->setAdmin($email, Hash::make($password));

    return Auth::getProvider()->retrieveById($email);
}

/**
 * Reader settings with invented dates and stops.
 */
function schoolSettings(array $overrides = []): array
{
    return $overrides + [
        'class' => 'Reception',
        'terms' => [
            ['start' => '2026-09-02', 'end' => '2026-10-23'],
            ['start' => '2026-11-02', 'end' => '2026-12-18'],
        ],
        'closed' => ['2026-10-12'],
        'normal_finish' => '15:15',
        'stops' => [
            'out' => ['naptan_id' => '490000007F', 'name' => 'Angel Station', 'letter' => 'F', 'heading' => 'To Holborn', 'routes' => ['73', 'sl9']],
            'back' => ['naptan_id' => '490000129E', 'name' => 'Holborn Station', 'letter' => null, 'heading' => 'To Angel', 'routes' => []],
        ],
        'periods' => [
            ['start' => '08:20', 'end' => '09:00', 'stop' => 'out'],
            ['start' => '09:00', 'end' => '09:30', 'stop' => 'back'],
            ['start' => '14:30', 'end' => '15:15', 'stop' => 'out', 'follows_finish' => true],
            ['start' => '15:15', 'end' => '16:00', 'stop' => 'back', 'follows_finish' => true],
        ],
        'allowed_senders' => ['school.test', 'me@home.test'],
    ];
}

/**
 * A National Rail departure board with only the fields the app reads.
 */
function trainBoard(array $services): array
{
    return ['generatedAt' => now()->toIso8601String(), 'locationName' => 'London Kings Cross', 'crs' => 'KGX', 'trainServices' => $services];
}

/**
 * @param  array{0: string, 1: string}  $arrives  scheduled and expected at Cambridge
 */
function trainService(string $scheduled, string $expected, array $overrides = [], array $arrives = ['09:00', 'On time']): array
{
    return $overrides + [
        'std' => $scheduled,
        'etd' => $expected,
        'platform' => '4',
        'isCancelled' => false,
        'destination' => [['locationName' => 'Ely', 'crs' => 'ELY']],
        'subsequentCallingPoints' => [['callingPoint' => [
            ['locationName' => 'Cambridge', 'crs' => 'CBG', 'st' => $arrives[0], 'et' => $arrives[1]],
            ['locationName' => 'Ely', 'crs' => 'ELY', 'st' => '09:20', 'et' => 'On time'],
        ]]],
    ];
}
