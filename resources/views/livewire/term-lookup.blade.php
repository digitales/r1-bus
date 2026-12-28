{{-- Sits inside the settings form, so Enter must not save that. --}}
<div class="mb-8 rounded-lg p-4 ring-1 ring-neutral-950/10">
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
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
            <p class="min-w-0 text-base/6 sm:text-sm/6">
                <span class="font-medium">{{ $school['name'] }}</span>
                <span class="block text-neutral-600">{{ $school['address'] }}</span>
            </p>
            <x-button icon="magnifying-glass" wire:click="lookUp" wire:loading.attr="disabled" wire:target="lookUp">
                <span wire:loading.remove wire:target="lookUp">Look up term dates</span>
                <span wire:loading wire:target="lookUp">Reading the page…</span>
            </x-button>
        </div>
        <details class="mt-2 text-base/6 sm:text-sm/6" wire:ignore.self @if ($page !== '') open @endif>
            <summary class="w-fit cursor-pointer text-neutral-600">Use the school's own page, or change school</summary>
            <div class="mt-3">
                <label for="term-page" class="font-medium">Page to read</label>
                <input id="term-page" type="url" name="term-page" wire:model="page" wire:keydown.enter.prevent="lookUp" placeholder="The council's page, found through GOV.UK" class="control mt-1">
                <p class="mt-1 text-pretty text-neutral-600">Academies, free schools and faith schools can set their own dates, and only the school lists its INSET days. Paste a link to its own term dates page to use that instead.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    @if ($school['website'])
                        <x-button :href="$school['website']" target="_blank" rel="noreferrer">Open the school's website</x-button>
                    @endif
                    <x-button wire:click="forget">Change school</x-button>
                </div>
            </div>
        </details>
    @endif

    @if ($problem)
        <x-banner kind="error" class="mt-4">{{ $problem }}</x-banner>
    @endif

    @if ($found)
        <div class="mt-4 border-t border-neutral-950/10 pt-4 text-base/6 sm:text-sm/6" role="status">
            <p class="font-medium">Found {{ count($found['terms']) }} {{ Str::plural('term', count($found['terms'])) }} and {{ count($found['closed']) }} {{ Str::plural('day', count($found['closed'])) }} off</p>
            <p class="text-neutral-600">{{ $inSetup ? 'Check them against the school\'s own list. Read from:' : 'They are on the calendar below. Check them, then press Save. Read from:' }}</p>
            <ul role="list" class="mt-1 space-y-1">
                @foreach ($found['pages'] as $address)
                    <li><a href="{{ $address }}" target="_blank" rel="noreferrer" class="wrap-anywhere underline underline-offset-2">{{ $address }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
