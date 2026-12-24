<?php

namespace App\Livewire;

use App\School\SchoolHistory;
use App\School\SchoolStore;
use App\Support\NearbyDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Looks up what school asked for on any day, and the emails that said so.
 */
class SchoolWeeks extends Component
{
    /** Any day in the week to show. Empty means today. */
    #[Url]
    public string $date = '';

    public function mount(SchoolStore $store): void
    {
        $store->pruneEmails();
    }

    public function show(string $date): void
    {
        $this->date = $date;
    }

    public function render(SchoolHistory $history): View
    {
        $today = CarbonImmutable::now(config('bus.timezone'))->startOfDay();
        $chosen = $this->chosen() ?? $today;
        $monday = $chosen->startOfWeek();

        return view('livewire.school-weeks', [
            'chosen' => $chosen,
            'today' => $today,
            'monday' => $monday,
            'week' => $history->week($monday),
            'weeks' => $history->weeks(),
        ]);
    }

    /**
     * The address bar can hold anything, and a date can be half typed.
     */
    private function chosen(): ?CarbonImmutable
    {
        return Validator::make(['date' => $this->date], ['date' => ['required', ...NearbyDates::rules()]])->passes()
            ? CarbonImmutable::parse($this->date, config('bus.timezone'))
            : null;
    }
}
