<?php

namespace App\Livewire\Concerns;

use App\Support\NearbyDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Url;

/**
 * A date and time to preview the screens at, with the x-moment-picker.
 */
trait PicksMoment
{
    /** Both empty means now. */
    #[Url]
    public string $date = '';

    #[Url]
    public string $time = '';

    public function show(string $date, string $time): void
    {
        $this->date = $date;
        $this->time = $time;
    }

    public function now(): void
    {
        $this->reset('date', 'time');
    }

    public function step(int $minutes): void
    {
        $at = $this->at()->addMinutes($minutes);
        $this->show($at->format('Y-m-d'), $at->format('H:i'));
    }

    private function at(): CarbonImmutable
    {
        $now = CarbonImmutable::now(config('bus.timezone'));

        if ($this->isNow()) {
            return $now;
        }

        // A field can be half typed, and the address bar can hold anything.
        $given = Validator::make(['date' => $this->date, 'time' => $this->time], ['date' => NearbyDates::rules(), 'time' => 'date_format:H:i'])->valid();

        return CarbonImmutable::parse(($given['date'] ?? $now->format('Y-m-d')).' '.($given['time'] ?? $now->format('H:i')), config('bus.timezone'));
    }

    private function isNow(): bool
    {
        return $this->date === '' && $this->time === '';
    }
}
