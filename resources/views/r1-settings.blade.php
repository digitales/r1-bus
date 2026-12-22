@extends('layouts.admin')
@section('title', 'Rabbit R1')
@section('tabs')<x-r1-tabs />@endsection

@section('content')
    <livewire:r1-settings />
@endsection
