@extends('mail.layout', ['lang' => 'ro'])
@section('body')
  <h1 style="margin:0 0 8px;font-size:22px;line-height:1.25;color:#383e42;">Firme sugerate — județul {{ $d->county }}</h1>
  <p style="margin:0 0 16px;color:#5d666b;font-size:14px;">
    Căutare din {{ $d->created_at->format('d.m.Y') }}: {{ $d->added }} firme noi găsite în Google ({{ $d->requests }} {{ $d->requests === 1 ? 'cerere' : 'cereri' }}),
    {{ $d->sites_checked }} site-uri citite, {{ $d->emails_found }} adrese de e-mail găsite.
  </p>
  @if ($d->error)
    <p style="margin:0 0 16px;padding:10px 12px;background:#fff4e5;border-left:3px solid #c77700;font-size:14px;">{{ $d->error }}</p>
  @endif

  @forelse ($items as $i => $it)
    @php($p = $it['p']) @php($f = $p->prospect)
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 24px;border:1px solid #dde3e2;background:#ffffff;">
      <tr><td style="padding:16px 18px;border-bottom:1px solid #e3e6e8;">
        <div style="font-size:17px;font-weight:bold;color:#383e42;">{{ $i + 1 }}. {{ $f->name }}</div>
        <div style="font-size:13px;color:#5d666b;margin-top:4px;">{{ $f->categoryLabel() }} · {{ $f->place() }}@if ($f->relevance) · relevanță {{ mb_strtolower(\App\Support\Prospecting::RELEVANCE[$f->relevance] ?? $f->relevance) }}@endif</div>
        <div style="font-size:14px;margin-top:8px;line-height:1.6;">
          E-mail: <strong>{{ $p->to_email }}</strong>@if ($f->email_source_url) <span style="color:#5d666b;font-size:12px;">(găsit pe <a href="{{ $f->email_source_url }}" style="color:#5d666b;">{{ \Illuminate\Support\Str::limit($f->email_source_url, 60) }}</a>)</span>@endif<br>
          @if ($f->phone)Telefon: {{ $f->phone }}<br>@endif
          @if ($f->website)Site: <a href="{{ $f->website }}" style="color:#c4161c;">{{ $f->domain ?? $f->website }}</a>@endif
        </div>
      </td></tr>
      <tr><td style="padding:16px 18px;font-size:14px;line-height:1.6;background:#fbfbfa;">
        <div style="font-size:12px;color:#5d666b;margin-bottom:6px;">Mesajul propus{{ $p->ai_assisted ? ' (scris cu asistentul AI)' : '' }}:</div>
        <div style="font-weight:bold;margin-bottom:8px;">{{ $p->subject }}</div>
        <div>{!! nl2br(e($p->body)) !!}</div>
        @if ($p->flags)
          <div style="margin-top:12px;padding:8px 10px;background:#fff4e5;border-left:3px solid #c77700;font-size:13px;">
            De verificat înainte de trimitere:<br>@foreach ($p->flags as $flag)· {{ $flag }}<br>@endforeach
          </div>
        @endif
      </td></tr>
      <tr><td style="padding:14px 18px;">
        <a href="{{ $it['review'] }}" style="display:inline-block;background:#c4161c;color:#ffffff;text-decoration:none;padding:11px 18px;font-weight:bold;font-size:14px;">Sunt de acord — trimite</a>
        <a href="{{ $it['review'] }}#nu" style="display:inline-block;margin-left:8px;color:#383e42;text-decoration:underline;padding:11px 6px;font-size:14px;">Nu trimite</a>
        <a href="{{ $it['panel'] }}" style="display:inline-block;margin-left:4px;color:#5d666b;text-decoration:underline;padding:11px 6px;font-size:13px;">Vezi în panou</a>
      </td></tr>
    </table>
  @empty
    <p style="margin:0 0 16px;">De data aceasta nu am găsit firme noi cu adresă de e-mail publicată pe site-ul lor în județul {{ $d->county }}.
      Următoarea căutare va fi în alt județ.</p>
  @endforelse

  <p style="margin:8px 0 0;font-size:12px;color:#5d666b;line-height:1.6;">
    Butonul deschide o pagină în care poți citi și modifica mesajul înainte de trimitere. Nimic nu pleacă spre firmă fără confirmarea ta.
    Linkurile sunt valabile {{ \App\Mail\ProspectDigestMail::LINK_DAYS }} zile. Fiecare mesaj trimis conține un link prin care firma poate cere să nu mai fie contactată.
    Setările (județe, frecvență, destinatari) sunt în panou, la Prospectare B2B › Prospectare automată.
  </p>
@endsection
