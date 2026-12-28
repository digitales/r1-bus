@extends('layouts.base')
@section('title', 'Join')

@section('body')
    <main class="isolate flex min-h-dvh flex-col items-center px-6 py-[18vh]">
        <div class="w-full max-w-xs">
            <x-wordmark class="[&>svg]:text-bus" />
            @if ($person === null)
                <h1 class="mt-8 font-display text-2xl font-semibold tracking-tight">This invitation has ended</h1>
                <p class="mt-3 text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Each one works once, for {{ App\Accounts\People::INVITE_DAYS }} days. Ask whoever sent it for a new one. If you have already picked a password, sign in with it.</p>
                <x-button :href="route('login')" size="md" class="mt-6 w-full">Sign in</x-button>
            @else
                <h1 class="mt-8 font-display text-2xl font-semibold tracking-tight">Pick a password</h1>
                <p class="mt-3 text-base/6 wrap-break-word text-neutral-600 sm:text-sm/6">You will sign in as {{ $person['email'] }}.</p>
                <form method="POST" action="{{ route('join.store', ['token' => $token]) }}" class="mt-6 space-y-5">
                    @csrf
                    <input type="hidden" name="username" value="{{ $person['email'] }}" autocomplete="username">
                    <div>
                        <label for="password" class="text-base/6 font-medium sm:text-sm/6">Password</label>
                        <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required autofocus aria-describedby="password-hint" class="control mt-1">
                        <p id="password-hint" class="mt-1 text-base/6 text-neutral-600 sm:text-sm/6">At least 12 characters.</p>
                    </div>
                    <div>
                        <label for="password_confirmation" class="text-base/6 font-medium sm:text-sm/6">The same again</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="control mt-1">
                    </div>
                    @error('password')
                        <x-banner kind="error">{{ $message }}</x-banner>
                    @enderror
                    <x-button type="submit" variant="primary" size="md" class="w-full">Save and sign in</x-button>
                </form>
            @endif
        </div>
    </main>
@endsection
