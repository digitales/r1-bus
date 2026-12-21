@if ($quote)
    <p class="muted quote">“{{ $quote }}”</p>
    @unless (\App\School\WeekExtraction::quoted($quote, $text))
        <p class="error">Those words are not in the email, so check this one.</p>
    @endunless
@endif
