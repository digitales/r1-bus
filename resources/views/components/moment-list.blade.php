@props(['at', 'moments'])
<div>
    <h3 class="text-base/6 font-medium sm:text-sm/6">Changes on this day</h3>
    @if ($moments)
        <ul role="list" class="mt-2 max-w-md divide-y divide-neutral-950/5 overflow-hidden rounded-lg ring-1 ring-neutral-950/10">
            @foreach ($moments as $moment)
                <li>
                    <button type="button" wire:click="show('{{ $at->format('Y-m-d') }}', '{{ $moment['time'] }}')" @if ($moment['time'] === $at->format('H:i')) aria-current="time" @endif
                        class="flex w-full cursor-pointer gap-4 px-4 py-2.5 text-left text-base/6 hover:bg-neutral-950/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 aria-[current=time]:bg-neutral-950/5 aria-[current=time]:font-medium sm:text-sm/6">
                        <span class="tabular-nums">{{ $moment['time'] }}</span>
                        <span class="min-w-0">{{ $moment['label'] }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-1 text-base/6 text-neutral-600 sm:text-sm/6">{{ $slot }}</p>
    @endif
</div>
