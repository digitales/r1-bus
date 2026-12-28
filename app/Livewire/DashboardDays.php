<?php

namespace App\Livewire;

use App\School\SchoolStore;
use App\School\ScreenBuilder;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Today and the next few days that have school or anything on.
 */
class DashboardDays extends Component
{
    public function render(ScreenBuilder $screens, SchoolStore $store): View
    {
        // A household with no reader has nothing else to keep the promise to
        // delete old emails.
        rescue(fn () => $store->pruneEmails());

        return view('livewire.dashboard-days', ['days' => $screens->ahead(CarbonImmutable::now())]);
    }
}
