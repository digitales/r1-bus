<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * The R1's token and the admin login, in one JSON file on the default disk.
 * An older file can also hold the R1's stops, see StopList.
 */
final class BusStore
{
    private const FILE = 'bus.json';

    private const CACHE_KEY = 'bus-store';

    private JsonFile $json;

    public function __construct()
    {
        $this->json = new JsonFile(self::FILE, self::CACHE_KEY);
    }

    public function deviceToken(): ?string
    {
        $token = $this->json->read()['device_token'] ?? null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function setDeviceToken(string $token): void
    {
        $this->json->write(fn (array $data) => ['device_token' => $token] + $data);
    }

    /**
     * The session key changes when every login should end. It is empty until
     * the first time.
     *
     * @return array{email: string, password: string, session_key: string}|null
     */
    public function admin(): ?array
    {
        $admin = $this->json->read()['admin'] ?? null;

        if (! is_array($admin) || ! is_string($admin['email'] ?? null) || ! is_string($admin['password'] ?? null)) {
            return null;
        }

        return ['email' => $admin['email'], 'password' => $admin['password'], 'session_key' => (string) ($admin['session_key'] ?? '')];
    }

    public function setAdmin(string $email, string $passwordHash): void
    {
        $this->json->write(fn (array $data) => ['admin' => ['email' => $email, 'password' => $passwordHash, 'session_key' => Str::random(20)]] + $data);
    }

    /**
     * Sign the admin out of every browser.
     */
    public function endSessions(): void
    {
        $this->json->write(function (array $data) {
            if (is_array($data['admin'] ?? null)) {
                $data['admin']['session_key'] = Str::random(20);
            }

            return $data;
        });
    }
}
