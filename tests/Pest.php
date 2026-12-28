<?php

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use App\Accounts\People;
use App\Data\Stop;
use App\Enums\Device;
use App\Enums\Direction;
use App\Enums\Slot;
use App\School\SchoolStore;
use App\Services\Devices;
use App\Services\DeviceToken;
use App\Services\HostLookup;
use App\Services\StopList;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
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
        // Tests about one household can use its data directly.
        app(CurrentHousehold::class)->use(Households::FIRST);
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
 * Say the household has these, as on the devices page.
 */
function haveDevices(Device ...$devices): void
{
    foreach ($devices ?: Device::cases() as $device) {
        app(Devices::class)->choose($device, true);
    }
}

/**
 * Add a stop and show it on the R1, the way the admin pages would.
 */
function saveStop(Slot $slot, string $naptanId, string $name, Direction $direction = Direction::Outward): Stop
{
    $stops = app(StopList::class);
    $stops->assign($slot, $direction, $stops->add(['naptan_id' => $naptanId, 'name' => $name, 'stop_letter' => 'F', 'towards' => 'Holborn']));

    return $stops->forR1($slot, $direction);
}

/**
 * Say where websites are, so nothing asks the network. Any host not named here
 * is at a public address.
 *
 * @param  array<string, list<string>>  $addresses
 */
function fakeHosts(array $addresses = []): void
{
    app()->instance(HostLookup::class, new class($addresses) extends HostLookup
    {
        public function __construct(private array $known) {}

        public function addresses(string $host): array
        {
            return $this->known[$host] ?? ['93.184.215.14'];
        }
    });
}

/**
 * Store the owner's login and return the user the app would sign in.
 */
function makeAdmin(string $email = 'ross@example.com', string $password = 'correct-horse-battery'): Authenticatable
{
    app(People::class)->setOwner($email, Hash::make($password));

    return Auth::getProvider()->retrieveByCredentials(['email' => $email]);
}

/**
 * What a saved file says, decrypted.
 */
function savedJson(string $path): array
{
    return json_decode(Crypt::decryptString(Storage::disk()->get($path)), true, flags: JSON_THROW_ON_ERROR);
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

/**
 * What the X4 Pro is told to show at this time in London.
 */
function screenAt(string $time): TestResponse
{
    test()->travelTo(CarbonImmutable::parse($time, 'Europe/London'));

    return test()->withToken(app(SchoolStore::class)->readerToken())->getJson('/api/reader/screen');
}

/**
 * A one-page PDF with these lines, or whose page tree is its own child.
 */
function pdfFile(array $lines, bool $loop = false): string
{
    $words = implode(' 0 -14 Td ', array_map(fn (string $line) => "({$line}) Tj", $lines));
    $stream = "BT /F1 12 Tf 72 700 Td {$words} ET";
    $kids = $loop ? '2 0 R' : '3 0 R';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        "<< /Type /Pages /Kids [{$kids}] /Count 1 >>",
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = '';

    foreach ($objects as $index => $object) {
        $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
    }

    return $pdf."xref\n0 6\n0000000000 65535 f \n{$offsets}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF";
}
