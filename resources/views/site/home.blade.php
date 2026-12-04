@extends('site.layout')
@section('page', 'home')
@push('head')
  <link rel="stylesheet" href="{{ asset('assets/css/home-hero.css') }}?v={{ filemtime(public_path('assets/css/home-hero.css')) }}">
@endpush
@section('content')
@include('site.partials.home-hero')
@include('site.sections.photo-enquiry')
@foreach ($sections as $s)
  @include('site.sections.'.$s)
@endforeach
@include('site.partials.notice-popup')
@endsection
