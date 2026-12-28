<?php

namespace App\Services;

/**
 * The R1's token and which devices the household has, in one JSON file on the default disk. An older file can also
 * hold the R1's stops, see StopList, and the one login there was, see People.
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
     * @return list<string>|null null until someone has said, see Devices
     */
    public function devices(): ?array
    {
        $devices = $this->json->read()['devices'] ?? null;

        return is_array($devices) ? array_values($devices) : null;
    }

    /**
     * @param  list<string>  $devices
     */
    public function setDevices(array $devices): void
    {
        $this->json->write(fn (array $data) => ['devices' => $devices] + $data);
    }
}
