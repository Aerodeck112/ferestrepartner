@php
  $seo = new \App\Support\Seo(title: 'Fără alte mesaje | Ferestre Partner', indexable: false);
@endphp
@extends('site.layout')
@section('content')
  <section class="section"><div class="container outreach">
    @if ($done)
      <h1>Nu vă vom mai scrie</h1>
      <p class="lead">Am notat cererea. Adresa {{ $email }} nu va mai primi mesaje de colaborare de la Ferestre Partner.</p>
      <p lang="en">We have noted your request: {{ $email }} will not receive further messages from us.</p>
    @else
      <h1>Nu doriți alte mesaje de la noi?</h1>
      <p class="lead">Confirmați mai jos și adresa {{ $email }} nu va mai primi mesaje de colaborare de la Ferestre Partner.</p>
      <p lang="en">Confirm below and {{ $email }} will not receive further messages from us.</p>
      <form method="post" action="{{ request()->fullUrl() }}">
        @csrf
        <div class="btn-row"><button class="btn btn--primary" type="submit">Da, nu mai doresc mesaje</button></div>
      </form>
    @endif
  </div></section>
@endsection
