@extends('mail.layout', ['lang' => 'ro'])
@section('body')
  <p style="margin:0 0 6px;font-size:13px;color:#5d666b;">{{ match ($l->type) { 'quote' => 'Cerere de ofertă', 'configurator' => 'Proiect din configurator', default => 'Mesaj din formularul de contact' } }} · {{ $l->reference }} · {{ $l->created_at->timezone('Europe/Bucharest')->format('d.m.Y H:i') }} · limba {{ strtoupper($l->locale) }}</p>
  <h1 style="margin:0 0 16px;font-size:22px;line-height:1.25;color:#383e42;">{{ $l->name }}@if ($l->city), {{ $l->city }}@endif</h1>
  @include('mail.partials.summary', ['rows' => $l->summary('ro')])
  @if ($l->files->count())
    <p style="margin:16px 0 0;font-size:13px;color:#5d666b;">Fișierele atașate ({{ $l->files->count() }}) se descarcă din panoul de administrare.</p>
  @endif
  <p style="margin:24px 0 0;">
    <a href="{{ url('/admin/leads/'.$l->id) }}" style="display:inline-block;background:#c4161c;color:#ffffff;text-decoration:none;padding:12px 20px;font-weight:bold;">Deschide solicitarea în CRM</a>
  </p>
  <p style="margin:16px 0 0;font-size:13px;color:#5d666b;">Răspunde direct la acest e-mail pentru a-i scrie clientului.</p>
@endsection
