<?php

namespace App\Livewire;

use App\Exceptions\LookupFailed;
use App\School\SchoolFinder;
use App\School\SchoolStore;
use App\School\TermDates;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Picks the school and looks its term dates up. The dates go into the settings
 * form around this, which is where they are checked and saved.
 */
class TermLookup extends Component
{
    public string $query = '';

    /** @var list<array{urn: int, name: string, place: string}> */
    #[Locked]
    public array $schools = [];

    /** Whether the register may have more schools than it listed. */
    public bool $more = false;

    /** @var ?array{urn: int, name: string, address: string, postcode: string, website: ?string} */
    #[Locked]
    public ?array $school = null;

    /** The page to read. Empty means the council's. */
    public string $page = '';

    /** What TermDates::from() found. */
    #[Locked]
    public ?array $found = null;

    public ?string $problem = null;

    public bool $used = false;

    public function mount(SchoolStore $store): void
    {
        ['school' => $this->school, 'page' => $page] = $store->termSource();
        $this->page = $page ?? '';
    }

    public function search(SchoolFinder $finder): void
    {
        $this->reset('schools', 'more', 'problem');
        $query = trim($this->query);

        if (mb_strlen($query) < 3) {
            $this->problem = 'Type at least three letters of the school\'s name.';

            return;
        }

        try {
            ['schools' => $this->schools, 'more' => $this->more] = $finder->search($query);
        } catch (LookupFailed $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        if ($this->schools === []) {
            $this->problem = "No open school in England found for \"{$query}\". Check the spelling, or type more of the name.";
        }
    }

    public function choose(int $urn, SchoolStore $store, SchoolFinder $finder): void
    {
        $this->reset('problem');
        $school = collect($this->schools)->firstWhere('urn', $urn);

        if ($school === null) {
            return;
        }

        try {
            $school = ['urn' => $urn, 'name' => $school['name']] + $finder->details($urn);
        } catch (LookupFailed $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        $store->saveTermSource($school, null);
        $this->reset();
        $this->school = $school;
    }

    public function forget(SchoolStore $store): void
    {
        $store->saveTermSource(null, null);
        $this->reset();
    }

    public function lookUp(SchoolStore $store, SchoolFinder $finder, TermDates $dates): void
    {
        $this->reset('found', 'problem', 'used');

        if ($this->school === null) {
            return;
        }

        $page = trim($this->page);

        try {
            $this->found = $dates->from($page !== '' ? $page : $finder->termPage($this->school['postcode']));
        } catch (LookupFailed $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        $store->saveTermSource($this->school, $page !== '' ? $page : null);
    }

    public function useDates(): void
    {
        if ($this->found === null) {
            return;
        }

        $this->dispatch('term-dates-chosen',
            terms: array_map(fn (array $term) => ['start' => $term['start'], 'end' => $term['end']], $this->found['terms']),
            closed: array_column($this->found['closed'], 'date'),
        )->to(ReaderSettings::class);

        $this->found = null;
        $this->used = true;
    }

    public function render(): View
    {
        return view('livewire.term-lookup');
    }
}
