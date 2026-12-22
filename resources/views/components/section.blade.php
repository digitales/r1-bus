@props(['title', 'hint' => null])
<section {{ $attributes->class('border-t border-neutral-950/10 pt-8') }}>
    <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
        <div class="min-w-0">
            <h2 class="text-lg/7 font-semibold sm:text-base/6">{{ $title }}</h2>
            @if ($hint)
                <p class="mt-1 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">{{ $hint }}</p>
            @endif
        </div>
        {{ $actions ?? '' }}
    </div>
    <div class="mt-5">{{ $slot }}</div>
</section>
