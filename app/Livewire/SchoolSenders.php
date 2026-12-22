<?php

namespace App\Livewire;

use App\School\SchoolSettings;
use App\School\SchoolStore;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Whose emails the AI may read.
 */
class SchoolSenders extends Component
{
    public string $senders = '';

    public ?string $notice = null;

    public function mount(SchoolStore $store): void
    {
        $this->senders = $this->saved($store);
    }

    public function save(SchoolStore $store): void
    {
        $this->notice = null;
        $this->resetValidation();

        try {
            $store->changeSettings(['allowed_senders' => preg_split('/[\s,;]+/', $this->senders, flags: PREG_SPLIT_NO_EMPTY)]);
        } catch (ValidationException $exception) {
            $this->addError('senders', $exception->getMessage());

            return;
        }

        $this->senders = $this->saved($store);
        $this->notice = 'Saved.';
    }

    public function render(): View
    {
        return view('livewire.school-senders');
    }

    private function saved(SchoolStore $store): string
    {
        return implode("\n", ($store->rawSettings() ?? SchoolSettings::blank())['allowed_senders'] ?? []);
    }
}
