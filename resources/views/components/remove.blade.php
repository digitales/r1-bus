@props(['label'])
<button type="button" aria-label="{{ $label }}" {{ $attributes->class('relative shrink-0 cursor-pointer rounded-md p-2 text-neutral-500 hover:bg-neutral-950/5 hover:text-neutral-950 focus-visible:outline-2 focus-visible:outline-blue-600') }}>
    <span class="absolute top-1/2 left-1/2 size-[max(100%,3rem)] -translate-1/2 pointer-fine:hidden" aria-hidden="true"></span>
    <x-icon name="trash" />
</button>
