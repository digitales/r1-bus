<?php

namespace App\Livewire;

use App\Enums\Direction;
use App\Livewire\Concerns\PicksMoment;
use App\Services\StopList;
use App\Services\WindowResolver;
use Illuminate\View\View;
use Livewire\Component;

/**
 * What the Rabbit R1 shows at any date and time, without the R1.
 */
class R1Preview extends Component
{
    use PicksMoment;

    public function render(WindowResolver $windows, StopList $stops): View
    {
        $at = $this->at();

        return view('livewire.r1-preview', [
            'at' => $at,
            'live' => $this->isNow(),
            'moments' => array_map(fn (array $change) => [
                'time' => $change['at']->format('H:i'),
                'label' => $change['slot'] === null
                    ? 'Outside hours'
                    : $change['slot']->label().' buses, '.($stops->forR1($change['slot'], Direction::Outward)->name ?? 'no outward stop set'),
            ], $windows->changes($at)),
            'nextStart' => $windows->nextStart($at),
        ]);
    }
}
