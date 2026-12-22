<?php

namespace App\Livewire;

use App\Exceptions\TflUnavailable;
use App\School\SchoolStore;
use App\Services\StopList;
use App\Services\TflClient;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The bus stops both devices choose from. Adding and removing save at once,
 * the text fields save together.
 */
class BusStops extends Component
{
    /** @var list<array{key: string, heading: string, name: string, routes: string}> */
    public array $form = [];

    public string $query = '';

    public ?string $searched = null;

    public ?string $problem = null;

    public ?string $notice = null;

    /** @var list<array{naptan_id: string, name: string, stop_letter: ?string, towards: ?string}> */
    public array $found = [];

    public function mount(StopList $stops): void
    {
        $this->form = $this->rows($stops);
    }

    public function save(StopList $stops): void
    {
        $this->resetValidation();
        $this->reset('notice');
        $saved = $stops->all();
        $changed = [];

        foreach ($this->form as $row) {
            // One removed in another tab stays removed.
            if (isset($saved[$row['key']])) {
                $changed[$row['key']] = [
                    'name' => trim($row['name']),
                    'heading' => trim($row['heading']),
                    'routes' => preg_split('/[\s,]+/', $row['routes'], flags: PREG_SPLIT_NO_EMPTY),
                ] + $saved[$row['key']];
            }
        }

        try {
            $stops->save($changed);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                // stops.<key>.<field>, and the form lists them by place.
                [, $key, $name] = explode('.', $field);
                $this->addError('form.'.array_search($key, array_column($this->form, 'key')).'.'.$name, $messages[0]);
            }

            return;
        }

        $this->form = $this->rows($stops);
        $this->notice = 'Saved. Both devices use this at their next refresh.';
    }

    public function search(TflClient $tfl): void
    {
        $query = trim($this->query);
        $this->clearSearch();
        $this->query = $query;

        if ($query === '') {
            $this->problem = 'Type a stop name to search.';

            return;
        }

        try {
            $this->found = $tfl->searchStops($query);
        } catch (TflUnavailable) {
            $this->problem = 'TfL is not answering. Try again in a moment.';

            return;
        }

        if ($this->found === []) {
            $this->problem = "No stops found for \"{$query}\". Check the spelling or try a nearby landmark.";
        }

        $this->searched = $query;
    }

    public function add(StopList $stops, string $naptanId): void
    {
        $stop = array_find($this->found, fn (array $stop) => $stop['naptan_id'] === $naptanId);

        if ($stop === null) {
            return;
        }

        $key = $stops->add($stop);
        // Only the new row, so changes typed into the others are kept.
        $this->form[] = array_find($this->rows($stops), fn (array $row) => $row['key'] === $key);
        $this->clearSearch();
        $this->notice = "Added {$stop['name']}. Choose it on a device's page to show it.";
    }

    public function remove(StopList $stops, SchoolStore $school, string $key): void
    {
        $this->reset('notice');

        if (isset($this->uses($stops, $school)[$key])) {
            return;
        }

        $stops->remove($key);
        $this->form = array_values(array_filter($this->form, fn (array $row) => $row['key'] !== $key));
        // Errors belong to a row by its place in the list, which has changed.
        $this->resetValidation();
    }

    public function clearSearch(): void
    {
        $this->reset('query', 'searched', 'problem', 'found');
    }

    public function render(StopList $stops, SchoolStore $school): View
    {
        return view('livewire.bus-stops', [
            'stops' => $stops->all(),
            'uses' => $this->uses($stops, $school),
            'unsaved' => $this->form != $this->rows($stops),
        ]);
    }

    /**
     * @return array<string, list<string>> where each stop is shown, by its key
     */
    private function uses(StopList $stops, SchoolStore $school): array
    {
        $uses = [];

        foreach ($school->settings()?->periods ?? [] as $period) {
            if ($period['stop'] !== null) {
                $uses[$period['stop']][] = "X4 Pro {$period['start']} to {$period['end']}";
            }
        }

        foreach ($stops->assigned() as $slot => $directions) {
            foreach ($directions as $direction => $key) {
                $uses[$key][] = "R1 {$slot} {$direction}";
            }
        }

        return $uses;
    }

    private function rows(StopList $stops): array
    {
        $rows = [];

        foreach ($stops->all() as $key => $stop) {
            $rows[] = [
                'key' => (string) $key,
                'heading' => $stop['heading'],
                'name' => $stop['name'],
                'routes' => implode(', ', $stop['routes'] ?? []),
            ];
        }

        return $rows;
    }
}
