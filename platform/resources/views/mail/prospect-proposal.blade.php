@extends('mail.layout', ['lang' => $en ? 'en' : 'ro'])
@section('body')
  <div style="font-size:15px;line-height:1.65;color:#383e42;">{!! nl2br(e($p->body)) !!}</div>
  <p style="margin:28px 0 0;padding-top:14px;border-top:1px solid #e3e6e8;font-size:12px;line-height:1.6;color:#5d666b;">
    @if ($en)
      You receive this message because {{ $p->to_email }} is published as the contact address of your company{{ $p->prospect?->domain ? ' on '.$p->prospect->domain : '' }}.
      This is a single message; if you do not wish to hear from us again, <a href="{{ $optOut }}" style="color:#5d666b;">let us know here</a> and we will not write again.
    @else
      Primiți acest mesaj pentru că adresa {{ $p->to_email }} este publicată ca adresă de contact a firmei{{ $p->prospect?->domain ? ' pe '.$p->prospect->domain : '' }}.
      Este un mesaj unic. Dacă nu doriți să vă mai scriem, <a href="{{ $optOut }}" style="color:#5d666b;">spuneți-ne aici</a> și nu vă vom mai contacta.
    @endif
  </p>
@endsection
