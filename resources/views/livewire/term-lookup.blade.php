@php($day = fn (string $date) => \Carbon\CarbonImmutable::parse($date)->format('D j M Y'))
{{-- Sits inside the settings form, so Enter must not save that. --}}
<div class="mb-8 max-w-xl rounded-lg p-4 ring-1 ring-neutral-950/10">
    @if ($school === null)
        <label for="school-search" class="text-base/6 font-medium sm:text-sm/6">Look them up for your school</label>
        <div class="mt-1 flex items-center gap-2">
            <input id="school-search" type="search" name="school-search" wire:model="query" wire:keydown.enter.prevent="search" placeholder="School name" class="control">
            <x-button wire:click="search" wire:loading.attr="disabled" wire:target="search">
                <span wire:loading.remove wire:target="search">Search</span>
                <span wire:loading wire:target="search">Searching…</span>
            </x-button>
        </div>
        @if ($schools)
            <ul role="list" class="mt-4 max-h-96 divide-y divide-neutral-950/5 overflow-y-auto rounded-lg ring-1 ring-neutral-950/10">
                @foreach ($schools as $option)
                    <li wire:key="school-{{ $option['urn'] }}">
                        <button type="button" wire:click="choose({{ $option['urn'] }})" class="w-full cursor-pointer px-3 py-2.5 text-left text-base/6 hover:bg-neutral-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 sm:text-sm/6">
                            <span class="font-medium">{{ $option['name'] }}</span>
                            <span class="text-neutral-600">{{ $option['place'] }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            @if ($more)
                <p class="mt-2 text-base/6 text-neutral-600 sm:text-sm/6">Not there? Type more of the name. The register only lists ten at a time.</p>
            @endif
        @endif
    @else
        <div class="flex items-start justify-between gap-4">
            <p class="min-w-0 text-base/6 sm:text-sm/6">
                <span class="font-medium">{{ $school['name'] }}</span>
                <span class="block text-neutral-600">{{ $school['address'] }}</span>
                @if ($school['website'])
                    <a href="{{ $school['website'] }}" target="_blank" rel="noreferrer" class="underline underline-offset-2">School website</a>
                @endif
            </p>
            <x-button variant="ghost" wire:click="forget">Change school</x-button>
        </div>
        <div class="mt-4">
            <label for="term-page" class="text-base/6 font-medium sm:text-sm/6">Page to read</label>
            <input id="term-page" type="url" name="term-page" wire:model="page" wire:keydown.enter.prevent="lookUp" placeholder="The council's page, found through GOV.UK" class="control mt-1">
            <p class="mt-1 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Academies, free schools and faith schools can set their own dates, and only the school lists its INSET days. Paste a link to its own term dates page to use that instead.</p>
        </div>
        <x-button class="mt-4" icon="magnifying-glass" wire:click="lookUp" wire:loading.attr="disabled" wire:target="lookUp">
            <span wire:loading.remove wire:target="lookUp">Look up term dates</span>
            <span wire:loading wire:target="lookUp">Reading the page…</span>
        </x-button>
    @endif

    @if ($problem)
        <x-banner kind="error" class="mt-4">{{ $problem }}</x-banner>
    @endif

    @if ($used)
        <x-banner class="mt-4">Added below. Check them, then press Save.</x-banner>
    @endif

    @if ($found)
        <div class="mt-5 border-t border-neutral-950/10 pt-4 text-base/6 sm:text-sm/6" role="status">
            <p class="font-medium">Found these dates</p>
            <ul role="list" class="mt-2 space-y-1">
                @foreach ($found['terms'] as $term)
                    <li>
                        <span class="tabular-nums">{{ $day($term['start']) }} to {{ $day($term['end']) }}</span>
                        @if ($term['warning'])
                            <span class="block text-amber-700">{{ $term['warning'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($found['closed'])
                <p class="mt-3 font-medium">Days off in term time</p>
                <ul role="list" class="mt-2 space-y-1">
                    @foreach ($found['closed'] as $off)
                        <li><span class="tabular-nums">{{ $day($off['date']) }}</span> <span class="text-neutral-600">{{ $off['reason'] }}</span></li>
                    @endforeach
                </ul>
            @endif
            <p class="mt-3 text-neutral-600">Read from
                @foreach ($found['pages'] as $address)
                    <a href="{{ $address }}" target="_blank" rel="noreferrer" class="wrap-anywhere underline underline-offset-2">{{ $address }}</a>{{ $loop->last ? '.' : ($loop->remaining === 1 ? ' and' : ',') }}
                @endforeach
            </p>
            <x-button variant="primary" class="mt-4" wire:click="useDates">Use these dates</x-button>
        </div>
    @endif
</div>
