<?php

namespace App\School;

/**
 * The parts of the school week screen, in the order they are drawn.
 */
final readonly class ScreenLayout
{
    public const MODULES = ['book' => 'Focus book', 'phonics' => 'Phonics', 'maths' => 'Maths', 'dates' => 'Dates'];

    /** Always shown across the page, so an early finish cannot be hidden by accident. */
    public const DATES = 'dates';

    private const DEFAULT = [
        ['id' => 'book', 'half' => false, 'shown' => true],
        ['id' => 'phonics', 'half' => true, 'shown' => true],
        ['id' => 'maths', 'half' => true, 'shown' => true],
        ['id' => self::DATES, 'half' => false, 'shown' => true],
    ];

    /** A made-up week, for showing a layout with something in it. */
    public const EXAMPLE = [
        'heading' => 'Week of 11 January',
        'subheading' => 'Reception',
        'rows' => [
            ['label' => 'Thu 14', 'text' => 'PE kit', 'style' => 'bold'],
            ['label' => 'Fri 15', 'text' => 'School finishes 13:45', 'style' => 'alert'],
            ['label' => 'Fri 15', 'text' => 'Library books back', 'style' => 'plain'],
        ],
        'topics' => [
            ['key' => 'book', 'label' => 'Focus book', 'text' => 'The Gruffalo'],
            ['key' => 'phonics', 'label' => 'Phonics', 'text' => 'sh, ch, th', 'detail' => 'and tricky words'],
            ['key' => 'maths', 'label' => 'Maths', 'text' => 'One more, one less'],
        ],
        'footer' => 'Next buses 14:30',
        'updated' => '11:00',
    ];

    /**
     * @param  list<array{id: string, half: bool, shown: bool}>  $modules
     */
    private function __construct(public array $modules) {}

    /**
     * Unknown and repeated parts are dropped and missing ones added at the end,
     * so a part added later appears without the layout being saved again.
     */
    public static function from(?array $saved): self
    {
        $modules = [];

        foreach ([...($saved ?? []), ...self::DEFAULT] as $module) {
            $id = $module['id'] ?? null;

            if (is_string($id) && isset(self::MODULES[$id]) && ! isset($modules[$id])) {
                $modules[$id] = [
                    'id' => $id,
                    'half' => $id !== self::DATES && ($module['half'] ?? false),
                    'shown' => $id === self::DATES || ($module['shown'] ?? true),
                ];
            }
        }

        return new self(array_values($modules));
    }

    public function move(string $id, int $position): self
    {
        $moved = array_values(array_filter($this->modules, fn (array $module) => $module['id'] === $id));
        $others = array_values(array_filter($this->modules, fn (array $module) => $module['id'] !== $id));
        array_splice($others, max(0, $position), 0, $moved);

        return new self($others);
    }

    public function toggle(string $id, string $setting): self
    {
        return self::from(array_map(
            fn (array $module) => $module['id'] === $id && in_array($setting, ['half', 'shown'], true)
                ? [$setting => ! $module[$setting]] + $module
                : $module,
            $this->modules,
        ));
    }

    /**
     * @return list<array{id: string, half: bool, shown: bool}>
     */
    public function shown(): array
    {
        return array_values(array_filter($this->modules, fn (array $module) => $module['shown']));
    }
}
