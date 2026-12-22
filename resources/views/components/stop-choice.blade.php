@props(['stop'])
<button type="button" {{ $attributes->class('w-full cursor-pointer px-3 py-2.5 text-left text-base/6 hover:bg-neutral-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 sm:text-sm/6') }}>
    <span class="font-medium">{{ $stop['name'] }}@if ($stop['stop_letter']), Stop {{ $stop['stop_letter'] }}@endif</span>
    @if ($stop['towards'])
        <span class="text-neutral-600">towards {{ $stop['towards'] }}</span>
    @endif
</button>
