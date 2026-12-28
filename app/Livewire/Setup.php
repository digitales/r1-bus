<?php

namespace App\Livewire;

use App\Livewire\Concerns\FindsStops;
use App\School\SchoolSettings;
use App\School\SchoolStore;
use App\School\SchoolYear;
use App\Services\StopList;
use App\Trains\TrainStore;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A new household's first few minutes: the school, the stops and when they
 * travel. Every step can be skipped and changed later in the admin.
 */
class Setup extends Component
{
    use FindsStops;

    public const STEPS = 3;

    /** One past the last step says what to do next. */
    #[Url]
    public int $step = 1;

    public string $finish = '';

    /** @var ?array{terms: list<array{start: string, end: string, warning?: ?string}>, closed: list<string>} */
    #[Locked]
    public ?array $dates = null;

    /** @var array<string, array{travel: string, start: string, end: string}> travel is "stop:" or "journey:" and a key */
    public array $trips = [
        'out' => ['travel' => '', 'start' => '08:00', 'end' => '09:00'],
        'home' => ['travel' => '', 'start' => '', 'end' => ''],
    ];

    public function mount(SchoolStore $store, StopList $stops): void
    {
        $this->step = max(1, min(self::STEPS + 1, $this->step));
        $this->finish = ($store->rawSettings() ?? SchoolSettings::blank())['normal_finish'];
        $this->suggestTrips($stops);
    }

    #[On('term-dates-found')]
    public function useTermDates(array $terms, array $closed): void
    {
        $this->dates = $terms === [] ? null : ['terms' => $terms, 'closed' => $closed];
    }

    public function saveSchool(SchoolStore $store, StopList $stops): void
    {
        $this->validate(['finish' => ['required', 'date_format:H:i']], attributes: ['finish' => 'finish time']);

        $changed = ['normal_finish' => $this->finish];

        if ($this->dates !== null) {
            $saved = $store->rawSettings() ?? SchoolSettings::blank();
            $changed['terms'] = SchoolYear::mergeTerms($saved['terms'], $this->dates['terms']);
            $changed['closed'] = collect([...($saved['closed'] ?? []), ...$this->dates['closed']])->unique()->sort()->values()->all();
        }

        $store->changeSettings($changed);
        $this->suggestTrips($stops);
        $this->step = 2;
    }

    public function add(StopList $stops, string $naptanId): void
    {
        $stop = $this->offered($naptanId);

        if ($stop === null) {
            return;
        }

        // Pressing the same one twice should not list it twice.
        if (! in_array($naptanId, array_column($stops->all(), 'naptan_id'), true)) {
            $stops->add($stop);
        }

        $this->clearSearch();
        $this->suggestTrips($stops);
    }

    /**
     * Take back one that was picked by mistake, while nothing uses the stops.
     */
    public function removeStop(SchoolStore $store, StopList $stops, string $key): void
    {
        if (($store->rawSettings()['periods'] ?? []) !== [] || $stops->assigned() !== []) {
            return;
        }

        $stops->remove($key);

        foreach ($this->trips as $name => $trip) {
            if ($trip['travel'] === 'stop:'.$key) {
                $this->trips[$name]['travel'] = '';
            }
        }

        $this->suggestTrips($stops);
    }

    public function saveTrips(SchoolStore $store, StopList $stops, TrainStore $trains): void
    {
        $this->resetValidation();
        $periods = $store->rawSettings()['periods'] ?? [];

        // Someone else in the household may have set the day while this was open.
        if ($periods !== []) {
            $this->step = self::STEPS + 1;

            return;
        }

        foreach (array_filter($this->trips, fn (array $trip) => $trip['travel'] !== '') as $name => $trip) {
            [$kind, $key] = explode(':', $trip['travel'], 2) + ['', ''];

            $choices = match ($kind) {
                'stop' => $stops->all(),
                'journey' => $trains->journeys(),
                default => [],
            };

            if (! isset($choices[$key])) {
                $this->addError("trips.{$name}.travel", 'Pick one from the list.');
            }

            $this->validateTimes($name, $trip);

            $periods[] = [
                'start' => $trip['start'],
                'end' => $trip['end'],
                'view' => $kind === 'stop' ? 'buses' : 'trains',
                'stop' => $kind === 'stop' ? $key : null,
                'journey' => $kind === 'journey' ? $key : null,
                'follows_finish' => $name === 'home',
            ];
        }

        if ($this->getErrorBag()->isEmpty() && count($periods) === 2 && $periods[1]['start'] < $periods[0]['end']) {
            $this->addError('trips.home.start', 'This starts before the trip to school is over.');
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        if ($periods !== []) {
            $store->changeSettings(['periods' => $periods]);
        }

        $this->step = self::STEPS + 1;
    }

    public function goTo(int $step, StopList $stops): void
    {
        $this->resetValidation();
        $this->clearSearch();
        $this->suggestTrips($stops);
        $this->step = max(1, min(self::STEPS + 1, $step));
    }

    public function render(SchoolStore $store, StopList $stops, TrainStore $trains): View
    {
        return view('livewire.setup', [
            'stops' => $stops->all(),
            'journeys' => $trains->journeys(),
            'hasTrips' => ($store->rawSettings()['periods'] ?? []) !== [],
        ]);
    }

    /**
     * Fill in what nobody has touched: the first stop out, the second one back,
     * and a trip home around the finish time.
     */
    private function suggestTrips(StopList $stops): void
    {
        $keys = array_keys($stops->all());

        foreach (['out' => $keys[0] ?? null, 'home' => $keys[1] ?? null] as $name => $key) {
            if ($this->trips[$name]['travel'] === '' && $key !== null) {
                $this->trips[$name]['travel'] = 'stop:'.$key;
            }
        }

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $this->finish, $time) === 1 && $this->trips['home']['start'] === '') {
            $end = min($time[1] * 60 + $time[2] + 60, 23 * 60 + 59);
            $this->trips['home']['start'] = $this->finish;
            $this->trips['home']['end'] = sprintf('%02d:%02d', intdiv($end, 60), $end % 60);
        }
    }

    private function validateTimes(string $name, array $trip): void
    {
        foreach (['start', 'end'] as $side) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $trip[$side]) !== 1) {
                $this->addError("trips.{$name}.{$side}", 'Pick a time.');
            }
        }

        if (! $this->getErrorBag()->hasAny(["trips.{$name}.start", "trips.{$name}.end"]) && $trip['end'] <= $trip['start']) {
            $this->addError("trips.{$name}.end", 'This has to be after the start.');
        }
    }
}
