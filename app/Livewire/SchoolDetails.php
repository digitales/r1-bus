<?php

namespace App\Livewire;

use App\School\SchoolSettings;
use App\School\SchoolStore;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The class, its finish time and when school is open.
 */
class SchoolDetails extends Component
{
    /** Lists whose rows can be added and removed one at a time, with a new row. */
    private const ROWS = [
        'terms' => ['start' => '', 'end' => ''],
        'closed' => ['date' => ''],
    ];

    /** The settings in the shape the form edits, see fromSettings(). */
    public array $form = [];

    public ?string $notice = null;

    public function mount(SchoolStore $store): void
    {
        $this->form = $this->saved($store);
    }

    public function save(SchoolStore $store): void
    {
        $this->notice = null;
        $this->resetValidation();

        try {
            $store->changeSettings($this->toSettings($this->form));
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('form.'.$field.(str_starts_with($field, 'closed.') ? '.date' : ''), $messages[0]);
            }

            return;
        }

        $this->form = $this->saved($store);
        $this->notice = 'Saved. The X4 Pro uses this at its next refresh.';
    }

    /**
     * Put looked-up dates in the form, to be checked and saved. They replace
     * the terms in the time they cover. Days off are only ever added.
     *
     * @param  list<array{start: string, end: string}>  $terms
     * @param  list<string>  $closed
     */
    #[On('term-dates-chosen')]
    public function useTermDates(array $terms, array $closed): void
    {
        if ($terms === []) {
            return;
        }

        $from = min(array_column($terms, 'start'));
        $until = max(array_column($terms, 'end'));
        $others = array_filter($this->form['terms'], fn (array $term) => $term['end'] !== '' && ($term['end'] < $from || $term['start'] > $until));

        $this->form['terms'] = collect([...$others, ...$terms])->sortBy('start')->values()->all();
        $this->form['closed'] = collect(array_column($this->form['closed'], 'date'))
            ->merge($closed)->filter()->unique()->sort()
            ->map(fn (string $date) => ['date' => $date])->values()->all();
        $this->notice = null;
        $this->resetValidation();
    }

    public function addRow(string $list): void
    {
        if (isset(self::ROWS[$list])) {
            $this->form[$list][] = self::ROWS[$list];
            $this->notice = null;
        }
    }

    public function removeRow(string $list, int $index): void
    {
        if (! isset(self::ROWS[$list])) {
            return;
        }

        unset($this->form[$list][$index]);
        $this->form[$list] = array_values($this->form[$list]);
        $this->notice = null;
        // Errors belong to a row by its place in the list, which has changed.
        $this->resetValidation();
    }

    public function render(SchoolStore $store): View
    {
        return view('livewire.school-details', [
            'unsaved' => $this->form != $this->saved($store),
        ]);
    }

    private function saved(SchoolStore $store): array
    {
        return $this->fromSettings($store->rawSettings() ?? SchoolSettings::blank());
    }

    private function fromSettings(array $settings): array
    {
        return [
            'class' => $settings['class'] ?? '',
            'normal_finish' => $settings['normal_finish'],
            'terms' => array_map(fn (array $term) => ['start' => $term['start'], 'end' => $term['end']], $settings['terms']),
            'closed' => array_map(fn (string $date) => ['date' => $date], $settings['closed'] ?? []),
        ];
    }

    private function toSettings(array $form): array
    {
        return [
            'class' => trim($form['class']),
            'normal_finish' => $form['normal_finish'],
            'terms' => $form['terms'],
            'closed' => array_column($form['closed'], 'date'),
        ];
    }
}
