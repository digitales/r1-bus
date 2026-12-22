<?php

namespace App\School;

use App\Enums\ReaderView;
use Carbon\CarbonImmutable;

/**
 * What the reader shows through one school day: the blocks someone set, and
 * what fills the time around them.
 */
final readonly class DayPlan
{
    /** @var array<int, array<string, mixed>> in order of start, keyed as given */
    private array $blocks;

    /**
     * @param  array<int, array{start: CarbonImmutable, end: CarbonImmutable, view: ReaderView, stop: ?string, journey?: ?string, moved?: bool}>  $blocks
     */
    public function __construct(array $blocks, private bool $school = true)
    {
        uasort($blocks, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        $this->blocks = $blocks;
    }

    public function viewAt(CarbonImmutable $time): ReaderView
    {
        return $this->blockAt($time)['view'] ?? $this->fillerAt($time);
    }

    /**
     * An early finish can move a block on top of another. The moved one wins,
     * then the one that started last.
     */
    public function blockAt(CarbonImmutable $time): ?array
    {
        $key = $this->keyAt($time);

        return $key === null ? null : $this->blocks[$key];
    }

    /**
     * The next time a block starts or ends.
     */
    public function nextChange(CarbonImmutable $time): ?CarbonImmutable
    {
        return array_find($this->changes(), fn (CarbonImmutable $change) => $change->gt($time));
    }

    /**
     * The day's first block of buses or trains.
     */
    public function firstTravel(): ?array
    {
        return array_find($this->blocks, fn (array $block) => $block['view']->isTravel());
    }

    public function nextTravel(CarbonImmutable $time): ?array
    {
        return array_find($this->blocks, fn (array $block) => $block['view']->isTravel() && $block['start']->gt($time));
    }

    /**
     * The start of the first trip and the end of the last.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function travelHours(): ?array
    {
        $trips = array_filter($this->blocks, fn (array $block) => $block['view']->isTravel());

        return $trips === [] ? null : [min(array_column($trips, 'start')), max(array_column($trips, 'end'))];
    }

    /**
     * The key of the day's first bus stop.
     */
    public function firstStop(): ?string
    {
        return array_find($this->blocks, fn (array $block) => $block['stop'] !== null)['stop'] ?? null;
    }

    /**
     * The time between $from and $to cut up by what shows. The key is the
     * block's, or null where no block is set.
     *
     * @return list<array{start: CarbonImmutable, end: CarbonImmutable, view: ReaderView, stop: ?string, journey: ?string, key: ?int}>
     */
    public function segments(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $segments = [];
        $inside = array_filter($this->changes(), fn (CarbonImmutable $change) => $change->gt($from) && $change->lt($to));
        $starts = [$from, ...$inside];

        foreach ($starts as $index => $start) {
            $end = $starts[$index + 1] ?? $to;
            $key = $this->keyAt($start);
            $view = $this->viewAt($start);
            $last = array_key_last($segments);

            if ($last !== null && $segments[$last]['key'] === $key && $segments[$last]['view'] === $view) {
                $segments[$last]['end'] = $end;
            } else {
                $segments[] = ['start' => $start, 'end' => $end, 'view' => $view, 'stop' => $this->blocks[$key ?? -1]['stop'] ?? null, 'journey' => $this->blocks[$key ?? -1]['journey'] ?? null, 'key' => $key];
            }
        }

        return $segments;
    }

    private function keyAt(CarbonImmutable $time): ?int
    {
        $found = null;

        foreach ($this->blocks as $key => $block) {
            if ($time->gte($block['start']) && $time->lt($block['end'])
                && ($found === null || ($block['moved'] ?? false) >= ($this->blocks[$found]['moved'] ?? false))) {
                $found = $key;
            }
        }

        return $found;
    }

    /**
     * Before the first trip the day ahead matters most, between trips the week
     * does, and after the last one the next school day. That is also all there
     * is to say on a day off.
     */
    private function fillerAt(CarbonImmutable $time): ReaderView
    {
        if (! $this->school) {
            return ReaderView::Tomorrow;
        }

        $trips = array_filter($this->blocks, fn (array $block) => $block['view']->isTravel()) ?: $this->blocks;
        $ahead = array_filter($trips, fn (array $block) => $block['start']->gt($time));

        return match (count($ahead)) {
            0 => ReaderView::Tomorrow,
            count($trips) => ReaderView::Today,
            default => ReaderView::Week,
        };
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function changes(): array
    {
        $changes = [...array_column($this->blocks, 'start'), ...array_column($this->blocks, 'end')];
        sort($changes);

        return array_values(array_unique($changes));
    }
}
