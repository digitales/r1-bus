<?php

namespace App\Livewire;

use App\Enums\TextSize;
use App\School\SchoolStore;
use App\School\ScreenLayout;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Orders the parts of the school week screen and sets the size of the text on
 * every screen. Each change is saved at once.
 */
class ReaderLayout extends Component
{
    public bool $saved = false;

    public function move(SchoolStore $store, string $id, int $position): void
    {
        $this->save($store, $store->layout()->move($id, $position));
    }

    public function toggle(SchoolStore $store, string $id, string $setting): void
    {
        $this->save($store, $store->layout()->toggle($id, $setting));
    }

    public function resize(SchoolStore $store, string $size): void
    {
        if ($size = TextSize::tryFrom($size)) {
            $store->saveTextSize($size);
            $this->saved = true;
        }
    }

    public function startAgain(SchoolStore $store): void
    {
        $this->save($store, ScreenLayout::from(null));
    }

    public function render(SchoolStore $store): View
    {
        $layout = $store->layout();

        return view('livewire.reader-layout', [
            'modules' => $layout->modules,
            'names' => ScreenLayout::MODULES,
            'changed' => $layout->modules !== ScreenLayout::from(null)->modules,
            'size' => $store->textSize(),
            'example' => ['modules' => $layout->shown(), 'text_size' => $store->textSize()->value] + ScreenLayout::EXAMPLE,
        ]);
    }

    private function save(SchoolStore $store, ScreenLayout $layout): void
    {
        $store->saveLayout($layout);
        $this->saved = true;
    }
}
