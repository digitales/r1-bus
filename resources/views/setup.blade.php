@extends('layouts.base')
@section('title', 'Set up')

@section('body')
    <div class="isolate mx-auto min-h-dvh max-w-xl px-4 pb-16 sm:px-6">
        <header class="flex items-center justify-between gap-4 py-4">
            <a href="{{ route('dashboard') }}" aria-label="Your dashboard"><x-wordmark class="[&>svg]:text-bus" /></a>
            <x-button :href="route('dashboard')" variant="ghost">Do this later</x-button>
        </header>
        <main class="pt-4">
            <livewire:setup />
        </main>
    </div>
    <x-station-list />
@endsection
