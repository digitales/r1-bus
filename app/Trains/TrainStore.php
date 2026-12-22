<?php

namespace App\Trains;

use App\Services\JsonFile;

/**
 * The train journeys, in one JSON file on the default disk.
 */
final class TrainStore
{
    private JsonFile $json;

    public function __construct()
    {
        $this->json = new JsonFile('trains.json', 'train-store');
    }

    /**
     * @return array<string, Journey> keyed by id, in the order they were added
     */
    public function journeys(): array
    {
        $journeys = [];

        foreach ($this->json->read()['journeys'] ?? [] as $saved) {
            $journey = new Journey(
                new Station($saved['from']['crs'], $saved['from']['name']),
                new Station($saved['to']['crs'], $saved['to']['name']),
            );
            $journeys[$journey->id()] = $journey;
        }

        return $journeys;
    }

    public function journey(string $id): ?Journey
    {
        return $this->journeys()[$id] ?? null;
    }

    public function add(Journey ...$added): void
    {
        $journeys = $this->journeys();

        foreach ($added as $journey) {
            $journeys[$journey->id()] = $journey;
        }

        $this->save($journeys);
    }

    public function remove(string $id): void
    {
        $journeys = $this->journeys();
        unset($journeys[$id]);
        $this->save($journeys);
    }

    /**
     * @param  array<string, Journey>  $journeys
     */
    private function save(array $journeys): void
    {
        $this->json->write(fn (array $data) => ['journeys' => array_map(fn (Journey $journey) => [
            'from' => ['crs' => $journey->from->crs, 'name' => $journey->from->name],
            'to' => ['crs' => $journey->to->crs, 'name' => $journey->to->name],
        ], array_values($journeys))] + $data);
    }
}
