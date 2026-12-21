<?php

namespace App\Livewire;

use App\School\SchoolSettings;
use App\School\SchoolStore;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class ReaderSettings extends Component
{
    public string $json = '';

    /** @var list<string> */
    public array $problems = [];

    public ?string $notice = null;

    public function mount(SchoolStore $store): void
    {
        $this->json = $this->pretty($store->rawSettings() ?? SchoolSettings::blank());
    }

    public function save(SchoolStore $store): void
    {
        $this->problems = [];
        $this->notice = null;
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

        $this->json = $this->pretty($settings);
        $this->notice = 'Saved.';
    }

    public function regenerateToken(SchoolStore $store): void
    {
        $store->regenerateReaderToken();
    }

    public function render(SchoolStore $store): View
    {
        return view('livewire.reader-settings', [
            'readerFile' => 'url='.route('reader.screen')."\ntoken=".$store->readerToken(),
        ]);
    }

    private function pretty(array $settings): string
    {
        return json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
