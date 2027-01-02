<?php

namespace App\Livewire;

use App\Enums\DashboardTheme;
use App\Exceptions\TflUnavailable;
use App\Exceptions\TrainsUnavailable;
use App\School\FirstSteps;
use App\School\ScreenBuilder;
use App\Services\ArrivalsService;
use App\Services\BusWarnings;
use App\Services\StopList;
use App\Trains\DeparturesService;
use App\Trains\Journey;
use App\Trains\TrainStore;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The next buses and trains from everywhere this household has saved. Lazy,
 * because it waits for TfL and National Rail.
 */
#[Lazy]
class DashboardTravel extends Component
{
    #[Locked]
    public DashboardTheme $theme = DashboardTheme::DEFAULT;

    private const BUSES = 3;

    /** At the stop the timeline is for right now. */
    private const BUSES_NOW = 6;

    private const TRAINS = 3;

    public function placeholder(): View
    {
        return view('livewire.dashboard-travel-loading');
    }

    public function render(StopList $stops, TrainStore $journeys, ScreenBuilder $screens, ArrivalsService $arrivals, BusWarnings $warnings, DeparturesService $departures, FirstSteps $steps): View
    {
        $now = CarbonImmutable::now(config('bus.timezone'));
        $block = $screens->blockAt($now);
        // What the timeline is for right now comes first.
        $first = fn (array $all, ?string $key) => isset($all[$key ?? '']) ? [$key => $all[$key]] + $all : $all;

        return view('livewire.dashboard-travel', [
            'new' => $steps->needed(),
            'now' => $now,
            'stop' => $block['stop'] ?? null,
            'journey' => $block['journey'] ?? null,
            'trainsFirst' => ($block['journey'] ?? null) !== null,
            'stops' => collect($first($stops->all(), $block['stop'] ?? null))
                ->map(fn (array $stop, string $key) => ['stop' => $stop] + $this->buses($arrivals, $warnings, $stop, $now, $key === ($block['stop'] ?? null) ? self::BUSES_NOW : self::BUSES))->all(),
            'journeys' => array_map(fn (Journey $journey) => ['journey' => $journey] + $this->trains($departures, $journey), $first($journeys->journeys(), $block['journey'] ?? null)),
        ]);
    }

    private function buses(ArrivalsService $arrivals, BusWarnings $warnings, array $stop, CarbonImmutable $now, int $most): array
    {
        $routes = $stop['routes'] ?? [];

        try {
            $result = $arrivals->upcoming($stop['naptan_id'], $routes);
        } catch (TflUnavailable) {
            return ['buses' => null, 'warnings' => [], 'stale' => false];
        }

        return [
            'buses' => array_map(fn (array $bus) => $bus + ['minutes' => max(0, intdiv($bus['expected_at'] - $now->getTimestamp(), 60))], array_slice($result['arrivals'], 0, $most)),
            'warnings' => $result['stale'] ? [] : array_slice($warnings->at($stop, $routes ?: array_column($result['arrivals'], 'route'), $now), 0, config('school.max_bus_warnings')),
            'stale' => $result['stale'],
        ];
    }

    private function trains(DeparturesService $departures, Journey $journey): array
    {
        try {
            $result = $departures->next($journey);
        } catch (TrainsUnavailable $exception) {
            return ['trains' => null, 'problem' => $exception->getMessage(), 'stale' => false];
        }

        return ['trains' => array_slice($result->trains, 0, self::TRAINS), 'problem' => null, 'stale' => $result->stale];
    }
}
