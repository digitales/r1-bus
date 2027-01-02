<?php

namespace App\Livewire;

use App\Enums\DashboardTheme;
use App\School\SchoolStore;
use App\School\ScreenBuilder;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Today and the next few days that have school or anything on.
 */
class DashboardDays extends Component
{
    #[Locked]
    public DashboardTheme $theme = DashboardTheme::DEFAULT;

    public function render(ScreenBuilder $screens, SchoolStore $store): View
    {
        // A household with no reader has nothing else to keep the promise to
        // delete old emails.
        rescue(fn () => $store->pruneEmails());

        return view('livewire.dashboard-days', ['days' => $screens->ahead(CarbonImmutable::now())]);
    }
}
