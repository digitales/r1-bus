@props(['for'])
@error($for)
    <p id="{{ $for }}-error" role="alert" {{ $attributes->class('mt-1 text-base/6 text-red-700 sm:text-sm/6') }}>{{ $message }}</p>
@enderror
