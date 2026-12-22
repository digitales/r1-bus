@php
    $waiting = collect(app(\App\School\SchoolStore::class)->emails())->whereIn('status', ['review', 'failed'])->count();
    $links = [
        ['admin', 'Overview', 'home', null],
        ['emails', 'School emails', 'inbox', $waiting ?: null],
        ['reader', 'Lock screen reader', 'book-open', null],
        ['reader.preview', 'Preview the reader', 'tv', null],
        ['trains', 'Train times', 'ticket', null],
        ['r1.stops', 'Rabbit R1', 'device-phone-mobile', null],
    ];
@endphp
<nav aria-label="Admin" class="flex h-full flex-col justify-between gap-8">
    <ul role="list" class="space-y-1">
        @foreach ($links as [$route, $label, $icon, $count])
            <li>
                <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif
                    class="flex items-center gap-3 rounded-md px-3 py-2.5 text-base/6 font-medium text-neutral-600 hover:bg-neutral-950/5 hover:text-neutral-950 focus-visible:outline-2 focus-visible:outline-blue-600 aria-[current=page]:bg-neutral-950/5 aria-[current=page]:text-neutral-950 sm:py-2 sm:text-sm/6">
                    <x-icon :name="$icon" />
                    <span class="flex-1">{{ $label }}</span>
                    @if ($count)
                        <span class="rounded-full bg-amber-100 px-2 text-amber-900 tabular-nums">{{ $count }}<span class="sr-only"> waiting</span></span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
    <div class="space-y-1">
        <a href="{{ route('home') }}" class="flex rounded-md px-3 py-2.5 text-base/6 text-neutral-600 hover:bg-neutral-950/5 hover:text-neutral-950 sm:py-2 sm:text-sm/6">View home page</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full cursor-pointer items-center gap-3 rounded-md px-3 py-2.5 text-base/6 text-neutral-600 hover:bg-neutral-950/5 hover:text-neutral-950 sm:py-2 sm:text-sm/6">Sign out</button>
        </form>
    </div>
</nav>
