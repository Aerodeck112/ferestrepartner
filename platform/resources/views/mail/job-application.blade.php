@extends('mail.layout', ['lang' => 'ro'])
@section('body')
  <h1 style="margin:0 0 6px;font-size:22px;line-height:1.25;color:#383e42;">Candidatură nouă</h1>
  <p style="margin:0 0 16px;color:#5d666b;">{{ $a->position }}</p>
  <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:15px;line-height:1.6;">
    <tr><td style="padding:2px 16px 2px 0;color:#5d666b;">Nume</td><td><strong>{{ $a->name }}</strong></td></tr>
    <tr><td style="padding:2px 16px 2px 0;color:#5d666b;">Telefon</td><td><a href="tel:{{ preg_replace('/[^+0-9]/', '', $a->phone) }}" style="color:#c4161c;">{{ $a->phone }}</a></td></tr>
    @if ($a->email)<tr><td style="padding:2px 16px 2px 0;color:#5d666b;">E-mail</td><td>{{ $a->email }}</td></tr>@endif
    @if ($a->city)<tr><td style="padding:2px 16px 2px 0;color:#5d666b;">Localitate</td><td>{{ $a->city }}</td></tr>@endif
    <tr><td style="padding:2px 16px 2px 0;color:#5d666b;">Experiență</td><td>{{ \App\Models\JobApplication::EXPERIENCE[$a->experience] ?? $a->experience }}</td></tr>
    <tr><td style="padding:2px 16px 2px 0;color:#5d666b;">CV</td><td>{{ $a->cv_path ? 'atașat (în panou)' : 'nu' }}</td></tr>
  </table>
  @if ($a->message)<p style="margin:16px 0 0;padding:12px 14px;background:#ffffff;border:1px solid #dde3e2;">{!! nl2br(e($a->message)) !!}</p>@endif
  <p style="margin:24px 0 0;"><a href="{{ $url }}" style="display:inline-block;background:#c4161c;color:#ffffff;text-decoration:none;padding:12px 20px;font-weight:bold;">Deschide în panou</a></p>
@endsection
