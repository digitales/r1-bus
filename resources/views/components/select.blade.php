<span class="inline-grid w-full grid-cols-[1fr_--spacing(8)]">
    <select {{ $attributes->class('control col-span-full row-start-1 appearance-none pr-8') }}>{{ $slot }}</select>
    <svg viewBox="0 0 8 5" width="8" height="5" class="pointer-events-none col-start-2 row-start-1 place-self-center fill-none stroke-neutral-600" aria-hidden="true"><path d="M.5.5 4 4 7.5.5" /></svg>
</span>
