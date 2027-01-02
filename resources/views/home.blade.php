@php
    // Everything here is made up, so a real stop, time or school never appears on a public page.
    $day = [
        ['time' => '07:30', 'heading' => 'What today needs', 'text' => 'PE kit, library book, and whether it is raining. All before the cereal.', 'colour' => 'bg-white'],
        ['time' => '08:24', 'heading' => 'The next bus', 'text' => '38 in 3 minutes, 19 in 7. Live from your stop, and it says so if the route is diverted.', 'colour' => 'bg-shoe'],
        ['time' => '08:45', 'heading' => 'Then the train', 'text' => 'Live National Rail times, once school has been dealt with and it is your turn.', 'colour' => 'bg-blush'],
        ['time' => '11:00', 'heading' => 'The school week', 'text' => 'The book, the sounds, the dates. Read from the school email by AI, and checked by you.', 'colour' => 'bg-white'],
        ['time' => '14:30', 'heading' => 'Buses home', 'text' => 'If school finishes early on Friday, these move earlier with it.', 'colour' => 'bg-shoe'],
        ['time' => '19:30', 'heading' => 'Tomorrow', 'text' => 'A quiet word about the library book, while there is still time to find it.', 'colour' => 'bg-lace'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Where's Your Other Shoe: buses, trains and the school week on one page</title>
    <meta name="description" content="Live London buses and National Rail trains when you need to leave, and the PE kits, library books and early finishes from the school email when you do not.">
    <meta name="theme-color" content="#2a1a5e">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    @vite('resources/css/app.css')
</head>
<body class="isolate overflow-x-clip bg-night font-sans text-white">
    <header class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 pt-5 lg:px-8">
        <a href="/" aria-label="Where's Your Other Shoe, homepage" class="rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-lace"><x-wordmark on-dark class="text-lg sm:text-2xl" /></a>
        <a href="{{ route(auth()->check() ? 'dashboard' : 'login') }}" class="shrink-0 rounded-xl bg-lace px-5 py-3 text-base/6 font-bold text-night hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-lace">{{ auth()->check() ? 'Dashboard' : 'Sign in' }}</a>
    </header>

    <main>
        <div class="mx-auto grid max-w-6xl items-center gap-10 px-6 pt-10 pb-18 md:grid-cols-2 lg:px-8">
            <div>
                <h1 class="font-display text-5xl/none font-extrabold text-balance lg:text-[5.25rem]/none">Mornings have enough loose ends</h1>
                <p class="mt-6 max-w-[34ch] text-xl/8 text-pretty lg:text-[1.375rem]/8">The bus, the PE kit, the early finish, the rain. One page ties them together and shows you the one that matters now.</p>
            </div>
            <x-lace-shoe label="An orange trainer whose loose lace makes a question mark" class="mx-auto w-full max-w-sm origin-bottom motion-safe:animate-sway lg:max-w-md" />
        </div>

        <section class="bg-night-deep pt-20 pb-22">
            <div class="mx-auto max-w-6xl px-6 lg:px-8">
                <h2 class="max-w-[18ch] font-display text-4xl/none font-extrabold text-balance lg:text-[3.5rem]/none">Follow the lace through a school day</h2>
            </div>
            <div class="relative mt-12">
                {{-- Stretched to fit whatever height the cards come to. They cover most of it. --}}
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true" class="absolute inset-0 size-full fill-none stroke-lace">
                    <path stroke-width="18" stroke-linecap="round" vector-effect="non-scaling-stroke" d="M78 1.2C78 6 14 5 14 11C14 19 86 19 86 27C86 36 14 35 14 44C14 53 86 52 86 61C86 70 14 69 14 77C14 86 86 84 86 91C86 96 50 92.5 50 98V102" />
                </svg>
                <ol role="list" class="relative mx-auto flex max-w-6xl flex-col gap-9 px-6 pt-12 pb-18 lg:px-8">
                    @foreach ($day as $stop)
                        <li class="{{ $stop['colour'] }} w-full max-w-[30rem] rounded-[1.75rem] px-7 pt-7 pb-8 text-night even:self-end">
                            <p class="font-display text-4xl/none font-extrabold">{{ $stop['time'] }}</p>
                            <h3 class="mt-3 font-display text-2xl/tight font-extrabold">{{ $stop['heading'] }}</h3>
                            <p class="mt-2 text-lg/7 text-pretty">{{ $stop['text'] }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
            <svg viewBox="0 0 320 190" role="img" aria-label="The lace, tied in a neat bow" class="mx-auto block w-65 fill-none stroke-lace">
                <g stroke-width="22" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M160-10v80M160 78C120 20 30 14 28 62c-2 48 84 50 132 16 48 34 134 32 132-16-2-48-92-42-132 16M156 84c-16 36-40 58-60 76M164 84c16 36 40 58 60 76" />
                </g>
                <circle cx="160" cy="78" r="18" class="fill-lace stroke-none" />
                <path stroke-width="22" class="stroke-white" d="m96 160-12 11M224 160l12 11" />
            </svg>
            <p class="mt-5 text-center font-display text-3xl font-extrabold">Tied. For today.</p>
        </section>

        <section class="bg-shoe py-20 text-night lg:py-23">
            <div class="mx-auto grid max-w-6xl items-center gap-14 px-6 md:grid-cols-2 lg:px-8">
                <div>
                    <h2 class="font-display text-4xl/none font-extrabold text-balance lg:text-[3.5rem]/none">The school email, minus the email</h2>
                    <p class="mt-5 max-w-[44ch] text-xl/8 text-pretty">Forward the weekly email. AI picks out the dates, the book and what to bring, and shows you the sentence each one came from. Nothing appears until you approve it, and emails are deleted after {{ config('school.keep_emails_days') }} days.</p>
                </div>
                <div class="rotate-1 rounded-2xl bg-white p-7 text-lg/8 [&_mark]:rounded [&_mark]:bg-lace/60 [&_mark]:box-decoration-clone [&_mark]:px-1 [&_mark]:py-0.5 [&_mark]:text-night">
                    <p class="font-bold">This week in Reception</p>
                    <p class="mt-3">Dear families, what a busy week! <mark>Please send PE kits in on Thursday.</mark></p>
                    <p class="mt-3">A reminder that <mark>we finish at 1:45pm on Friday</mark> for staff training. Our book is <mark>The Gruffalo</mark>.</p>
                </div>
            </div>
        </section>

        <section class="bg-white py-20 text-night lg:py-23">
            <div class="mx-auto grid max-w-6xl gap-11 px-6 text-lg/8 text-pretty md:grid-cols-3 lg:px-8">
                <div>
                    <h2 class="font-display text-3xl/tight font-extrabold text-balance">Honest when it does not know</h2>
                    <p class="mt-3">A wrong bus time is worse than none. If the connection drops, old times come off and the page says why.</p>
                </div>
                <div>
                    <h2 class="font-display text-3xl/tight font-extrabold text-balance">Any phone, no app</h2>
                    <p class="mt-3">It is a web page. There is an e&#8209;paper screen for the hall as well, for people who like that sort of thing.</p>
                </div>
                <div>
                    <h2 class="font-display text-3xl/tight font-extrabold text-balance">Quiet in the holidays</h2>
                    <p class="mt-3">It knows the term dates. Out of term it tells you when school is back, and leaves it there.</p>
                </div>
            </div>
        </section>
    </main>

    <footer class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-6 px-6 py-9 lg:px-8">
        <x-wordmark on-dark class="text-2xl" />
        <p class="max-w-[60ch] text-base/6 text-pretty">Powered by TfL Open Data and National Rail. Weather from <a href="https://api.met.no/" class="underline underline-offset-2 hover:text-lace">MET Norway</a>, <a href="https://creativecommons.org/licenses/by/4.0/" class="underline underline-offset-2 hover:text-lace">CC BY 4.0</a>. Not affiliated with any of them.</p>
    </footer>
</body>
</html>
