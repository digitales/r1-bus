@extends('layouts.admin')
@section('title', 'X4 Pro preview')
@section('heading', 'Xteink X4 Pro')
@section('tabs')<x-reader-tabs />@endsection

@section('content')
    <livewire:reader-timeline />
@endsection
