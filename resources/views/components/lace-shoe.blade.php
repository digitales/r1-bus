{{-- The logo: a trainer whose loose lace makes a question mark. Its sole is white, so it needs a dark ground. --}}
@props(['label' => null])
<svg viewBox="0 0 220 256" @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif {{ $attributes }}>
    <path fill="#ff7a3d" d="M24 158c0-12 6-18 18-18h40c10 0 14 6 18 16 8 20 24 32 54 38 30 5 44 16 44 36H24Z"/>
    <rect width="190" height="22" x="16" y="224" fill="#fff" rx="11"/>
    <path fill="#fff" d="M166 224c0-16 8-24 18-21 10 5 14 13 14 21Z"/>
    <g fill="none" stroke="#8cf0c4" stroke-linecap="round" stroke-linejoin="round">
        <path stroke-width="10" d="m100 188 16-18M122 203l16-18"/>
        <path stroke-width="20" d="M116 170c-14-18-12-36 6-50 20-15 36-26 36-52 0-30-22-50-52-50-28 0-48 18-50 44"/>
    </g>
    <path stroke="#fff" stroke-width="20" d="m56 60-2 18"/>
    <path fill="#fff" d="M35 170a11 11 0 1 0 22 0 11 11 0 1 0-22 0M61 170a11 11 0 1 0 22 0 11 11 0 1 0-22 0"/>
    <path fill="#2a1a5e" d="M42.3 166a5.7 5.7 0 1 0 11.4 0 5.7 5.7 0 1 0-11.4 0M68.3 166a5.7 5.7 0 1 0 11.4 0 5.7 5.7 0 1 0-11.4 0"/>
    <path fill="none" stroke="#2a1a5e" stroke-linecap="round" stroke-width="5" d="M50 192c4 8 14 8 18 0"/>
</svg>
