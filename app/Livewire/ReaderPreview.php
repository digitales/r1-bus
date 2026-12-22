<?php

namespace App\Livewire;

use App\School\ScreenBuilder;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * What the lock screen reader shows now. Lazy, because during a bus period it
 * waits for TfL.
 */
#[Lazy]
class ReaderPreview extends Component
{
    public function placeholder(): View
    {
        return view('livewire.reader-preview', ['screen' => null]);
    }

    public function render(ScreenBuilder $screens): View
    {
        return view('livewire.reader-preview', ['screen' => $screens->at(CarbonImmutable::now())]);
    }
}
