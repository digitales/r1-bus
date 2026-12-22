@extends('layouts.admin')

@section('content')
    <div class="bar">
        <h1>Lock screen reader</h1>
        <a href="{{ route('admin') }}">Bus times</a>
    </div>
    <livewire:school-emails />
    <livewire:reader-settings />
@endsection
