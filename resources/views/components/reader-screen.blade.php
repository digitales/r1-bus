@props(['screen', 'example' => false])
{{-- Draws what App\School\ScreenBuilder returns, the way the lock screen reader does. --}}
<div {{ $attributes->class('reader') }}>
    @php
        $picture = app(App\School\ScreenImage::class)->png($screen, $example);
        $larger = ($screen['text_size'] ?? 'standard') !== 'standard';
    @endphp
    <div class="reader-screen" @if ($picture) data-picture @endif>
        @if ($picture)
            <img src="data:image/png;base64,{{ base64_encode($picture) }}" alt="" width="480" height="720" class="reader-picture">
        @endif
        {{-- Behind a picture, the words are still here for screen readers. --}}
        <div @class(['sr-only' => $picture, 'contents' => ! $picture])>
        <p class="reader-heading">{{ $screen['heading'] }}</p>
        <p>{{ $screen['subheading'] }}</p>

        <div class="mt-[calc(14*var(--u))] min-h-0 flex-1 overflow-hidden">
            @foreach ($screen['buses'] ?? [] as $bus)
                <div class="reader-rule reader-bus">
                    <span class="reader-route">{{ $bus['route'] }}</span>
                    <span>{{ $bus['destination'] }}</span>
                    @if ($bus['minutes'] < 1)
                        <span class="reader-heading col-span-2">due</span>
                    @else
                        <x-reader-digits :number="$bus['minutes']" />
                        <span class="reader-small self-end pb-[calc(20*var(--u))]">min</span>
                    @endif
                </div>
            @endforeach

            @if ($screen['rows'] ?? [])
                <div class="reader-rule py-[calc(10*var(--u))]">
                    @foreach ($screen['rows'] as $row)
                        <div class="reader-row" data-style="{{ $row['style'] }}">
                            <span class="font-bold">{{ $row['label'] }}</span>
                            <span>
                                <span @class(['font-bold' => $row['style'] !== 'plain'])>{{ $row['text'] }}</span>
                                @if ($row['detail'] ?? null)
                                    <span class="reader-small block">{{ $row['detail'] }}</span>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif

            @foreach ($screen['topics'] ?? [] as $topic)
                <div class="reader-rule py-[calc(10*var(--u))]">
                    <p class="reader-small font-bold uppercase">{{ $topic['label'] }}</p>
                    <p class="reader-heading">{{ $topic['text'] }}</p>
                    @if ($topic['detail'] ?? null)
                        <p>{{ $topic['detail'] }}</p>
                    @endif
                </div>
            @endforeach

            @if ($screen['message'] ?? null)
                <p class="reader-rule pt-[calc(16*var(--u))]">{{ $screen['message'] }}</p>
            @endif
        </div>
        </div>

        <div @class(['reader-rule flex justify-between pt-[calc(12*var(--u))]', 'reader-small' => ! $larger])>
            <span>{{ $screen['footer'] ?? '' }}</span>
            <span>Updated {{ $screen['updated'] }}</span>
        </div>
    </div>
</div>
