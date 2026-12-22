<?php

namespace App\Livewire;

use App\Enums\Direction;
use App\Enums\Slot;
use App\Services\DeviceToken;
use App\Services\StopList;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Which stops the Rabbit R1 shows, and its link. Each choice is saved at once.
 */
class R1Settings extends Component
{
    /** Where the last saved choice was, as slot.direction. */
    public ?string $saved = null;

    public function choose(StopList $stops, string $slot, string $direction, string $key): void
    {
        $this->reset('saved');
        $slot = Slot::tryFrom($slot);
        $direction = Direction::tryFrom($direction);

        if (! $slot || ! $direction || ($key !== '' && ! isset($stops->all()[$key]))) {
            return;
        }

        $stops->assign($slot, $direction, $key === '' ? null : $key);
        $this->saved = $slot->value.'.'.$direction->value;
    }

    public function regenerateToken(DeviceToken $token): void
    {
        $token->regenerate();
    }

    public function render(StopList $stops, DeviceToken $token): View
    {
        return view('livewire.r1-settings', [
            'cases' => Slot::cases(),
            'directions' => Direction::cases(),
            'stops' => $stops->all(),
            'assigned' => $stops->assigned(),
            'deviceUrl' => route('r1.show', ['token' => $token->current()]),
        ]);
    }
}
