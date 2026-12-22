@extends('layouts.base')
@section('title', 'Sign in')

@section('body')
    <main class="isolate flex min-h-dvh flex-col items-center px-6 py-[18vh]">
        <div class="w-full max-w-xs">
            <a href="{{ route('home') }}" aria-label="Homepage"><x-wordmark class="[&>svg]:text-bus" /></a>
            <h1 class="mt-8 font-display text-2xl font-semibold tracking-tight">Sign in</h1>
            <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5">
                @csrf
                <div>
                    <label for="email" class="text-base/6 font-medium sm:text-sm/6">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus class="control mt-1">
                </div>
                <div>
                    <label for="password" class="text-base/6 font-medium sm:text-sm/6">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required class="control mt-1">
                </div>
                @error('email')
                    <x-banner kind="error">{{ $message }}</x-banner>
                @enderror
                <x-button type="submit" variant="primary" size="md" class="w-full">Sign in</x-button>
            </form>
        </div>
    </main>
@endsection
