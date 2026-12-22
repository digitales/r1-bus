@extends('layouts.admin')
@section('title', 'R1 preview')
@section('heading', 'Rabbit R1')
@section('tabs')<x-r1-tabs />@endsection

@section('content')
    <livewire:r1-preview />
@endsection
