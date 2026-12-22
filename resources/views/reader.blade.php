@extends('layouts.admin')
@section('title', 'Lock screen reader')

@section('content')
    <livewire:reader-layout />
    <div class="mt-12">
        <livewire:reader-settings />
    </div>
@endsection
