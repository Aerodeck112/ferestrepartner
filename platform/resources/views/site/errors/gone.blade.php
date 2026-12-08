@php
  $seo = new \App\Support\Seo(title: __('site.gone_title').' | Ferestre Partner', indexable: false);
@endphp
@extends('site.layout')
@section('content')
  <section class="section"><div class="container">
    <h1>{{ __('site.gone_title') }}</h1>
    <p class="lead">{{ __('site.gone_text') }}</p>
    <div class="btn-row"><a class="btn" href="{{ \App\Support\Locales::url('') }}">{{ __('site.go_home') }}</a>@isset($sysPages['portfolio'])<a class="btn" href="{{ $sysPages['portfolio']['url'] }}">{{ __('site.portfolio') }}</a>@endisset</div>
  </div></section>
@endsection
