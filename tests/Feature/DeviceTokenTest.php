<?php

use App\Accounts\Households;
use App\Services\BusStore;
use App\Services\DeviceToken;

it('creates a long token on first use and keeps it', function () {
    $tokens = app(DeviceToken::class);

    $first = $tokens->current();

    expect(strlen($first))->toBe(48)
        ->and($tokens->current())->toBe($first)
        ->and(app(BusStore::class)->deviceToken())->toBe($first);
});

it('invalidates the old token when regenerated', function () {
    $tokens = app(DeviceToken::class);
    $old = $tokens->current();

    $new = $tokens->regenerate();

    expect($new)->not->toBe($old)
        ->and(app(Households::class)->withDeviceToken($old))->toBeNull()
        ->and(app(Households::class)->withDeviceToken($new))->toBe(Households::FIRST)
        ->and(app(BusStore::class)->deviceToken())->toBe($new);
});
