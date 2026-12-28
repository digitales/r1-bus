@extends('layouts.base')
@section('title', 'Dashboard')

@section('body')
    <div class="isolate mx-auto min-h-dvh max-w-5xl px-4 pb-16 sm:px-6">
        <header class="flex items-center justify-between gap-4 py-4">
            <a href="{{ route('dashboard') }}" aria-label="Your dashboard"><x-wordmark class="[&>svg]:text-bus" /></a>
            <x-button :href="route('admin')" variant="ghost">Change things</x-button>
        </header>

        <main>
            <h1 class="sr-only">Dashboard</h1>
            <div class="grid grid-cols-1 items-start gap-x-14 gap-y-12 pt-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:pt-8">
                <livewire:dashboard-travel />
                <livewire:dashboard-days />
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
