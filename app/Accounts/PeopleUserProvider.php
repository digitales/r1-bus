<?php

namespace App\Accounts;

use App\Enums\DashboardTheme;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Signs in the people kept in People. The user id is the email and the session
 * key, so a login stops working once the key has changed. Sessions live
 * in cookies, so nothing else on the server could end one.
 */
final class PeopleUserProvider implements UserProvider
{
    public function __construct(private People $people) {}

    public function retrieveById($identifier): ?Authenticatable
    {
        $user = $this->user(Str::beforeLast((string) $identifier, '|'));

        return $user !== null && hash_equals($user->getAuthIdentifier(), (string) $identifier) ? $user : null;
    }

    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        $user = $this->user((string) ($credentials['email'] ?? ''));

        if ($user === null) {
            // As slow as checking a password, so the time taken does not say which email is right.
            Hash::make('no such person');
        }

        return $user;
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

    /**
     * Someone who has not used their invitation has no password, so for now
     * they are nobody.
     */
    private function user(string $email): ?GenericUser
    {
        $person = $this->people->withEmail($email);

        if ($person === null || $person['password'] === null) {
            return null;
        }

        return new GenericUser([
            'id' => $person['email'].'|'.$person['session_key'],
            'person' => $person['id'],
            'email' => $person['email'],
            'password' => $person['password'],
            'household' => $person['household'],
            'organiser' => $person['organiser'],
            'owner' => $person['owner'],
            'theme' => DashboardTheme::tryFrom($person['theme'] ?? '') ?? DashboardTheme::DEFAULT,
            'remember_token' => null,
        ]);
    }
}
