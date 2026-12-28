<?php

namespace App\Livewire\Concerns;

use App\Exceptions\TflUnavailable;
use App\Services\TflClient;

/**
 * Searching TfL for a bus stop. The component decides what picking one does.
 */
trait FindsStops
{
    public string $query = '';

    public ?string $searched = null;

    public ?string $problem = null;

    /** @var list<array{naptan_id: string, name: string, stop_letter: ?string, towards: ?string}> */
    public array $found = [];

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

    public function clearSearch(): void
    {
        $this->reset('query', 'searched', 'problem', 'found');
    }

    /**
     * @return ?array{naptan_id: string, name: string, stop_letter: ?string, towards: ?string}
     */
    private function offered(string $naptanId): ?array
    {
        return array_find($this->found, fn (array $stop) => $stop['naptan_id'] === $naptanId);
    }
}
