<?php

namespace App\Trains;

/**
 * One departure. Times are timestamps.
 */
final readonly class Train
{
    /**
     * @param  int|null  $expectedAt  null when it is cancelled, or late by nobody knows how much
     * @param  int|null  $arrivesAt  at the end of the journey, null when not known
     */
    public function __construct(
        public string $destination,
        public int $scheduledAt,
        public ?int $expectedAt,
        public bool $cancelled,
        public ?string $platform,
        public ?int $arrivesAt,
    ) {}

    /**
     * What the station board would say next to the time.
     */
    public function status(): string
    {
        return match (true) {
            $this->cancelled => 'Cancelled',
            $this->expectedAt === null => 'Delayed',
            $this->expectedAt > $this->scheduledAt => 'Late',
            default => 'On time',
        };
    }

    public function hasGone(int $now): bool
    {
        // One that is late by an unknown amount stays until National Rail drops it.
        $leaves = $this->cancelled ? $this->scheduledAt : $this->expectedAt;

        return $leaves !== null && $leaves - $now < -30;
    }
}
