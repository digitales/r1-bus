@props(['name'])
{{-- Drawings for the picture dashboard, for the words next to them. See App\Support\Pictogram. --}}
<svg viewBox="0 0 48 48" aria-hidden="true" {{ $attributes->class('shrink-0') }}>
    @switch($name)
        @case('swim')
            <circle cx="33" cy="17" r="6" fill="#f2b48a"/><path fill="#c4251f" d="M27 16a6 6 0 0 1 12 0Z"/><path fill="none" stroke="#f2b48a" stroke-linecap="round" stroke-width="5" d="m12 27 9-11 8 9"/><path fill="none" stroke="#2a8fd7" stroke-linecap="round" stroke-width="4" d="M4 32c4-4 8-4 12 0s8 4 12 0 8-4 12 0c2 2 3 2 4 2M4 41c4-4 8-4 12 0s8 4 12 0 8-4 12 0c2 2 3 2 4 2"/>
            @break
        @case('kit')
            <path fill="#ff7a3d" d="M6 15h13c2 8 8 11 16 12 6 1 8 4 8 9H6Z"/><path fill="#fff" stroke="#4b5560" stroke-width="1.500" d="M5 35h38a3 3 0 0 1 0 6H5a3 3 0 0 1 0-6Z"/><path stroke="#fff" stroke-linecap="round" stroke-width="2.500" d="m18 24 5-3M23 28l4-4"/>
            @break
        @case('book')
            <path fill="#2a5bd7" d="M4 11h40v29H4z"/><path fill="#fff" d="M7 9c6-2 12-1 17 2v27c-5-3-11-4-17-2ZM41 9c-6-2-12-1-17 2v27c5-3 11-4 17-2Z"/><path stroke="#9aa5b1" stroke-width="2" d="M11 16c3-.5 6 0 9 1M11 22c3-.5 6 0 9 1M11 28c3-.5 6 0 9 1M37 16c-3-.5-6 0-9 1M37 22c-3-.5-6 0-9 1M37 28c-3-.5-6 0-9 1M24 11v27"/>
            @break
        @case('trip')
            <path fill="#1f9d6b" d="M8 12h32a5 5 0 0 1 5 5v20H3V17a5 5 0 0 1 5-5Z"/><path fill="#dff1fb" d="M7 17h8v9H7zM18 17h8v9h-8zM29 17h12v9H29z"/><circle cx="13" cy="37" r="5" fill="#171717"/><circle cx="35" cy="37" r="5" fill="#171717"/>
            @break
        @case('music')
            <path fill="none" stroke="#7a3fc4" stroke-width="4" d="M18 36V12l20-4v24"/><path fill="#7a3fc4" d="M16 10 40 5v8l-24 5Z"/><ellipse cx="13" cy="36" fill="#7a3fc4" rx="7" ry="5.500"/><ellipse cx="33" cy="32" fill="#7a3fc4" rx="7" ry="5.500"/>
            @break
        @case('food')
            <path fill="#d9342b" d="M24 15c-5-4-17-3-17 10 0 10 7 18 12 18 2 0 3-1 5-1s3 1 5 1c5 0 12-8 12-18 0-13-12-14-17-10Z"/><path fill="none" stroke="#6b4226" stroke-linecap="round" stroke-width="3" d="M24 15c0-4 1-7 3-9"/><path fill="#1f9d6b" d="M27 11c2-5 6-6 11-6-1 5-5 7-11 6Z"/>
            @break
        @case('party')
            <path fill="none" stroke="#4b5560" stroke-width="1.500" d="M16 26c0 8 6 8 7 18M33 30c0 6-7 6-8 14"/><ellipse cx="16" cy="15" fill="#e0439a" rx="10" ry="12"/><ellipse cx="33" cy="19" fill="#ffc933" rx="9" ry="11"/>
            @break
        @case('health')
            <rect width="38" height="30" x="5" y="13" fill="#fff" stroke="#c4251f" stroke-width="3" rx="5"/><path fill="none" stroke="#c4251f" stroke-width="3" d="M17 12V7h14v5"/><path fill="#c4251f" d="M21 19h6v6h6v6h-6v6h-6v-6h-6v-6h6Z"/>
            @break
        @case('alert')
            <path fill="#ffc933" stroke="#171717" stroke-linejoin="round" stroke-width="3" d="M24 6 45 42H3Z"/><path stroke="#171717" stroke-linecap="round" stroke-width="4" d="M24 19v10M24 35.500v.5"/>
            @break
        @case('Rain')
        @case('Snow')
            <path fill="#8b98a7" d="M13 28a9 9 0 0 1 1-18 12 12 0 0 1 22 3 8 8 0 0 1-1 15Z"/>
            @if ($name === 'Rain')
                <path stroke="#2a8fd7" stroke-linecap="round" stroke-width="4" d="m15 34-3 7M25 34l-3 7M35 34l-3 7"/>
            @else
                <path fill="#fff" stroke="#2a8fd7" stroke-width="2" d="M10 38a3 3 0 1 0 6 0 3 3 0 1 0-6 0M21 41a3 3 0 1 0 6 0 3 3 0 1 0-6 0M32 37a3 3 0 1 0 6 0 3 3 0 1 0-6 0"/>
            @endif
            @break
        @case('Cold')
            <circle cx="24" cy="8" r="5" fill="#fff" stroke="#2a5bd7" stroke-width="2"/><path fill="#2a5bd7" d="M8 32a16 19 0 0 1 32 0Z"/><rect width="38" height="10" x="5" y="31" fill="#fff" stroke="#2a5bd7" stroke-width="2.500" rx="5"/>
            @break
        @case('Hot')
        @case('Dry')
            <circle cx="24" cy="24" r="10" fill="#ffb81c"/><path stroke="#ffb81c" stroke-linecap="round" stroke-width="4" d="M24 4v4M24 40v4M4 24h4M40 24h4M10 10l3 3M35 35l3 3M38 10l-3 3M13 35l-3 3"/>
            @if ($name === 'Dry')
                <path fill="#fff" stroke="#8b98a7" stroke-width="2" d="M18 42a7 7 0 0 1 0-14 9 9 0 0 1 17 2 6 6 0 0 1 0 12Z"/>
            @endif
            @break
        @default
            <path fill="#ffb81c" d="M24 6c-8 0-12 6-12 14 0 9-3 11-5 15h34c-2-4-5-6-5-15 0-8-4-14-12-14Z"/><path fill="#8a5a00" d="M18 37a6 6 0 0 0 12 0ZM22 3h4v5h-4z"/>
    @endswitch
</svg>
