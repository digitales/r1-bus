@extends('layouts.admin')
@section('title', 'X4 Pro timeline')
@section('heading', 'Xteink X4 Pro')
@section('tabs')<x-reader-tabs />@endsection

@section('content')
    <livewire:day-timeline />
@endsection
