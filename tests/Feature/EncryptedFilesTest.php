<?php

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use App\Accounts\InboundAddresses;
use App\Accounts\People;
use App\School\ReminderStore;
use App\School\SchoolStore;
use App\Services\BusStore;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

function useKey(string $key, array $previous = []): void
{
    config(['app.key' => $key, 'app.previous_keys' => $previous]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstances();
    Cache::flush();
}

function newKey(): string
{
    return 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));
}

/**
 * Two households with something in every kind of file.
 */
function fillSite(): string
{
    config(['school.inbound_address' => 'school@site.test']);
    makeAdmin();
    app(People::class)->invite('gran@example.com');
    $second = app(People::class)->withEmail('gran@example.com')['household'];

    foreach ([Households::FIRST, $second] as $id) {
        app(CurrentHousehold::class)->during($id, function () {
            app(BusStore::class)->setDeviceToken('device-token');
            app(SchoolStore::class)->saveSettings(schoolSettings());
            app(ReminderStore::class)->save('Violin', '16:00', '2026-10-05', null, false);
            app(InboundAddresses::class)->current();
        });
    }

    return $second;
}

/**
 * @return array<string, string>
 */
function filesOnDisk(): array
{
    $files = Storage::disk()->allFiles();

    return array_combine($files, array_map(fn (string $file) => Storage::disk()->get($file), $files));
}

it('saves nothing anyone could read without the key', function () {
    $second = fillSite();
    $files = filesOnDisk();

    expect($files)->toHaveKeys(['people.json', 'inbound-addresses.json', 'bus.json', 'school.json', 'reminders.json', "households/{$second}/school.json"]);

    foreach ($files as $contents) {
        expect($contents.base64_decode($contents))->not->toMatch('/example\.com|device-token|Reception|Violin|Angel/');
        expect(json_decode(Crypt::decryptString($contents), true))->toBeArray();
    }
});

it('caches it encrypted too', function () {
    app(ReminderStore::class)->save('Violin', '16:00', '2026-10-05', null, false);
    app(ReminderStore::class)->current();

    expect(Cache::get('reminder-store'))->toBeString()->toBe(Storage::disk()->get('reminders.json'));
});

it('reads a file from before, and encrypts it when it is next saved', function () {
    Storage::disk()->put('bus.json', '{"device_token": "from-before", "kept": true}');

    expect(app(BusStore::class)->deviceToken())->toBe('from-before');

    app(BusStore::class)->setDeviceToken('new-token');
    expect(savedJson('bus.json'))->toBe(['device_token' => 'new-token', 'kept' => true]);
});

it('encrypts every file from before, and can undo it', function () {
    $second = fillSite();
    // Left behind by a household that has nobody in it any more.
    Storage::disk()->put('households/abcdefgh12345678/school.json', '{"settings": {"class": "Reception"}}');

    $this->artisan('bus:encrypt-files', ['--undo' => true])->assertSuccessful();
    $plain = filesOnDisk();
    expect($plain)->each->toStartWith('{')
        ->and($plain["households/{$second}/school.json"])->toContain('Reception');

    $this->artisan('bus:encrypt-files')->expectsOutputToContain('Encrypted files: '.count($plain))->assertSuccessful();

    foreach (filesOnDisk() as $file => $contents) {
        expect($contents)->not->toStartWith('{')
            ->and(savedJson($file))->toBe(json_decode($plain[$file], true));
    }
    expect(array_keys(filesOnDisk()))->toBe(array_keys($plain));
});

it('leaves a file it cannot read alone, and does the rest', function () {
    Storage::disk()->put('people.json', '{"people": {}}');
    Storage::disk()->put('school.json', '{broken');
    Storage::disk()->put('bus.json', '{"device_token": "abc"}');

    $this->artisan('bus:encrypt-files')->assertFailed();

    expect(Storage::disk()->get('school.json'))->toBe('{broken')
        ->and(savedJson('bus.json'))->toBe(['device_token' => 'abc']);
});

it('refuses to read or replace a file saved with another key', function () {
    app(BusStore::class)->setDeviceToken('device-token');
    $saved = Storage::disk()->get('bus.json');
    useKey(newKey());

    expect(fn () => app(BusStore::class)->deviceToken())->toThrow(RuntimeException::class, 'APP_KEY')
        ->and(fn () => app(BusStore::class)->setDeviceToken('other'))->toThrow(RuntimeException::class, 'APP_KEY')
        ->and(Storage::disk()->get('bus.json'))->toBe($saved);
});

it('moves the files to a new key', function () {
    fillSite();
    $old = config('app.key');
    $new = newKey();

    useKey($new, [$old]);
    expect(app(BusStore::class)->deviceToken())->toBe('device-token');
    $this->artisan('bus:encrypt-files')->assertSuccessful();

    useKey($new);
    expect(app(BusStore::class)->deviceToken())->toBe('device-token')
        ->and(app(People::class)->owner()['email'])->toBe('ross@example.com');
});
