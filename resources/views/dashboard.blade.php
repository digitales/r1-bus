@use(App\Enums\DashboardTheme)
@extends('layouts.base')
@section('title', 'Dashboard')
@section('theme', $theme->value)
@section('colour', $theme->colour())

@section('body')
    <div class="isolate mx-auto min-h-dvh max-w-5xl px-4 pb-16 sm:px-6 theme-large:max-w-3xl theme-board:max-w-7xl">
        <header class="flex items-center justify-between gap-2 py-4">
            <a href="{{ route('dashboard') }}" aria-label="Your dashboard" class="min-w-0"><x-wordmark :bus="$theme === DashboardTheme::Classic" :on-dark="$theme === DashboardTheme::Lace" /></a>
            <div class="-mr-2.5 flex flex-wrap justify-end sm:gap-x-1">
                <x-button popovertarget="themes" variant="ghost">Style</x-button>
                <x-button :href="route('admin')" variant="ghost">Change things</x-button>
            </div>
        </header>

        <div id="themes" popover aria-labelledby="themes-title" class="m-auto max-h-[90dvh] w-md max-w-[92vw] overflow-y-auto rounded-2xl bg-white p-4 text-neutral-950 shadow-xl ring-1 ring-neutral-950/15 backdrop:bg-black/50">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="themes-title" class="font-display text-xl/7 font-semibold">Pick a style</h2>
                    <p class="text-base/6 text-neutral-600 sm:text-sm/6">It only changes your own dashboard.</p>
                </div>
                <button type="button" popovertarget="themes" popovertargetaction="hide" aria-label="Close" class="cursor-pointer rounded-md p-3 hover:bg-neutral-950/5"><x-icon name="x-mark" /></button>
            </div>
            <form method="POST" action="{{ route('dashboard.theme') }}" class="mt-3 space-y-1">
                @csrf
                @foreach (DashboardTheme::cases() as $option)
                    <button name="theme" value="{{ $option->value }}" aria-pressed="{{ $option === $theme ? 'true' : 'false' }}"
                        class="flex w-full cursor-pointer items-center gap-4 rounded-xl p-2 text-left hover:bg-neutral-950/5 focus-visible:outline-2 focus-visible:outline-blue-600 aria-pressed:bg-neutral-950/10">
                        <x-theme-swatch :theme="$option" class="w-24 shrink-0 rounded-lg ring-1 ring-neutral-950/20" />
                        <span class="min-w-0 flex-1">
                            <span class="block text-base/6 font-semibold">{{ $option->label() }}</span>
                            <span class="block text-base/6 text-pretty text-neutral-600 sm:text-sm/5">{{ $option->hint() }}</span>
                        </span>
                        @if ($option === $theme)
                            <x-icon name="check" />
                        @endif
                    </button>
                @endforeach
            </form>
        </div>

        <main>
            <h1 class="sr-only">Dashboard</h1>
            <div class="grid grid-cols-1 items-start gap-x-14 gap-y-12 pt-4 lg:pt-8 theme-two-columns:lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] theme-cards:gap-x-6">
                <livewire:dashboard-travel :theme="$theme" />
                <livewire:dashboard-days :theme="$theme" />
            </div>
        </main>

        <footer class="mt-14 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-neutral-950/10 pt-4 text-base/6 text-neutral-600 sm:text-sm/6">
            <p class="max-w-[52ch] min-w-0 text-pretty wrap-break-word">Bookmark this page or add it to your home screen. It only opens for {{ auth()->user()->email }}.</p>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-button type="submit" variant="ghost">Sign out</x-button>
            </form>
        </footer>
    </div>
@endsection
