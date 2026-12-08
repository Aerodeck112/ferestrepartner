@php $seo = new \App\Support\Seo(title: __('site.not_found_title').' | Ferestre Partner', indexable: false); @endphp
@extends('site.layout')
@section('content')
  <section class="section"><div class="container">
    <h1>{{ __('site.not_found_title') }}</h1>
    <p class="lead">{{ __('site.not_found_text') }}</p>
    <a class="btn" href="{{ \App\Support\Locales::url('') }}">{{ __('site.go_home') }}</a>
  </div></section>
@endsection
