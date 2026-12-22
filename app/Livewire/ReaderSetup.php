<?php

namespace App\Livewire;

use App\School\SchoolSettings;
use App\School\SchoolStore;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Gets the app onto the reader, and moves every setting in or out as JSON.
 */
class ReaderSetup extends Component
{
    public string $json = '';

    /** @var list<string> */
    public array $problems = [];

    public ?string $notice = null;

    public function mount(SchoolStore $store): void
    {
        $this->load($store);
    }

    public function saveJson(SchoolStore $store): void
    {
        $this->reset('problems', 'notice');
        $settings = json_decode($this->json, true);

        if (! is_array($settings)) {
            $this->problems = ['That is not valid JSON: '.json_last_error_msg().'.'];

            return;
        }

        try {
            $store->saveSettings($settings);
        } catch (ValidationException $exception) {
            $this->problems = $exception->validator->errors()->all();

            return;
        }

        $this->load($store);
        $this->notice = 'Saved. The X4 Pro uses this at its next refresh.';
    }

    public function regenerateToken(SchoolStore $store): void
    {
        $store->regenerateReaderToken();
    }

    public function render(): View
    {
        return view('livewire.reader-setup');
    }

    private function load(SchoolStore $store): void
    {
        $this->json = json_encode($store->rawSettings() ?? SchoolSettings::blank(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
