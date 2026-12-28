@php
    $waiting = collect(app(\App\School\SchoolStore::class)->emails())->whereIn('status', ['review', 'failed'])->count();
    $devices = app(\App\Services\Devices::class);
    $groups = [
        '' => [
            ['admin', 'Overview', 'home', null],
            ['reminders', 'Reminders', 'bell', null],
            ['people', 'People', 'users', null],
        ],
        'School' => [
            ['emails', 'School emails', 'inbox', $waiting ?: null],
            ['weeks', 'School weeks', 'clipboard-document', null],
            ['school', 'School and term dates', 'calendar', null],
        ],
        'Times' => [
            ['day', 'Your day', 'sun', null],
            ['buses', 'Bus times', 'clock', null],
            ['trains', 'Train times', 'ticket', null],
        ],
        'Devices' => [
            ...($devices->has(\App\Enums\Device::Reader) ? [['reader', 'Xteink X4 Pro', 'book-open', null]] : []),
            ...($devices->has(\App\Enums\Device::R1) ? [['r1', 'Rabbit R1', 'device-phone-mobile', null]] : []),
            ['devices', $devices->all() === [] ? 'Add a device' : 'Your devices', 'plus', null],
        ],
    ];
@endphp
<nav aria-label="Admin" class="flex h-full flex-col justify-between gap-8">
    <div class="space-y-6">
        @foreach ($groups as $group => $links)
            {{-- The menu is on the page twice, for wide and narrow screens. --}}
            @php($id = Str::random(8))
            <div>
                @if ($group)
                    <p id="{{ $id }}" class="px-3 pb-1 text-base/6 text-neutral-500 sm:text-sm/6">{{ $group }}</p>
                @endif
                <ul role="list" class="space-y-1" @if ($group) aria-labelledby="{{ $id }}" @endif>
                    @foreach ($links as [$route, $label, $icon, $count])
                        <li>
                            <a href="{{ route($route) }}" @if (request()->routeIs($route, $route.'.*')) aria-current="page" @endif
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
            </div>
        @endforeach
    </div>
    <div class="space-y-1">
        <a href="{{ route('dashboard') }}" class="flex items-center rounded-md px-3 py-2.5 text-base/6 text-neutral-600 hover:bg-neutral-950/5 hover:text-neutral-950 sm:py-2 sm:text-sm/6">Your dashboard</a>
        <a href="{{ route('home') }}" class="flex rounded-md px-3 py-2.5 text-base/6 text-neutral-600 hover:bg-neutral-950/5 hover:text-neutral-950 sm:py-2 sm:text-sm/6">View home page</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full cursor-pointer items-center gap-3 rounded-md px-3 py-2.5 text-base/6 text-neutral-600 hover:bg-neutral-950/5 hover:text-neutral-950 sm:py-2 sm:text-sm/6">Sign out</button>
        </form>
    </div>
</nav>
