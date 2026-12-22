<?php

namespace App\Livewire;

use App\Exceptions\TrainsUnavailable;
use App\Trains\DeparturesService;
use App\Trains\Journey;
use App\Trains\NationalRailClient;
use App\Trains\Stations;
use App\Trains\TrainStore;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The train journeys, each with its next departures as proof that it works.
 */
class TrainJourneys extends Component
{
    public string $from = '';

    public string $to = '';

    public bool $both = true;

    public ?string $notice = null;

    public function add(Stations $stations, TrainStore $store): void
    {
        $this->resetValidation();
        $this->notice = null;
        $found = [];

        foreach (['from', 'to'] as $field) {
            $found[$field] = $stations->find($this->{$field});

            if ($found[$field] === null) {
                $this->addError($field, trim($this->{$field}) === '' ? 'Pick a station.' : 'No station has that name or code. Pick one from the list.');
            }
        }

        ['from' => $from, 'to' => $to] = $found;

        if ($from === null || $to === null) {
            return;
        }

        if ($from->crs === $to->crs) {
            $this->addError('to', 'Pick a different station from the first.');

            return;
        }

        $store->add(new Journey($from, $to), ...($this->both ? [new Journey($to, $from)] : []));
        $this->reset('from', 'to', 'both');
        $this->notice = "Added {$from->name} to {$to->name}.";
    }

    public function remove(TrainStore $store, string $id): void
    {
        $store->remove($id);
        $this->notice = null;
    }

    public function render(TrainStore $store, DeparturesService $departures, NationalRailClient $client): View
    {
        return view('livewire.train-journeys', [
            'hasKey' => $client->hasKey(),
            'boards' => array_map(fn (Journey $journey) => ['journey' => $journey] + $this->board($departures, $journey), $store->journeys()),
        ]);
    }

    private function board(DeparturesService $departures, Journey $journey): array
    {
        try {
            return ['departures' => $departures->next($journey), 'problem' => null];
        } catch (TrainsUnavailable $exception) {
            return ['departures' => null, 'problem' => $exception->getMessage()];
        }
    }
}
