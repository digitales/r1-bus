<?php

namespace App\Trains;

use App\Exceptions\TrainsUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class NationalRailClient
{
    public function hasKey(): bool
    {
        return filled(config('services.national_rail.key'));
    }

    /**
     * The live board at one station, with only the trains that go on to another.
     *
     * @return array<string, mixed>
     *
     * @throws TrainsUnavailable
     */
    public function board(string $from, string $to): array
    {
        if (! $this->hasKey()) {
            throw new TrainsUnavailable('There is no National Rail key on the server yet.');
        }

        try {
            $response = Http::baseUrl(config('services.national_rail.base_url'))
                ->withHeaders(['x-apikey' => config('services.national_rail.key')])
                ->acceptJson()
                ->timeout(5)
                ->retry(2, 200, throw: false)
                ->get('/api/20220120/GetDepBoardWithDetails/'.rawurlencode($from), [
                    'numRows' => config('trains.max_trains'),
                    'timeWindow' => config('trains.look_ahead_minutes'),
                    'filterCrs' => $to,
                    'filterType' => 'to',
                ]);
        } catch (ConnectionException $exception) {
            throw new TrainsUnavailable('Could not reach National Rail.', previous: $exception);
        }

        if ($response->unauthorized() || $response->forbidden()) {
            throw new TrainsUnavailable('National Rail refused the key. Check it, and that its subscription is to Live Departure Board.');
        }

        if ($response->failed()) {
            throw new TrainsUnavailable("National Rail answered {$response->status()}.");
        }

        $board = $response->json();

        if (! is_array($board) || ! isset($board['generatedAt'])) {
            throw new TrainsUnavailable('National Rail sent something that was not a departure board.');
        }

        return $board;
    }
}
