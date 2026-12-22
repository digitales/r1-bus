<?php

namespace App\Livewire;

use App\School\ScreenBuilder;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * What the lock screen reader shows on the overview. Lazy, because during a
 * bus period it waits for TfL.
 */
#[Lazy]
class ReaderPreview extends Component
{
    /** A London date and time, or null for now. */
    #[Locked]
    public ?string $moment = null;

    public function placeholder(): View
    {
        return view('livewire.reader-preview', ['screen' => null, 'live' => true]);
    }

    public function render(ScreenBuilder $screens): View
    {
        $at = CarbonImmutable::parse($this->moment ?? 'now', config('bus.timezone'));

        return view('livewire.reader-preview', [
            'at' => $at,
            'live' => $this->moment === null,
            'screen' => $screens->at($at),
        ]);
    }
}
