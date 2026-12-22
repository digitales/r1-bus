<?php

namespace App\Trains;

use App\Exceptions\TrainsUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class DeparturesService
{
    public function __construct(private NationalRailClient $client) {}

    /**
     * @throws TrainsUnavailable
     */
    public function next(Journey $journey): Departures
    {
        [$snapshot, $stale] = $this->fetch($journey);
        $now = now()->getTimestamp();
        $trains = array_map(fn (array $train) => new Train(...$train), $snapshot['trains']);

        return new Departures(
            array_values(array_filter($trains, fn (Train $train) => ! $train->hasGone($now))),
            CarbonImmutable::createFromTimestamp($snapshot['fetched_at'], config('bus.timezone')),
            $stale,
        );
    }

    /**
     * @return array{0: array{fetched_at: int, trains: list<array<string, mixed>>}, 1: bool}
     */
    private function fetch(Journey $journey): array
    {
        $freshKey = "departures:fresh:{$journey->id()}";
        $lastGoodKey = "departures:last-good:{$journey->id()}";

        if ($snapshot = Cache::get($freshKey)) {
            return [$snapshot, false];
        }

        try {
            $snapshot = [
                'fetched_at' => now()->getTimestamp(),
                'trains' => $this->trains($this->client->board($journey->from->crs, $journey->to->crs), $journey->to->crs),
            ];
        } catch (TrainsUnavailable $exception) {
            $lastGood = Cache::get($lastGoodKey);

            if ($lastGood === null) {
                throw $exception;
            }

            return [$lastGood, true];
        }

        Cache::put($freshKey, $snapshot, config('trains.cache_seconds'));
        Cache::put($lastGoodKey, $snapshot, now()->addMinutes(config('trains.stale_minutes')));

        return [$snapshot, false];
    }

    /**
     * Each train as the arguments for Train, because the cache keeps plain arrays.
     *
     * @return list<array<string, mixed>>
     */
    private function trains(array $board, string $to): array
    {
        try {
            $boardAt = CarbonImmutable::parse($board['generatedAt'])->setTimezone(config('bus.timezone'));
        } catch (Throwable) {
            throw new TrainsUnavailable('National Rail sent a board with no time on it.');
        }

        $trains = [];

        // The list is missing or null when there are no trains.
        foreach ($board['trainServices'] ?? [] as $service) {
            $scheduledAt = $this->timestamp($service['std'] ?? null, $boardAt);

            if ($scheduledAt === null) {
                continue;
            }

            $stop = $this->callingPoint($service, $to);
            // It can also run but skip the station this journey is to.
            $cancelled = ($service['isCancelled'] ?? false) || ($service['filterLocationCancelled'] ?? false)
                || ($stop['isCancelled'] ?? false) || ($service['etd'] ?? null) === 'Cancelled';

            $trains[] = [
                'destination' => implode(' and ', array_column($service['destination'] ?? [], 'locationName')),
                'scheduledAt' => $scheduledAt,
                'expectedAt' => $cancelled ? null : $this->expected($service['etd'] ?? null, $scheduledAt, $boardAt),
                'cancelled' => $cancelled,
                'platform' => $service['platform'] ?? null,
                'arrivesAt' => $cancelled ? null : $this->expected($stop['et'] ?? null, $this->timestamp($stop['st'] ?? null, $boardAt), $boardAt),
            ];
        }

        usort($trains, fn (array $a, array $b) => $a['scheduledAt'] <=> $b['scheduledAt']);

        return $trains;
    }

    /**
     * Where the train stops at the end of the journey. A train that divides has
     * a list of stops for each part.
     */
    private function callingPoint(array $service, string $crs): ?array
    {
        foreach ($service['subsequentCallingPoints'] ?? [] as $part) {
            foreach ($part['callingPoint'] ?? [] as $stop) {
                if (($stop['crs'] ?? null) === $crs) {
                    return $stop;
                }
            }
        }

        return null;
    }

    /**
     * National Rail sends "On time", a time, or a word such as "Delayed".
     */
    private function expected(?string $estimate, ?int $scheduledAt, CarbonImmutable $boardAt): ?int
    {
        return $estimate === 'On time' ? $scheduledAt : $this->timestamp($estimate, $boardAt);
    }

    /**
     * Times come as a clock time with no date, sometimes with a * after it for
     * an uncertain one. The board only looks a little way ahead, so the right day
     * is the one that puts the time closest to it.
     */
    private function timestamp(?string $clock, CarbonImmutable $boardAt): ?int
    {
        if ($clock === null || preg_match('/^([01]\d|2[0-3]):([0-5]\d)\*?$/', $clock, $match) !== 1) {
            return null;
        }

        $time = $boardAt->setTime((int) $match[1], (int) $match[2]);

        $time = match (true) {
            $time->lt($boardAt->subHours(12)) => $time->addDay(),
            $time->gt($boardAt->addHours(12)) => $time->subDay(),
            default => $time,
        };

        return $time->getTimestamp();
    }
}
