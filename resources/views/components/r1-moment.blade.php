@props(['at', 'live'])
@php
    $moment = $live ? null : $at->format('Y-m-d\TH:i');
    // The page the R1 opens, asking the admin instead of using the R1's link. It
    // is written into the frame because the host refuses to have its pages framed.
    $page = view('r1', ['arrivalsUrl' => route('r1.preview.arrivals', ['at' => $moment]), 'refreshSeconds' => config('bus.cache_seconds')])->render();
@endphp
<div class="w-[280px] max-w-full overflow-hidden rounded-3xl bg-rabbit p-5">
    <iframe wire:key="r1-{{ $moment ?? 'now' }}" srcdoc="{{ $page }}" title="{{ $live ? 'The R1 now' : 'The R1 at this time' }}" width="240" height="282" class="max-w-none rounded-lg bg-black"></iframe>
</div>
@unless ($live)
    <p class="mt-3 max-w-[280px] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">TfL only gives live times, so any buses are the ones due now, not at {{ $at->format('H:i') }}.</p>
@endunless
