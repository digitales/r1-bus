@extends('layouts.admin')
@section('title', 'Train times')

@section('content')
    <livewire:train-journeys />
    {{-- Out here so 2,600 stations are not sent again with every update. --}}
    <datalist id="stations">
        @foreach (app(\App\Trains\Stations::class)->all() as $station)
            <option value="{{ $station->label() }}"></option>
        @endforeach
    </datalist>
@endsection
