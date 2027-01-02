<div class="space-y-10">
<x-section title="Text size" hint="For every screen on the X4 Pro. A busy week gets the largest text that still fits everything in, and larger buses and trains show fewer at a time." class="border-t-0! pt-0!">
    <fieldset>
        <legend class="sr-only">Text size</legend>
        <div class="flex flex-wrap gap-2">
            @foreach (App\Enums\TextSize::cases() as $choice)
                <label wire:key="size-{{ $choice->value }}" class="flex cursor-pointer items-center gap-2 rounded-lg bg-white px-3 py-2 text-base/6 ring-1 ring-neutral-950/10 has-checked:ring-2 has-checked:ring-neutral-950 sm:text-sm/6">
                    <input type="radio" name="size" value="{{ $choice->value }}" wire:click="resize('{{ $choice->value }}')" @checked($choice === $size) class="size-4 accent-neutral-950">
                    {{ $choice->label() }}
                </label>
            @endforeach
        </div>
    </fieldset>
    @if ($size !== App\Enums\TextSize::Standard)
        <p class="mt-3 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">For larger buses the X4 Pro needs version 1.4.0 of the app or later. <a href="{{ route('reader.setup') }}" class="underline">Download and install it again</a> if yours is older. The other screens change without it.</p>
    @endif
</x-section>
<x-section title="School screen" hint="Drag the parts into the order you want. Two half-width parts in a row sit side by side. Changes save straight away.">
    <div class="flex flex-wrap items-start gap-x-12 gap-y-8">
        <div class="min-w-0 flex-1 basis-80">
            <ul role="list" wire:sort="move" class="space-y-2">
                @foreach ($modules as $index => $module)
                    <li wire:key="module-{{ $module['id'] }}" wire:sort:item="{{ $module['id'] }}" class="flex items-center gap-2 rounded-lg bg-white p-2 ring-1 ring-neutral-950/10">
                        <span wire:sort:handle class="cursor-grab touch-none p-2 text-neutral-500 active:cursor-grabbing" aria-hidden="true"><x-icon name="bars-3" /></span>
                        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1 text-base/6 sm:text-sm/6">
                            <span @class(['w-full font-medium sm:w-auto sm:min-w-24 sm:flex-1', 'text-neutral-500 line-through' => ! $module['shown']])>{{ $names[$module['id']] }}</span>
                            @if ($module['id'] === App\School\ScreenLayout::DATES)
                                <span class="text-neutral-600">Always shown</span>
                            @else
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" wire:key="half-{{ $module['id'] }}-{{ $module['half'] ? 1 : 0 }}" wire:click="toggle('{{ $module['id'] }}', 'half')" @checked($module['half']) @disabled(! $module['shown']) aria-label="{{ $names[$module['id']] }} at half width" class="size-5 accent-neutral-950 sm:size-4">
                                    Half width
                                </label>
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" wire:key="shown-{{ $module['id'] }}-{{ $module['shown'] ? 1 : 0 }}" wire:click="toggle('{{ $module['id'] }}', 'shown')" @checked($module['shown']) aria-label="Show {{ $names[$module['id']] }}" class="size-5 accent-neutral-950 sm:size-4">
                                    Show
                                </label>
                            @endif
                        </div>
                        <div class="flex">
                            @foreach (['up' => $index - 1, 'down' => $index + 1] as $way => $position)
                                <button type="button" id="{{ $module['id'] }}-{{ $way }}"
                                    x-on:click="$wire.move('{{ $module['id'] }}', {{ $position }}).then(() => $nextTick(() => {
                                        {{-- The row has moved in the page, which drops the focus. --}}
                                        const [same, other] = ['{{ $way }}', '{{ $way === 'up' ? 'down' : 'up' }}'].map((way) => document.getElementById('{{ $module['id'] }}-' + way));
                                        (same.disabled ? other : same).focus();
                                    }))" @disabled(! isset($modules[$position])) aria-label="Move {{ $names[$module['id']] }} {{ $way }}" class="cursor-pointer rounded-md p-2 text-neutral-500 hover:bg-neutral-950/5 hover:text-neutral-950 focus-visible:outline-2 focus-visible:outline-blue-600 disabled:cursor-default disabled:opacity-30">
                                    <x-icon name="chevron-down" @class(['rotate-180' => $way === 'up']) />
                                </button>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3 flex min-h-8 items-center gap-4">
                @if ($changed)
                    <x-button variant="ghost" wire:click="startAgain">Back to the standard layout</x-button>
                @endif
                <p role="status" class="text-base/6 text-green-700 sm:text-sm/6">{{ $saved ? 'Saved. The X4 Pro uses this at its next refresh.' : '' }}</p>
            </div>
        </div>
        <div class="w-full max-w-64">
            <x-reader-device label="Your layout with a made-up week"><x-reader-screen :screen="$example" /></x-reader-device>
            <p class="mt-3 text-center text-base/6 text-neutral-600 sm:text-sm/6">Your layout with a made-up week</p>
        </div>
    </div>
</x-section>
</div>
