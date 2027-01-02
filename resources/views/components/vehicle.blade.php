@props(['train' => false, 'number' => null])
{{-- Faces left, towards the stop. --}}
<svg viewBox="0 0 120 62" aria-hidden="true" {{ $attributes }}>
    @if ($train)
        <path fill="#2a5bd7" d="M30 6h86a4 4 0 0 1 4 4v42H4c-4 0-5-5-3-9L14 15c3-6 8-9 16-9Z"/>
        <path fill="#ffc933" d="M1 43h119v9H4c-4 0-5-5-3-9Z"/>
        <path fill="#dff1fb" d="M22 15h12v17H12l6-13c1-3 2-4 4-4ZM44 15h16v14H44zM66 15h16v14H66zM88 15h16v14H88z"/>
        <path fill="#171717" d="M12 52h96v5H12z"/>
    @else
        <path fill="#c4251f" d="M10 2h104a6 6 0 0 1 6 6v46H2V12A10 10 0 0 1 10 2Z"/>
        <path fill="#dff1fb" d="M6 9h14v17H5V12zM26 9h17v12H26zM49 9h17v12H49zM72 9h17v12H72zM95 9h18v12H95z"/>
        <rect width="58" height="21" x="38" y="27" fill="#fff" rx="3"/>
        <text x="67" y="44" fill="#171717" font-size="18" font-weight="700" text-anchor="middle">{{ $number }}</text>
        <circle cx="24" cy="53" r="8.500" fill="#171717"/><circle cx="24" cy="53" r="3.500" fill="#b5b5b5"/><circle cx="102" cy="53" r="8.500" fill="#171717"/><circle cx="102" cy="53" r="3.500" fill="#b5b5b5"/>
        <path fill="#ffc933" d="M2 38h5v6H2z"/>
    @endif
</svg>
