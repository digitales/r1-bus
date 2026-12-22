@props(['screen', 'at', 'live'])
@php
    // Neither can say what was or will be due at another time.
    $source = ['buses' => 'TfL', 'trains' => 'National Rail'][$screen['mode']] ?? null;

    if ($source === null) {
        $screen['updated'] = $at->format('H:i');
    }
@endphp
<x-reader-device :label="$live ? 'The X4 Pro now' : 'The X4 Pro at this time'"><x-reader-screen :screen="$screen" /></x-reader-device>
@if ($source && ! $live)
    <p class="mt-3 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">{{ $source }} only gives live times, so these are the {{ $screen['mode'] }} due now, not at {{ $at->format('H:i') }}.</p>
@endif
