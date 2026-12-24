<?php

use App\Services\BusStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

/**
 * Swap the default disk for one that behaves like a bucket in trouble.
 */
function brokenDisk(?string $get = null, bool $put = false): Filesystem
{
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->andReturn(true);
    $disk->shouldReceive('get')->andReturn($get);
    $disk->shouldReceive('put')->andReturn($put)->byDefault();
    Storage::shouldReceive('disk')->andReturn($disk);

    return $disk;
}

it('reads a missing file as empty', function () {
    $store = app(BusStore::class);

    expect($store->deviceToken())->toBeNull()
        ->and($store->admin())->toBeNull();

    Storage::disk()->assertMissing('bus.json');
});

it('round trips the token and the admin', function () {
    $store = app(BusStore::class);

    $store->setDeviceToken('token-token');
    $store->setAdmin('ross@example.com', 'hash');

    expect($store->deviceToken())->toBe('token-token')
        ->and($store->admin())->toMatchArray(['email' => 'ross@example.com', 'password' => 'hash']);
});

it('shows a write on the next read even though reads are cached', function () {
    $store = app(BusStore::class);

    expect($store->deviceToken())->toBeNull();
    $store->setDeviceToken('token-token');

    expect($store->deviceToken())->toBe('token-token');
});

it('reads the disk at most once a minute', function () {
    $store = app(BusStore::class);
    $store->setDeviceToken('token-token');
    expect($store->deviceToken())->toBe('token-token');

    Storage::disk()->delete('bus.json');
    $this->travel(59)->seconds();
    expect($store->deviceToken())->toBe('token-token');

    $this->travel(2)->seconds();
    expect($store->deviceToken())->toBeNull();
});

it('throws on invalid JSON and leaves the file as it was', function () {
    Storage::disk()->put('bus.json', '{"device_token": "abc"');
    $store = app(BusStore::class);

    expect(fn () => $store->deviceToken())->toThrow(RuntimeException::class)
        ->and(fn () => $store->setDeviceToken('new'))->toThrow(RuntimeException::class)
        ->and(Storage::disk()->get('bus.json'))->toBe('{"device_token": "abc"');
});

it('throws when a write fails', function () {
    brokenDisk(get: '{}', put: false);

    expect(fn () => app(BusStore::class)->setDeviceToken('token-token'))->toThrow(RuntimeException::class);
});

it('throws when the file exists but cannot be read, and does not overwrite it', function () {
    $disk = brokenDisk(get: null);
    $disk->shouldNotReceive('put');
    $store = app(BusStore::class);

    expect(fn () => $store->deviceToken())->toThrow(RuntimeException::class)
        ->and(fn () => $store->setDeviceToken('token-token'))->toThrow(RuntimeException::class);
});

it('waits for another change to finish before making its own', function () {
    $store = app(BusStore::class);
    $store->setAdmin('ross@example.com', 'hash');
    $lock = Cache::lock('bus-store:lock', 60);
    $lock->get();

    Sleep::fake();
    Sleep::whenFakingSleep(fn () => $lock->release());
    $store->setDeviceToken('token-token');

    Sleep::assertSleptTimes(1);
    expect($store->admin()['email'])->toBe('ross@example.com')
        ->and($store->deviceToken())->toBe('token-token');
});
