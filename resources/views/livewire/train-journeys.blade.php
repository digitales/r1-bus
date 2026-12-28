<div class="space-y-12" wire:poll.60s.visible>
    @if (! $hasKey && ! auth()->user()?->owner)
        <p class="rounded-lg bg-amber-50 px-4 py-3 text-base/6 text-amber-950 sm:text-sm/6">Train times are not switched on for this site yet. You can add journeys now, and their times will show once they are.</p>
    @elseif (! $hasKey)
        <div class="rounded-lg bg-amber-50 px-4 py-3 text-base/6 text-amber-950 sm:text-sm/6">
            <p class="font-medium">Train times need a free National Rail key.</p>
            <ol class="mt-2 list-decimal space-y-1 pl-5">
                <li><a href="https://raildata.org.uk/registerPartner" class="underline underline-offset-2">Register at the Rail Data Marketplace</a> as an individual. Approval can take a few working days.</li>
                <li><a href="https://raildata.org.uk/dataProduct/P-d81d6eaf-8060-4467-a339-1c833e50cbbe/overview" class="underline underline-offset-2">Subscribe to Live Departure Board</a>, which is free.</li>
                <li>Copy the Consumer key from its Specification tab and set it as NATIONAL_RAIL_API_KEY on the server.</li>
            </ol>
            <p class="mt-2">You can add journeys before the key arrives.</p>
        </div>
    @endif

    <x-section title="Add a journey" hint="Start typing a station and pick it from the list. Only direct trains are shown.">
        <form wire:submit="add" class="max-w-xl space-y-4">
            <div class="grid items-start gap-4 sm:grid-cols-2">
                <x-field label="From" model="from" list="stations" autocomplete="off" />
                <x-field label="To" model="to" list="stations" autocomplete="off" />
            </div>
            <label class="flex items-center gap-2 text-base/6 sm:text-sm/6"><input type="checkbox" name="both" wire:model="both" class="size-4 accent-neutral-950"> Add the way back too</label>
            <x-button type="submit" variant="primary" size="md">Add journey</x-button>
        </form>
        @if ($notice)
            <x-banner class="mt-4">{{ $notice }}</x-banner>
        @endif
    </x-section>

    @foreach ($boards as $id => $board)
        <x-section wire:key="journey-{{ $id }}" :title="$board['journey']->from->name.' to '.$board['journey']->to->name">
            <x-slot:actions>
                <x-remove :label="'Remove '.$board['journey']->from->name.' to '.$board['journey']->to->name" wire:click="remove('{{ $id }}')" wire:confirm="Remove this journey?" />
            </x-slot:actions>

            @if ($board['problem'])
                @if ($hasKey)
                    <x-banner kind="error">{{ $board['problem'] }}</x-banner>
                @else
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">Times show here once train times are switched on.</p>
                @endif
            @elseif ($board['departures']->trains === [])
                <p class="text-base/6 text-neutral-600 sm:text-sm/6">No direct trains in the next {{ config('trains.look_ahead_minutes') / 60 }} hours.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-base/6 whitespace-nowrap tabular-nums sm:text-sm/6">
                        <thead class="text-neutral-600">
                            <tr>
                                <th scope="col" class="py-2 pr-6 font-normal">Leaves</th>
                                <th scope="col" class="py-2 pr-6 font-normal">Expected</th>
                                <th scope="col" class="py-2 pr-6 font-normal">Platform</th>
                                <th scope="col" class="py-2 pr-6 font-normal">Arrives</th>
                                <th scope="col" class="py-2 font-normal">Train to</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-950/5">
                            @foreach ($board['departures']->trains as $train)
                                @php($clock = fn (?int $time) => $time === null ? '' : \Carbon\CarbonImmutable::createFromTimestamp($time, config('bus.timezone'))->format('H:i'))
                                <tr>
                                    <td @class(['py-2 pr-6 font-medium', 'line-through' => $train->cancelled])>{{ $clock($train->scheduledAt) }}</td>
                                    <td @class(['py-2 pr-6', 'text-red-700' => $train->status() !== 'On time'])>{{ $train->status() === 'Late' ? $clock($train->expectedAt) : $train->status() }}</td>
                                    <td class="py-2 pr-6">{{ $train->platform }}</td>
                                    <td class="py-2 pr-6">{{ $clock($train->arrivesAt) }}</td>
                                    <td class="py-2">{{ $train->destination }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-base/6 text-neutral-600 sm:text-sm/6">{{ $board['departures']->stale ? 'Old times, National Rail is not answering. ' : '' }}Updated {{ $board['departures']->fetchedAt->format('H:i') }}.</p>
            @endif
        </x-section>
    @endforeach

    <p class="text-base/6 text-neutral-600 sm:text-sm/6">Train times powered by <a href="https://www.nationalrail.co.uk" class="underline underline-offset-2">National Rail Enquiries</a>.</p>
</div>
