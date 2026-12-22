@extends('layouts.base')

@section('body')
    <div class="isolate min-h-dvh lg:grid lg:grid-cols-[--spacing(64)_1fr]">
        <aside class="sticky top-0 flex h-dvh flex-col gap-8 border-r border-neutral-950/10 px-4 py-6 max-lg:hidden">
            <a href="{{ route('admin') }}" aria-label="Admin overview" class="px-3"><x-wordmark class="[&>svg]:text-bus" /></a>
            <div class="flex-1"><x-admin-nav /></div>
        </aside>

        <header class="flex items-center justify-between border-b border-neutral-950/10 px-4 py-3 sm:px-6 lg:hidden">
            <a href="{{ route('admin') }}" aria-label="Admin overview"><x-wordmark class="[&>svg]:text-bus" /></a>
            <button type="button" popovertarget="menu" aria-label="Menu" class="relative cursor-pointer rounded-md p-3 hover:bg-neutral-950/5"><x-icon name="bars-3" /></button>
            <div id="menu" popover class="m-0 ml-auto h-dvh max-h-none w-72 max-w-[85vw] bg-white p-4 shadow-xl ring-1 ring-black/10 backdrop:bg-neutral-950/30">
                <div class="flex h-full flex-col gap-4">
                    <button type="button" popovertarget="menu" popovertargetaction="hide" aria-label="Close menu" class="cursor-pointer self-end rounded-md p-3 hover:bg-neutral-950/5"><x-icon name="x-mark" /></button>
                    <div class="flex-1"><x-admin-nav /></div>
                </div>
            </div>
        </header>

        <main class="min-w-0 px-4 py-8 sm:px-6 lg:px-12 lg:py-10">
            <div class="mx-auto max-w-4xl">
                <h1 class="font-display text-2xl font-semibold tracking-tight">@yield('heading', View::yieldContent('title'))</h1>
                @yield('tabs')
                <div class="mt-8">@yield('content')</div>
            </div>
        </main>
    </div>
@endsection
