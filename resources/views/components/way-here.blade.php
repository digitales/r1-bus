@props(['minutes', 'longest', 'train' => false, 'number' => null, 'stopped' => false])
{{-- A road or track with the stop at the left end. What is $longest minutes away or more is at the other end. --}}
<div aria-hidden="true" {{ $attributes->class(['way-here', 'opacity-40 grayscale' => $stopped]) }} @if ($train) data-train @endif style="--away: {{ round(min($minutes, $longest) / $longest, 3) }}">
    <svg viewBox="0 0 24 62" class="way-here-stop"><path fill="#4b5560" d="M10.500 20h3v42h-3z"/><circle cx="12" cy="12" r="9" fill="#fff" stroke="{{ $train ? '#2a5bd7' : '#c4251f' }}" stroke-width="5"/></svg>
    <x-vehicle :$train :$number class="way-here-vehicle" />
</div>
