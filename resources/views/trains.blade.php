@extends('layouts.admin')
@section('title', 'Train times')

@section('content')
    <livewire:train-journeys />
    <x-station-list />
@endsection
