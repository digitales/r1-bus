@props(['label' => 'Lock screen reader'])
<div role="group" aria-label="{{ $label }}" {{ $attributes->class('@container w-full') }}>
    <div class="rounded-[7cqw] bg-neutral-900 p-[4cqw] pb-[13cqw] shadow-2xl ring-1 ring-black/10">
        <div class="overflow-hidden rounded-[2.5cqw]">{{ $slot }}</div>
    </div>
</div>
