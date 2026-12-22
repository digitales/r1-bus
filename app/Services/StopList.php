<?php

namespace App\Services;

use App\Data\Stop;
use App\Enums\Direction;
use App\Enums\Slot;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The bus stops both devices choose from, and which of them the R1 shows, in
 * stops.json on the default disk. The reader's timeline names stops by key.
 */
final class StopList
{
    public const RULES = [
        'stops' => ['present', 'array'],
        'stops.*.naptan_id' => ['required', 'string', 'alpha_num'],
        'stops.*.name' => ['required', 'string', 'max:60'],
        'stops.*.letter' => ['nullable', 'string', 'max:4'],
        'stops.*.towards' => ['nullable', 'string'],
        'stops.*.heading' => ['required', 'string', 'max:40'],
        'stops.*.routes' => ['array', 'list'],
        'stops.*.routes.*' => ['string', 'max:6'],
    ];

    public const ATTRIBUTES = [
        'stops.*.name' => 'stop name',
        'stops.*.heading' => 'title',
        'stops.*.routes.*' => 'route',
    ];

    private JsonFile $json;

    public function __construct()
    {
        $this->json = new JsonFile('stops.json', 'stop-list');
    }

    /**
     * @return array<string, array{naptan_id: string, name: string, letter?: ?string, towards?: ?string, heading: string, routes?: list<string>}>
     */
    public function all(): array
    {
        return $this->read()['stops'];
    }

    /**
     * Add stops, or change the ones whose keys are already in the list.
     *
     * @throws ValidationException
     */
    public function save(array $stops): void
    {
        Validator::make(['stops' => $stops], self::RULES, attributes: self::ATTRIBUTES)->validate();

        $this->write(function (array $data) use ($stops) {
            foreach ($stops as $key => $stop) {
                $old = $data['stops'][$key] ?? null;

                // Settings pasted as JSON can leave this out, and only the R1 shows it.
                if (! isset($stop['towards']) && isset($old['towards']) && $old['naptan_id'] === $stop['naptan_id']) {
                    $stop['towards'] = $old['towards'];
                }

                $data['stops'][$key] = $stop;
            }

            return $data;
        });
    }

    /**
     * Add a stop from TfL's search and return its key.
     *
     * @param  array{naptan_id: string, name: string, stop_letter: ?string, towards: ?string}  $found
     */
    public function add(array $found): string
    {
        $key = $this->newKey($found['name'], $this->all());
        $this->save([$key => $this->fromTfl($found)]);

        return $key;
    }

    /**
     * The R1 forgets a stop that is removed. The timeline keeps its key, so
     * check for that first.
     */
    public function remove(string $key): void
    {
        $this->write(function (array $data) use ($key) {
            unset($data['stops'][$key]);

            return $data;
        });
    }

    /**
     * Choose what the R1 shows, or nothing.
     */
    public function assign(Slot $slot, Direction $direction, ?string $key): void
    {
        $this->write(function (array $data) use ($slot, $direction, $key) {
            $data['r1'][$slot->value][$direction->value] = $key;

            return $data;
        });
    }

    /**
     * @return array<string, array<string, string>> the R1's stop keys, by slot and then direction
     */
    public function assigned(): array
    {
        $data = $this->read();
        $assigned = [];

        foreach (Slot::cases() as $slot) {
            foreach (Direction::cases() as $direction) {
                $key = $data['r1'][$slot->value][$direction->value] ?? null;

                if ($key !== null && isset($data['stops'][$key])) {
                    $assigned[$slot->value][$direction->value] = (string) $key;
                }
            }
        }

        return $assigned;
    }

    public function forR1(Slot $slot, Direction $direction): ?Stop
    {
        $key = $this->assigned()[$slot->value][$direction->value] ?? null;

        if ($key === null) {
            return null;
        }

        $stop = $this->all()[$key];

        return new Stop($slot, $direction, $stop['naptan_id'], $stop['name'], $stop['letter'] ?? null, $stop['towards'] ?? null);
    }

    private function read(): array
    {
        return $this->orEarlier($this->json->read());
    }

    private function write(callable $change): void
    {
        $this->json->write(fn (array $data) => $change($this->orEarlier($data)));
    }

    private function orEarlier(array $data): array
    {
        return isset($data['stops']) ? $data : $this->earlier() + $data;
    }

    /**
     * Before this list each device kept its own stops: the reader in its
     * settings and the R1 in bus.json. Used until the first save.
     */
    private function earlier(): array
    {
        $stops = (new JsonFile('school.json', 'school-store'))->read()['settings']['stops'] ?? [];
        $saved = (new JsonFile('bus.json', 'bus-store'))->read()['stops'] ?? [];
        $r1 = [];

        foreach (Slot::cases() as $slot) {
            foreach (Direction::cases() as $direction) {
                $stop = $saved[$slot->value][$direction->value] ?? null;

                // A stop without an id or a name was never shown.
                if (! is_array($stop) || ! is_string($stop['naptan_id'] ?? null) || ! is_string($stop['name'] ?? null)) {
                    continue;
                }

                $key = array_find_key($stops, fn (array $known) => $known['naptan_id'] === $stop['naptan_id']);

                if ($key === null) {
                    $key = $this->newKey($stop['name'], $stops);
                    $stops[$key] = $this->fromTfl($stop);
                } elseif (isset($stop['towards'])) {
                    $stops[$key]['towards'] = $stop['towards'];
                }

                $r1[$slot->value][$direction->value] = $key;
            }
        }

        return ['stops' => $stops, 'r1' => $r1];
    }

    private function fromTfl(array $found): array
    {
        $towards = $found['towards'] ?? null;
        $letter = $found['stop_letter'] ?? null;

        return [
            'naptan_id' => $found['naptan_id'],
            'name' => Str::limit($found['name'], 60, ''),
            'letter' => $letter === null ? null : Str::limit($letter, 4, ''),
            'towards' => $towards,
            'heading' => Str::limit($towards ? 'To '.$towards : $found['name'], 40, ''),
            'routes' => [],
        ];
    }

    private function newKey(string $name, array $stops): string
    {
        $base = Str::slug($name) ?: 'stop';
        $key = $base;

        for ($number = 2; isset($stops[$key]); $number++) {
            $key = "{$base}-{$number}";
        }

        return $key;
    }
}
