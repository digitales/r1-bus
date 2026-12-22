@props(['kind' => 'notice'])
@php($bad = $kind === 'error')
<div role="{{ $bad ? 'alert' : 'status' }}" {{ $attributes->class(['flex gap-2 rounded-lg px-3 py-2.5 text-base/6 sm:text-sm/6', 'bg-red-50 text-red-800' => $bad, 'bg-green-50 text-green-800' => ! $bad]) }}>
    <x-icon :name="$bad ? 'exclamation-triangle' : 'check'" class="h-lh" />
    <div class="min-w-0">{{ $slot }}</div>
</div>
