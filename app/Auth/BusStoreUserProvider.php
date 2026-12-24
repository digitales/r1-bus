<?php

namespace App\Auth;

use App\Services\BusStore;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Hash;

/**
 * Signs in the one admin kept in BusStore. The user id is the email and the
 * session key, so a login stops working once the key has changed. Sessions live
 * in cookies, so nothing else on the server could end one.
 */
final class BusStoreUserProvider implements UserProvider
{
    public function __construct(private BusStore $store) {}

    public function retrieveById($identifier): ?Authenticatable
    {
        $admin = $this->admin();

        return $admin !== null && hash_equals($admin->getAuthIdentifier(), (string) $identifier) ? $admin : null;
    }

    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        $admin = $this->admin();

        if ($admin !== null && strcasecmp($admin->email, (string) ($credentials['email'] ?? '')) === 0) {
            return $admin;
        }

        // As slow as checking a password, so the time taken does not say which email is right.
        Hash::make('no such admin');

        return null;
    }

    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        return Hash::check((string) ($credentials['password'] ?? ''), $user->getAuthPassword());
    }

    // There is nowhere to keep a remember token, so logins last as long as the session.
    public function retrieveByToken($identifier, $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, $token): void {}

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void {}

    private function admin(): ?GenericUser
    {
        $admin = $this->store->admin();

        if ($admin === null) {
            return null;
        }

        return new GenericUser([
            'id' => $admin['email'].'|'.$admin['session_key'],
            'email' => $admin['email'],
            'password' => $admin['password'],
            'remember_token' => null,
        ]);
    }
}
