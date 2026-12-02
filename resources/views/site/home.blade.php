@extends('site.layout')
@section('page', 'home')
@push('head')
  <link rel="stylesheet" href="{{ asset('assets/css/home-hero.css') }}?v={{ filemtime(public_path('assets/css/home-hero.css')) }}">
@endpush
@section('content')
@include('site.partials.home-hero')
@foreach ($sections as $s)
  @include('site.sections.'.$s)
@endforeach
@endsection
