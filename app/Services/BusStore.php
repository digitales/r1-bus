<?php

namespace App\Services;

use App\Data\Stop;
use App\Enums\Direction;
use App\Enums\Slot;

/**
 * What the bus side remembers, in one JSON file on the default disk: the
 * stops, the device token and the admin login.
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

    public function stop(Slot $slot, Direction $direction): ?Stop
    {
        return $this->stops()[$slot->value][$direction->value] ?? null;
    }

    /**
     * @return array<string, array<string, Stop>> keyed by slot, then direction
     */
    public function stops(): array
    {
        $saved = $this->json->read()['stops'] ?? [];
        $stops = [];

        foreach (Slot::cases() as $slot) {
            foreach (Direction::cases() as $direction) {
                $stop = $saved[$slot->value][$direction->value] ?? null;

                // A stop without an id or a name cannot be shown, so it counts as unset.
                if (is_array($stop) && is_string($stop['naptan_id'] ?? null) && is_string($stop['name'] ?? null)) {
                    $stops[$slot->value][$direction->value] = new Stop(
                        $slot,
                        $direction,
                        $stop['naptan_id'],
                        $stop['name'],
                        $stop['stop_letter'] ?? null,
                        $stop['towards'] ?? null,
                    );
                }
            }
        }

        return $stops;
    }

    public function saveStop(Stop $stop): void
    {
        $this->json->write(function (array $data) use ($stop) {
            if (! is_array($data['stops'] ?? null)) {
                $data['stops'] = [];
            }

            if (! is_array($data['stops'][$stop->slot->value] ?? null)) {
                $data['stops'][$stop->slot->value] = [];
            }

            $data['stops'][$stop->slot->value][$stop->direction->value] = [
                'naptan_id' => $stop->naptanId,
                'name' => $stop->name,
                'stop_letter' => $stop->stopLetter,
                'towards' => $stop->towards,
            ];

            return $data;
        });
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
     * @return array{email: string, password: string}|null
     */
    public function admin(): ?array
    {
        $admin = $this->json->read()['admin'] ?? null;

        if (! is_array($admin) || ! is_string($admin['email'] ?? null) || ! is_string($admin['password'] ?? null)) {
            return null;
        }

        return ['email' => $admin['email'], 'password' => $admin['password']];
    }

    public function setAdmin(string $email, string $passwordHash): void
    {
        $this->json->write(fn (array $data) => ['admin' => ['email' => $email, 'password' => $passwordHash]] + $data);
    }
}
