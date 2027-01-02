{{-- On a light page the logo sits in a dark tile, the same one as the browser icon. --}}
@props(['onDark' => false, 'bus' => false])
<span {{ $attributes->class('inline-flex items-center gap-2.5 font-display leading-none font-extrabold') }}>
    @if ($bus)
        {{-- From before the logo, for the white and red dashboard. --}}
        <svg viewBox="0 0 24 24" aria-hidden="true" class="size-8 shrink-0 fill-bus"><path fill-rule="evenodd" d="M5 2h14a2 2 0 0 1 2 2v14h-2v3h-4v-3H9v3H5v-3H3V4a2 2 0 0 1 2-2Zm0 3v6h6.25V5H5Zm7.75 0v6H19V5h-6.25ZM6.5 13.5a1.25 1.25 0 1 0 0 2.5 1.25 1.25 0 0 0 0-2.5Zm11 0a1.25 1.25 0 1 0 0 2.5 1.25 1.25 0 0 0 0-2.5Z" /></svg>
    @elseif ($onDark)
        <x-lace-shoe class="h-14 shrink-0" />
    @else
        <img src="/icon.svg" alt="" class="size-10 shrink-0">
    @endif
    <span class="whitespace-nowrap">Where's Your<br>Other Shoe</span>
</span>
