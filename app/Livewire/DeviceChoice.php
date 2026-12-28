<?php

namespace App\Livewire;

use App\Enums\Device;
use App\Services\Devices;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Which gadgets the household has. Each choice is saved at once.
 */
class DeviceChoice extends Component
{
    public function choose(Devices $devices, string $device, bool $has): void
    {
        $device = Device::tryFrom($device);

        if ($device === null) {
            return;
        }

        $devices->choose($device, $has);
        // The menu is outside this component and lists them too.
        $this->redirectRoute('devices');
    }

    public function render(Devices $devices): View
    {
        return view('livewire.device-choice', ['devices' => Device::cases(), 'owned' => $devices->all()]);
    }
}
