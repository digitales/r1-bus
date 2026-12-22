<?php

namespace App\Services;

use App\Data\Stop;
use App\Enums\Direction;
use App\Enums\Slot;
use App\Exceptions\TflUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class ArrivalsService
{
    public function __construct(private TflClient $tfl, private StopList $stops) {}

    public function forSlot(Slot $slot, Direction $direction = Direction::Outward): ?ArrivalsResult
    {
        $stop = $this->stops->forR1($slot, $direction);

        if ($stop === null) {
            return null;
        }

        [$snapshot, $stale] = $this->fetch($stop->naptanId);

        return $this->result($stop, $snapshot, $stale);
    }

    /**
     * The next buses at a stop, on the given routes only. An empty list of
     * routes means every route.
     *
     * @param  list<string>  $routes
     * @return array{arrivals: list<array{route: string, destination: string, expected_at: int}>, fetched_at: int, stale: bool}
     *
     * @throws TflUnavailable
     */
    public function upcoming(string $naptanId, array $routes = []): array
    {
        [$snapshot, $stale] = $this->fetch($naptanId);
        $routes = array_map(strtoupper(...), $routes);

        $arrivals = array_filter(
            $this->notGone($snapshot['arrivals']),
            fn (array $arrival) => $routes === [] || in_array(strtoupper($arrival['route']), $routes, true),
        );

        return ['arrivals' => array_values($arrivals), 'fetched_at' => $snapshot['fetched_at'], 'stale' => $stale];
    }

    /**
     * @return array{0: array{fetched_at: int, arrivals: list<array{route: string, destination: string, expected_at: int}>}, 1: bool}
     */
    private function fetch(string $naptanId): array
    {
        $freshKey = "arrivals:fresh:{$naptanId}";
        $lastGoodKey = "arrivals:last-good:{$naptanId}";

        if ($snapshot = Cache::get($freshKey)) {
            return [$snapshot, false];
        }

        try {
            $snapshot = [
                'fetched_at' => now()->getTimestamp(),
                'arrivals' => $this->snapshot($this->tfl->arrivals($naptanId)),
            ];
        } catch (TflUnavailable $exception) {
            $lastGood = Cache::get($lastGoodKey);

            if ($lastGood === null) {
                throw $exception;
            }

            return [$lastGood, true];
        }

        Cache::put($freshKey, $snapshot, config('bus.cache_seconds'));
        Cache::put($lastGoodKey, $snapshot, now()->addMinutes(config('bus.stale_minutes')));

        return [$snapshot, false];
    }

    /**
     * A bus more than 30 seconds past its expected time has gone.
     */
    private function notGone(array $arrivals): array
    {
        return array_filter($arrivals, fn (array $arrival) => $arrival['expected_at'] - now()->getTimestamp() >= -30);
    }

    /**
     * @return list<array{route: string, destination: string, expected_at: int}>
     */
    private function snapshot(array $predictions): array
    {
        $arrivals = [];

        foreach ($predictions as $prediction) {
            if (! is_array($prediction) || ! isset($prediction['lineName'], $prediction['expectedArrival'])) {
                continue;
            }

            try {
                $expectedAt = CarbonImmutable::parse($prediction['expectedArrival'])->getTimestamp();
            } catch (Throwable) {
                continue;
            }

            $arrivals[] = [
                'route' => (string) $prediction['lineName'],
                'destination' => (string) ($prediction['destinationName'] ?? ''),
                'expected_at' => $expectedAt,
            ];
        }

        usort($arrivals, fn (array $a, array $b) => $a['expected_at'] <=> $b['expected_at']);

        return $arrivals;
    }

    private function result(Stop $stop, array $snapshot, bool $stale): ArrivalsResult
    {
        $now = now()->getTimestamp();
        $arrivals = [];

        foreach ($this->notGone($snapshot['arrivals']) as $arrival) {
            $seconds = $arrival['expected_at'] - $now;

            $arrivals[] = [
                'route' => $arrival['route'],
                'destination' => $arrival['destination'],
                'minutes' => max(0, intdiv($seconds, 60)),
            ];
        }

        return new ArrivalsResult(
            stop: $stop,
            arrivals: array_slice($arrivals, 0, config('bus.max_arrivals')),
            fetchedAt: CarbonImmutable::createFromTimestamp($snapshot['fetched_at']),
            stale: $stale,
        );
    }
}
