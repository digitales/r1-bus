{{-- The Rabbit R1: orange, with the screen on the left, and the camera and scroll wheel on the right. --}}
<div {{ $attributes->class('r1') }}>
    <div class="r1-body">
        <div class="r1-screen">{{ $slot }}</div>
        <div class="absolute top-[calc(56*var(--u))] right-[calc(30*var(--u))] size-[calc(52*var(--u))] rounded-full bg-black/80 ring-[calc(8*var(--u))] ring-black/10"></div>
        <div class="absolute right-[calc(18*var(--u))] bottom-[calc(70*var(--u))] flex h-[calc(150*var(--u))] w-[calc(58*var(--u))] flex-col justify-evenly rounded-[calc(16*var(--u))] bg-black/15 px-[calc(10*var(--u))]">
            @for ($ridge = 0; $ridge < 9; $ridge++)
                <div class="h-[calc(5*var(--u))] rounded-full bg-black/40"></div>
            @endfor
        </div>
    </div>
</div>
