<!DOCTYPE html>
<html lang="en" class="scroll-smooth antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Where's Your Other Shoe: live bus and train times on a screen by the door</title>
    <meta name="description" content="Live London buses and National Rail trains on a small screen by the door, and the school week when there is nothing to catch.">
    <meta name="theme-color" content="#c9201d">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    @vite('resources/css/app.css')
</head>
<body class="bg-white font-sans text-neutral-950">
    <div class="day isolate overflow-hidden bg-bus text-white">
        <header class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-5 lg:px-8">
            <a href="/" aria-label="Homepage"><x-wordmark /></a>
            <a href="{{ route(auth()->check() ? 'dashboard' : 'login') }}" class="shrink-0 rounded-md px-3 py-2 text-base/6 font-medium ring-1 ring-white/40 hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:text-sm/6">{{ auth()->check() ? 'Dashboard' : 'Sign in' }}</a>
        </header>

        <main class="mx-auto grid max-w-6xl items-center gap-x-16 gap-y-12 px-6 pt-10 pb-16 lg:grid-cols-[7fr_5fr] lg:px-8 lg:pt-14 lg:pb-24">
            <div>
                <h1 class="max-w-[16ch] font-display text-4xl font-semibold tracking-tight text-balance sm:text-6xl">The next bus or train, on a screen by the door</h1>
                <p class="mt-6 max-w-[42ch] text-lg text-pretty text-white/90">Live buses and trains when you are about to leave. The school week when you are not. It knows which to show, so nobody has to ask a phone.</p>

                <fieldset class="mt-12">
                    <legend class="text-base/6 font-medium">Pick a time of day</legend>
                    <div class="mt-4 grid max-w-lg grid-cols-5">
                        @foreach ($day as $index => $moment)
                            <label class="group relative cursor-pointer pt-6 text-base/6 font-medium tabular-nums">
                                <span class="absolute top-2 right-0 left-0 h-0.5 bg-white/40 group-last:right-auto group-last:left-0 group-last:w-0"></span>
                                <input type="radio" name="time" value="{{ $index }}" @checked($index === $startsOn)
                                    class="absolute top-0 left-0 size-4.5 cursor-pointer appearance-none rounded-full border-2 border-white bg-bus checked:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                                <span class="text-white/80 group-has-checked:text-white">{{ $moment['time'] }}</span>
                                <span class="absolute inset-x-0 -top-4 -bottom-3" aria-hidden="true"></span>
                            </label>
                        @endforeach
                    </div>
                    @foreach ($day as $index => $moment)
                        <p class="day-panel mt-4 min-h-12 max-w-[42ch] text-base/6 text-white/90" data-day="{{ $index }}">{{ $moment['caption'] }}</p>
                    @endforeach
                </fieldset>
            </div>

            <x-reader-device class="mx-auto max-w-xs lg:max-w-sm" label="The lock screen reader at the time you picked">
                @foreach ($day as $index => $moment)
                    <div class="day-panel" data-day="{{ $index }}"><x-reader-screen :screen="$moment['screen']" example /></div>
                @endforeach
            </x-reader-device>
        </main>
    </div>

    <section class="py-20 lg:py-28">
        <div class="mx-auto grid max-w-6xl items-center gap-16 px-6 lg:grid-cols-2 lg:px-8">
            <div>
                <h2 class="max-w-[22ch] font-display text-3xl font-semibold tracking-tight text-balance sm:text-4xl">Set the day once</h2>
                <p class="mt-6 max-w-[48ch] text-lg text-pretty text-neutral-600">Drag blocks onto a timeline for the buses and trains you catch, and choose how often the screen checks each one. The gaps fill themselves.</p>
                <p class="mt-4 max-w-[48ch] text-lg text-pretty text-neutral-600">If school finishes early on Friday, the buses home can move earlier with it.</p>
            </div>

            <div class="timeline pointer-events-none relative ml-12 h-[calc(660*var(--minute))] [--minute:0.8px]" role="group" aria-label="An example day on the timeline">
                @foreach (range(420, 1080, 60) as $hour)
                    <div class="absolute inset-x-0 border-t border-neutral-950/5" style="top: calc({{ $hour - 420 }} * var(--minute))" aria-hidden="true">
                        <span class="absolute right-full -translate-y-1/2 pr-3 text-xs/4 text-neutral-600 tabular-nums">{{ sprintf('%02d:00', $hour / 60) }}</span>
                    </div>
                @endforeach
                <ul role="list">
                    @foreach ($timeline as $block)
                        <li class="{{ $block['view'] ? 'timeline-block' : 'timeline-gap' }}" @if ($block['view']) data-view="{{ $block['view'] }}" @endif
                            style="top: calc({{ $block['start'] - 420 }} * var(--minute)); height: calc({{ $block['end'] - $block['start'] }} * var(--minute))">
                            @if ($block['view'])
                                <span class="shrink-0 font-medium tabular-nums">{{ sprintf('%02d:%02d to %02d:%02d', intdiv($block['start'], 60), $block['start'] % 60, intdiv($block['end'], 60), $block['end'] % 60) }}</span>
                            @endif
                            <span class="min-w-0 truncate">{{ $block['label'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    <section class="border-t border-neutral-950/10 py-20 lg:py-28">
        <div class="mx-auto grid max-w-6xl items-center gap-16 px-6 lg:grid-cols-2 lg:px-8">
            <div>
                <h2 class="max-w-[22ch] font-display text-3xl font-semibold tracking-tight text-balance sm:text-4xl">The school email, minus the email</h2>
                <p class="mt-6 max-w-[48ch] text-lg text-pretty text-neutral-600">Forward the weekly email from school. AI picks out the dates, the book and what to bring, and shows you the sentence each one came from. You check it, press approve, and it goes on the screen.</p>
            </div>

            <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3 sm:gap-5" role="img" aria-label="Sentences in a school email become entries on the reader">
                <div class="rounded-xl p-4 text-base/7 text-neutral-500 ring-1 ring-neutral-950/10 sm:p-5">
                    <p class="font-medium text-neutral-950">This week in Reception</p>
                    <p class="mt-3">Dear families, what a busy week! <mark class="bg-bus/12 text-neutral-950">Please send PE kits in on Thursday.</mark></p>
                    <p class="mt-3">A reminder that <mark class="bg-bus/12 text-neutral-950">we finish at 1:45pm on Friday</mark> for staff training.</p>
                    <p class="mt-3">Our book is <mark class="bg-bus/12 text-neutral-950">The Gruffalo</mark>.</p>
                </div>
                <svg viewBox="0 0 24 24" class="size-6 fill-none stroke-bus stroke-2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                <x-reader-device label="The same week on the reader"><x-reader-screen :screen="$week" /></x-reader-device>
            </div>
        </div>

        <dl class="mx-auto mt-16 grid max-w-6xl gap-x-16 gap-y-10 px-6 text-lg text-pretty sm:grid-cols-2 lg:grid-cols-3 lg:px-8">
            <div>
                <dt class="font-medium">Add your own</dt>
                <dd class="mt-2 text-neutral-600">Swimming every Thursday until Easter, or a party on Saturday. Your reminders sit beside the ones from school, and the AI never sees them.</dd>
            </div>
            <div>
                <dt class="font-medium">Term dates, looked up</dt>
                <dd class="mt-2 text-neutral-600">Pick a school in England and it reads the dates from the council's website. You check them before they are saved.</dd>
            </div>
            <div>
                <dt class="font-medium">Look back, look ahead</dt>
                <dd class="mt-2 text-neutral-600">Open the app and press a side button to turn to another day. Every week you approve is kept, so you can settle what the book was in October.</dd>
            </div>
        </dl>
    </section>

    <section class="border-t border-neutral-950/10 py-20 lg:py-28">
        <div class="mx-auto grid max-w-6xl items-center gap-16 px-6 lg:grid-cols-2 lg:px-8">
            <x-r1-device class="mx-auto max-w-sm lg:order-none">
                <div class="border-b border-white/20 px-[calc(10*var(--u))] py-[calc(8*var(--u))]">
                    <div class="flex items-baseline justify-between font-bold"><span class="text-[calc(18*var(--u))]">{{ $bus['subheading'] }}</span><span class="font-normal text-white/70">14s</span></div>
                    <p class="text-white/70">Outward, towards Holborn</p>
                </div>
                <div class="flex-1">
                    @foreach ($bus['buses'] as $item)
                        <div class="flex h-[calc(56*var(--u))] items-center gap-[calc(8*var(--u))] border-b border-white/15 px-[calc(10*var(--u))]">
                            <span class="w-[calc(56*var(--u))] text-[calc(25*var(--u))] font-extrabold text-rabbit">{{ $item['route'] }}</span>
                            <span class="min-w-0 flex-1 truncate">{{ $item['destination'] }}</span>
                            <span class="text-[calc(18*var(--u))] font-bold">{{ $item['minutes'] }} min</span>
                        </div>
                    @endforeach
                </div>
                <p class="border-t border-white/20 px-[calc(10*var(--u))] py-[calc(6*var(--u))] text-white/70">Updated 08:24</p>
            </x-r1-device>

            <div class="max-lg:order-first">
                <h2 class="max-w-[22ch] font-display text-3xl font-semibold tracking-tight text-balance sm:text-4xl">Two screens, one place to manage them</h2>
                <dl class="mt-8 divide-y divide-neutral-950/10 text-lg text-pretty">
                    <div class="pb-6">
                        <dt class="font-medium">Xteink X4 Pro</dt>
                        <dd class="mt-1 max-w-[48ch] text-neutral-600">An e-paper reader that lives on its lock screen. It checks every minute when you have a bus to catch, and sleeps for longer when you do not.</dd>
                    </div>
                    <div class="pt-6">
                        <dt class="font-medium">Rabbit R1</dt>
                        <dd class="mt-1 max-w-[48ch] text-neutral-600">Pocket sized, for buses only, refreshed every 20 seconds. Press the side button to flip between the way out and the way back.</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <section class="border-t border-neutral-950/10 py-20 lg:py-28">
        <div class="mx-auto max-w-6xl px-6 lg:px-8">
            <h2 class="max-w-[24ch] font-display text-3xl font-semibold tracking-tight text-balance sm:text-4xl">Honest when it does not know</h2>
            <dl class="mt-12 grid gap-x-16 gap-y-10 text-lg text-pretty sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="font-medium">Old times come off</dt>
                    <dd class="mt-2 text-neutral-600">A wrong bus time is worse than none. If the connection drops, the buses go and the screen says why.</dd>
                </div>
                <div>
                    <dt class="font-medium">Nothing unchecked</dt>
                    <dd class="mt-2 text-neutral-600">What the AI reads in an email stays off the screen until you approve it. Emails are deleted after {{ config('school.keep_emails_days') }} days.</dd>
                </div>
                <div>
                    <dt class="font-medium">Quiet in the holidays</dt>
                    <dd class="mt-2 text-neutral-600">It knows the term dates. Out of term it tells you when school is back, and leaves it there unless you ask for trains.</dd>
                </div>
            </dl>
        </div>
    </section>

    <footer class="border-t border-neutral-950/10 py-10">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-8 gap-y-4 px-6 text-base/6 text-neutral-600 sm:text-sm/6 lg:px-8">
            <x-wordmark class="text-neutral-950" />
            <p class="max-w-[70ch] text-pretty">Powered by TfL Open Data and National Rail. Weather from <a href="https://api.met.no/" class="underline underline-offset-2 hover:text-neutral-950">MET Norway</a>, <a href="https://creativecommons.org/licenses/by/4.0/" class="underline underline-offset-2 hover:text-neutral-950">CC BY 4.0</a>. Not affiliated with any of them.</p>
        </div>
    </footer>
</body>
</html>
