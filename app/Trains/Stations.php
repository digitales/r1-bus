<?php

namespace App\Trains;

/**
 * Every National Rail station, from resources/data/stations.json.
 */
final class Stations
{
    /** @var array<string, string>|null names keyed by code */
    private ?array $names = null;

    /**
     * @return list<Station>
     */
    public function all(): array
    {
        $names = $this->names();

        return array_map(fn (string $crs, string $name) => new Station($crs, $name), array_keys($names), $names);
    }

    /**
     * The station someone typed: a name, a code, or both as the list offers them.
     */
    public function find(string $typed): ?Station
    {
        $typed = trim($typed);

        if (preg_match('/\(([a-z]{3})\)$/i', $typed, $match) === 1) {
            $typed = $match[1];
        }

        $crs = strtoupper($typed);

        if (! isset($this->names()[$crs])) {
            $crs = array_find_key($this->names(), fn (string $name) => mb_strtolower($name) === mb_strtolower($typed));
        }

        return $crs === null ? null : new Station($crs, $this->names()[$crs]);
    }

    /**
     * @return array<string, string>
     */
    private function names(): array
    {
        return $this->names ??= json_decode(file_get_contents(resource_path('data/stations.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
