{{-- On a light page the logo sits in a dark tile, the same one as the browser icon. --}}
@props(['onDark' => false])
<span {{ $attributes->class('inline-flex items-center gap-2.5 font-display leading-none font-extrabold') }}>
    @if ($onDark)
        <x-lace-shoe class="h-14 shrink-0" />
    @else
        <img src="/icon.svg" alt="" class="size-10 shrink-0">
    @endif
    <span class="whitespace-nowrap">Where's Your<br>Other Shoe</span>
</span>
