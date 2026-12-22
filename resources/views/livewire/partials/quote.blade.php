@if ($quote)
    <p class="mt-1.5 border-l-2 border-neutral-950/15 pl-3 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">{{ $quote }}</p>
    @unless (\App\School\WeekExtraction::quoted($quote, $text))
        <p class="mt-1.5 text-base/6 text-red-700 sm:text-sm/6">Those words are not in the email, so check this one.</p>
    @endunless
@endif
