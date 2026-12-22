<?php

namespace App\School;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What the reader needs to know about the school and the trip there. Typed in
 * on the admin page as JSON.
 */
final readonly class SchoolSettings
{
    /**
     * @param  list<array{start: string, end: string}>  $terms
     * @param  list<string>  $closed
     * @param  array<string, array{naptan_id: string, name: string, letter: ?string, heading: string, routes: list<string>}>  $stops
     * @param  list<array{start: string, end: string, stop: string, follows_finish: bool}>  $periods
     * @param  list<string>  $allowedSenders
     */
    private function __construct(
        public string $class,
        public array $terms,
        public array $closed,
        public string $normalFinish,
        public array $stops,
        public array $periods,
        public array $allowedSenders,
    ) {}

    /**
     * @throws ValidationException
     */
    public static function fromArray(array $data): self
    {
        $data = Validator::make($data, [
            'class' => ['nullable', 'string', 'max:40'],
            'terms' => ['present', 'array', 'list'],
            'terms.*.start' => ['required', 'date_format:Y-m-d'],
            'terms.*.end' => ['required', 'date_format:Y-m-d', 'after_or_equal:terms.*.start'],
            'closed' => ['array', 'list'],
            'closed.*' => ['date_format:Y-m-d'],
            'normal_finish' => ['required', 'date_format:H:i'],
            'stops' => ['present', 'array'],
            'stops.*.naptan_id' => ['required', 'string', 'alpha_num'],
            'stops.*.name' => ['required', 'string', 'max:60'],
            'stops.*.letter' => ['nullable', 'string', 'max:4'],
            'stops.*.heading' => ['required', 'string', 'max:40'],
            'stops.*.routes' => ['array', 'list'],
            'stops.*.routes.*' => ['string', 'max:6'],
            'periods' => ['present', 'array', 'list'],
            'periods.*.start' => ['required', 'date_format:H:i'],
            'periods.*.end' => ['required', 'date_format:H:i', 'after:periods.*.start'],
            'periods.*.stop' => ['required', 'string'],
            'periods.*.follows_finish' => ['boolean'],
            'allowed_senders' => ['array', 'list'],
            'allowed_senders.*' => ['string', 'max:200'],
        ], [
            'terms.*.end.after_or_equal' => 'A term cannot end before it starts.',
            'periods.*.end.after' => 'Bus times cannot end before they start.',
            'periods.*.stop.required' => 'Pick a stop for these times.',
        ], [
            'terms.*.start' => 'first day',
            'terms.*.end' => 'last day',
            'closed.*' => 'date',
            'normal_finish' => 'finish time',
            'stops.*.name' => 'stop name',
            'stops.*.heading' => 'title on the reader',
            'stops.*.routes.*' => 'route',
            'periods.*.start' => 'start time',
            'periods.*.end' => 'end time',
            'allowed_senders.*' => 'sender',
        ])->after(function ($validator) use ($data) {
            foreach ($data['periods'] ?? [] as $index => $period) {
                $stop = is_array($period) ? ($period['stop'] ?? null) : null;

                if (is_string($stop) && ! isset($data['stops'][$stop])) {
                    $validator->errors()->add("periods.{$index}.stop", "Period {$index} uses the stop \"{$stop}\", which is not in stops.");
                }
            }
        })->validate();

        $periods = array_map(fn (array $period) => [
            'start' => $period['start'],
            'end' => $period['end'],
            'stop' => $period['stop'],
            'follows_finish' => (bool) ($period['follows_finish'] ?? false),
        ], $data['periods']);

        usort($periods, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return new self(
            class: $data['class'] ?? '',
            terms: $data['terms'],
            closed: $data['closed'] ?? [],
            normalFinish: $data['normal_finish'],
            stops: array_map(fn (array $stop) => [
                'naptan_id' => $stop['naptan_id'],
                'name' => $stop['name'],
                'letter' => $stop['letter'] ?? null,
                'heading' => $stop['heading'],
                'routes' => $stop['routes'] ?? [],
            ], $data['stops']),
            periods: $periods,
            allowedSenders: array_map(fn (string $sender) => strtolower(trim($sender)), $data['allowed_senders'] ?? []),
        );
    }

    /**
     * The shape a new install starts from. It has no terms, so nothing shows
     * until they are filled in.
     */
    public static function blank(): array
    {
        return [
            'class' => '',
            'terms' => [],
            'closed' => [],
            'normal_finish' => '15:15',
            'stops' => (object) [],
            'periods' => [],
            'allowed_senders' => [],
        ];
    }

    /**
     * An entry is a whole address, or a domain written with or without the @.
     */
    public function allowsSender(string ...$addresses): bool
    {
        foreach ($addresses as $address) {
            $address = strtolower(trim($address));

            if (! str_contains($address, '@')) {
                continue;
            }

            foreach ($this->allowedSenders as $allowed) {
                $matches = str_contains(ltrim($allowed, '@'), '@')
                    ? $address === $allowed
                    : substr($address, strrpos($address, '@') + 1) === ltrim($allowed, '@');

                if ($allowed !== '' && $matches) {
                    return true;
                }
            }
        }

        return false;
    }
}
