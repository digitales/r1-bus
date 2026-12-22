<?php

namespace App\Livewire;

use App\Exceptions\TflUnavailable;
use App\School\SchoolSettings;
use App\School\SchoolStore;
use App\Services\TflClient;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The reader's settings as a form, or as the JSON they are kept in.
 */
class ReaderSettings extends Component
{
    /** Lists whose rows can be added and removed one at a time, with a new row. */
    private const ROWS = [
        'terms' => ['start' => '', 'end' => ''],
        'closed' => ['date' => ''],
        'periods' => ['start' => '', 'end' => '', 'stop' => '', 'follows_finish' => false],
    ];

    /** The settings in the shape the form edits, see fromSettings(). */
    public array $form = [];

    public string $json = '';

    /** @var list<string> */
    public array $problems = [];

    public ?string $notice = null;

    public string $stopQuery = '';

    public ?string $stopProblem = null;

    /** @var list<array{naptan_id: string, name: string, stop_letter: ?string, towards: ?string}> */
    public array $foundStops = [];

    public function mount(SchoolStore $store): void
    {
        $this->load($store);
    }

    public function save(SchoolStore $store): void
    {
        $this->notice = null;
        $this->problems = [];
        $this->resetValidation();
        $settings = $this->toSettings($this->form) + ($store->rawSettings() ?? []);

        try {
            $store->saveSettings($settings);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($this->formField($field), $messages[0]);
            }

            return;
        }

        $this->load($store);
        $this->notice = 'Saved. The reader uses this at its next refresh.';
    }

    public function saveJson(SchoolStore $store): void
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

        $this->resetValidation();
        $this->load($store);
        $this->notice = 'Saved. The reader uses this at its next refresh.';
    }

    public function addRow(string $list): void
    {
        if (isset(self::ROWS[$list])) {
            $row = self::ROWS[$list];

            if ($list === 'periods') {
                $row['stop'] = $this->form['stops'][0]['key'] ?? '';
            }

            $this->form[$list][] = $row;
            $this->notice = null;
        }
    }

    public function removeRow(string $list, int $index): void
    {
        if (! isset(self::ROWS[$list]) && $list !== 'stops') {
            return;
        }

        $removed = $this->form[$list][$index] ?? null;
        unset($this->form[$list][$index]);
        $this->form[$list] = array_values($this->form[$list]);
        $this->notice = null;
        // Errors belong to a row by its place in the list, which has changed.
        $this->resetValidation();

        if ($list === 'stops' && $removed !== null) {
            foreach ($this->form['periods'] as $place => $period) {
                if ($period['stop'] === $removed['key']) {
                    $this->form['periods'][$place]['stop'] = '';
                }
            }
        }
    }

    public function searchStops(TflClient $tfl): void
    {
        $this->reset('foundStops', 'stopProblem');
        $query = trim($this->stopQuery);

        if ($query === '') {
            $this->stopProblem = 'Type a stop name to search.';

            return;
        }

        try {
            $this->foundStops = $tfl->searchStops($query);
        } catch (TflUnavailable) {
            $this->stopProblem = 'TfL is not answering. Try again in a moment.';

            return;
        }

        if ($this->foundStops === []) {
            $this->stopProblem = "No stops found for \"{$query}\". Check the spelling or try a nearby landmark.";
        }
    }

    public function addStop(string $naptanId): void
    {
        $stop = collect($this->foundStops)->firstWhere('naptan_id', $naptanId);

        if ($stop === null) {
            return;
        }

        $this->form['stops'][] = [
            'key' => $this->newKey($stop['name']),
            'naptan_id' => $stop['naptan_id'],
            'name' => Str::limit($stop['name'], 60, ''),
            'letter' => $stop['stop_letter'],
            'heading' => $stop['towards'] ? Str::limit('To '.$stop['towards'], 40, '') : '',
            'routes' => '',
        ];
        $this->clearSearch();
        $this->notice = null;
    }

    public function clearSearch(): void
    {
        $this->reset('foundStops', 'stopProblem', 'stopQuery');
    }

    public function regenerateToken(SchoolStore $store): void
    {
        $store->regenerateReaderToken();
    }

    public function render(SchoolStore $store): View
    {
        $saved = $this->fromSettings($store->rawSettings() ?? SchoolSettings::blank());

        return view('livewire.reader-settings', [
            'unsaved' => $this->toSettings($this->form) != $this->toSettings($saved),
        ]);
    }

    private function load(SchoolStore $store): void
    {
        $settings = $store->rawSettings() ?? SchoolSettings::blank();
        $this->form = $this->fromSettings($settings);
        $this->json = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function fromSettings(array $settings): array
    {
        $stops = [];

        foreach ((array) $settings['stops'] as $key => $stop) {
            $stops[] = [
                'key' => (string) $key,
                'naptan_id' => $stop['naptan_id'],
                'name' => $stop['name'],
                'letter' => $stop['letter'] ?? null,
                'heading' => $stop['heading'],
                'routes' => implode(', ', $stop['routes'] ?? []),
            ];
        }

        return [
            'class' => $settings['class'] ?? '',
            'normal_finish' => $settings['normal_finish'],
            'terms' => array_map(fn (array $term) => ['start' => $term['start'], 'end' => $term['end']], $settings['terms']),
            'closed' => array_map(fn (string $date) => ['date' => $date], $settings['closed'] ?? []),
            'stops' => $stops,
            'periods' => array_map(fn (array $period) => [
                'start' => $period['start'],
                'end' => $period['end'],
                'stop' => $period['stop'],
                'follows_finish' => (bool) ($period['follows_finish'] ?? false),
            ], $settings['periods']),
            'allowed_senders' => implode("\n", $settings['allowed_senders'] ?? []),
        ];
    }

    private function toSettings(array $form): array
    {
        $stops = [];

        foreach ($form['stops'] as $stop) {
            $stops[$stop['key']] = [
                'naptan_id' => $stop['naptan_id'],
                'name' => trim($stop['name']),
                'letter' => $stop['letter'],
                'heading' => trim($stop['heading']),
                'routes' => $this->split('/[\s,]+/', $stop['routes']),
            ];
        }

        return [
            'class' => trim($form['class']),
            'terms' => $form['terms'],
            'closed' => array_column($form['closed'], 'date'),
            'normal_finish' => $form['normal_finish'],
            'stops' => $stops,
            'periods' => $form['periods'],
            'allowed_senders' => $this->split('/[\s,;]+/', $form['allowed_senders']),
        ];
    }

    /**
     * @return list<string>
     */
    private function split(string $pattern, string $text): array
    {
        return preg_split($pattern, $text, flags: PREG_SPLIT_NO_EMPTY);
    }

    /**
     * Where the form shows a problem with one of the settings. Stops are keyed
     * by name in the settings and by place in the form.
     */
    private function formField(string $setting): string
    {
        $parts = explode('.', $setting);

        if ($parts[0] === 'stops' && isset($parts[1])) {
            $parts[1] = array_search($parts[1], array_column($this->form['stops'], 'key'), true);
            $parts = array_slice($parts, 0, 3);
        }

        if ($parts[0] === 'closed') {
            $parts[] = 'date';
        }

        return 'form.'.implode('.', $parts[0] === 'allowed_senders' ? ['allowed_senders'] : $parts);
    }

    private function newKey(string $name): string
    {
        $base = Str::slug($name) ?: 'stop';
        $taken = array_column($this->form['stops'], 'key');
        $key = $base;

        for ($number = 2; in_array($key, $taken, true); $number++) {
            $key = "{$base}-{$number}";
        }

        return $key;
    }
}
