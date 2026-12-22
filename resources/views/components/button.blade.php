@props(['variant' => 'secondary', 'size' => 'sm', 'icon' => null, 'href' => null])
@php
    $classes = [
        'relative inline-flex shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-md text-base/6 font-medium whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 disabled:cursor-progress disabled:opacity-60 sm:text-sm/5',
        'bg-neutral-950 text-white hover:bg-neutral-800' => $variant === 'primary',
        'bg-white text-neutral-950 ring-1 ring-neutral-950/15 hover:bg-neutral-50' => $variant === 'secondary',
        'text-neutral-600 hover:bg-neutral-950/5 hover:text-neutral-950' => $variant === 'ghost',
        'py-2' => $size === 'md',
        'py-1' => $size === 'sm',
        ($size === 'md' ? 'pr-3 pl-2' : 'pr-2.5 pl-1.5') => $icon !== null,
        ($size === 'md' ? 'px-3' : 'px-2.5') => $icon === null,
    ];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>@if ($icon)<x-icon :name="$icon" />@endif{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button'])->class($classes) }}>@if ($icon)<x-icon :name="$icon" />@endif{{ $slot }}</button>
@endif
