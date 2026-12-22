<nav aria-label="Xteink X4 Pro" class="mt-4 flex gap-x-6 overflow-x-auto border-b border-neutral-950/10 whitespace-nowrap">
    @foreach (['reader' => 'Timeline', 'reader.layout' => 'School screen', 'reader.preview' => 'Preview', 'reader.setup' => 'Set up'] as $route => $label)
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif
            class="-mb-px border-b-2 border-transparent py-2.5 text-base/6 font-medium text-neutral-600 hover:text-neutral-950 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 aria-[current=page]:border-neutral-950 aria-[current=page]:text-neutral-950 sm:text-sm/6">{{ $label }}</a>
    @endforeach
</nav>
