<?php

namespace App\Services;

use App\Enums\Device;
use App\School\SchoolStore;

/**
 * Which gadgets the household has. The admin only mentions those.
 */
final class Devices
{
    public function __construct(private BusStore $bus, private SchoolStore $school) {}

    /**
     * @return list<Device>
     */
    public function all(): array
    {
        $saved = $this->bus->devices();

        // Nobody was asked before this was here, but a device that was set up has a token.
        return $saved === null
            ? array_values(array_filter(Device::cases(), $this->wasSetUp(...)))
            : array_values(array_filter(Device::cases(), fn (Device $device) => in_array($device->value, $saved, true)));
    }

    public function has(Device $device): bool
    {
        return in_array($device, $this->all(), true);
    }

    /**
     * Only changes what the admin shows. A device keeps working until its token
     * is replaced.
     */
    public function choose(Device $device, bool $has): void
    {
        $others = array_filter($this->all(), fn (Device $other) => $other !== $device);

        $this->bus->setDevices(array_column($has ? [...$others, $device] : $others, 'value'));
    }

    /**
     * What to say once something that the reader shows too was saved.
     */
    public function savedNotice(string $saved = 'Saved.'): string
    {
        return $this->has(Device::Reader) ? $saved.' The X4 Pro uses this at its next refresh.' : $saved;
    }

    private function wasSetUp(Device $device): bool
    {
        return match ($device) {
            Device::Reader => $this->school->savedReaderToken() !== null,
            Device::R1 => $this->bus->deviceToken() !== null,
        };
    }
}
