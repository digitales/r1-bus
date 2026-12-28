<?php

namespace App\Livewire;

use App\Livewire\Concerns\FindsStops;
use App\School\SchoolStore;
use App\Services\Devices;
use App\Services\StopList;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The bus stops the dashboard shows and the devices choose from. Adding and removing save at once,
 * the text fields save together.
 */
class BusStops extends Component
{
    use FindsStops;

    /** @var list<array{key: string, heading: string, name: string, routes: string}> */
    public array $form = [];

    public ?string $notice = null;

    public function mount(StopList $stops): void
    {
        $this->form = $this->rows($stops);
    }

    public function save(StopList $stops, Devices $devices): void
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
        $this->notice = $devices->all() === [] ? 'Saved.' : 'Saved. Your devices use this at their next refresh.';
    }

    public function add(StopList $stops, string $naptanId): void
    {
        $stop = $this->offered($naptanId);

        if ($stop === null) {
            return;
        }

        $key = $stops->add($stop);
        // Only the new row, so changes typed into the others are kept.
        $this->form[] = array_find($this->rows($stops), fn (array $row) => $row['key'] === $key);
        $this->clearSearch();
        $this->notice = "Added {$stop['name']}. It is on your dashboard.";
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

    public function render(StopList $stops, SchoolStore $school, Devices $devices): View
    {
        return view('livewire.bus-stops', [
            'devices' => $devices,
            'stops' => $stops->all(),
            'uses' => $this->uses($stops, $school),
            'unsaved' => $this->form != $this->rows($stops),
        ]);
    }

    /**
     * @return array<string, list<string>> what each stop is used for, by its key
     */
    private function uses(StopList $stops, SchoolStore $school): array
    {
        $uses = [];

        foreach ($school->settings()?->periods ?? [] as $period) {
            if ($period['stop'] !== null) {
                $uses[$period['stop']][] = "{$period['start']} to {$period['end']}";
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
