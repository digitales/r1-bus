@use(App\Enums\DashboardTheme)
@props(['theme'])
{{-- A small drawing of a dashboard theme, in its own colours whatever the page's are. --}}
<svg viewBox="0 0 96 64" aria-hidden="true" {{ $attributes }}>
    @switch($theme)
        @case(DashboardTheme::Classic)
            <path fill="#fff" d="M0 0h96v64H0z"/>
            <path fill="#c4251f" d="M8 18h13v8H8zM8 32h13v8H8zM8 46h13v8H8z"/>
            <path fill="#171717" d="M8 8h26v4H8zM46 20h8v4h-8zM46 34h8v4h-8zM46 48h8v4h-8zM64 8h16v4H64z"/>
            <path fill="#b5b5b5" d="M25 21h16v2H25zM25 35h13v2H25zM25 49h15v2H25zM64 20h24v2H64zM64 27h19v2H64zM64 34h22v2H64z"/>
            @break
        @case(DashboardTheme::Lace)
            <path fill="#2a1a5e" d="M0 0h96v64H0z"/>
            <rect width="48" height="26" x="7" y="8" fill="#8cf0c4" rx="6"/><rect width="48" height="20" x="7" y="38" fill="#fff" rx="6"/><rect width="28" height="36" x="61" y="8" fill="#ff7a3d" rx="6"/>
            <path fill="#2a1a5e" d="M13 14h18v4H13zM13 23h10v6H13zM41 24h8v4h-8zM13 46h10v6H13zM41 47h8v4h-8zM66 14h13v4H66zM66 23h18v2H66zM66 29h14v2H66z"/>
            @break
        @case(DashboardTheme::Large)
            <path fill="#fff" d="M0 0h96v64H0z"/>
            <path fill="#c4251f" d="M8 20h24v15H8zM8 41h24v15H8z"/>
            <path fill="#000" d="M8 7h46v7H8zM64 22h24v11H64zM64 43h24v11H64z"/>
            @break
        @case(DashboardTheme::Board)
            <path fill="#0c0c0d" d="M0 0h96v64H0z"/>
            <path fill="#ffc933" d="M8 18h9v5H8zM8 29h9v5H8zM8 40h9v5H8zM36 18h8v5h-8zM36 29h8v5h-8zM36 40h8v5h-8zM52 18h9v5h-9zM52 29h9v5h-9zM80 18h8v5h-8zM80 29h8v5h-8z"/>
            <path fill="#fff" d="M8 8h24v4H8zM52 8h20v4H52zM20 19h12v3H20zM20 30h10v3H20zM20 41h12v3H20zM64 19h12v3H64zM64 30h11v3H64z"/>
            <path fill="#3a3a3d" d="M8 25h36v1H8zM8 36h36v1H8zM52 25h36v1H52zM8 54h80v2H8z"/>
            @break
        @case(DashboardTheme::Picture)
            <path fill="#dff1fb" d="M0 0h96v64H0z"/><circle cx="80" cy="13" r="7" fill="#ffc933"/>
            <path fill="#4b5560" d="M0 46h96v11H0z"/><path stroke="#fff" stroke-dasharray="7 6" stroke-width="1.5" d="M0 51.500h96"/>
            <path fill="#6b7280" d="M12 24h2v23h-2z"/><circle cx="13" cy="21" r="6" fill="#fff" stroke="#c4251f" stroke-width="3"/>
            <rect width="40" height="24" x="36" y="22" fill="#c4251f" rx="4"/><path fill="#dff1fb" d="M40 26h7v8h-7zM50 26h6v8h-6zM59 26h6v8h-6zM68 26h5v8h-5z"/><circle cx="46" cy="46" r="4.500" fill="#171717"/><circle cx="67" cy="46" r="4.500" fill="#171717"/>
            @break
    @endswitch
</svg>
