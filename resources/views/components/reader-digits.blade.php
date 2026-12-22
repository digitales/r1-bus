@props(['number'])
@php
    // The same seven-segment digits as reader/app/lib/screen.lua.
    $segments = ['abcdef', 'bc', 'abged', 'abgcd', 'fgbc', 'afgcd', 'afgedc', 'abc', 'abcdefg', 'abcdfg'];
    $bars = [
        'a' => [0, 0, 30, 8], 'g' => [0, 24, 30, 8], 'd' => [0, 48, 30, 8],
        'f' => [0, 0, 8, 28], 'b' => [22, 0, 8, 28],
        'e' => [0, 28, 8, 28], 'c' => [22, 28, 8, 28],
    ];
    $digits = str_split((string) $number);
@endphp
<svg viewBox="0 0 {{ count($digits) * 40 - 10 }} 56" role="img" aria-label="{{ $number }}" {{ $attributes->class('reader-digits') }}>
    @foreach ($digits as $place => $digit)
        @foreach (str_split($segments[(int) $digit]) as $segment)
            @php([$x, $y, $width, $height] = $bars[$segment])
            <rect x="{{ $x + $place * 40 }}" y="{{ $y }}" width="{{ $width }}" height="{{ $height }}" />
        @endforeach
    @endforeach
</svg>
