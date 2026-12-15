@php
  $seo = new \App\Support\Seo(title: 'Propunere de colaborare — '.$f->name.' | Ferestre Partner', indexable: false);
  $done = session('done');
@endphp
@extends('site.layout')
@section('content')
  <section class="section"><div class="container outreach">
    <p class="outreach__meta">Prospectare automată · județul {{ $p->digest?->county ?? $f->county }}</p>
    <h1>{{ $f->name }}</h1>
    <p class="lead">{{ $f->categoryLabel() }} · {{ $f->place() }}</p>

    <dl class="outreach__facts">
      <div><dt>E-mail găsit</dt><dd>{{ $p->to_email }}@if ($f->email_source_url)<br><a href="{{ $f->email_source_url }}" rel="nofollow noopener" target="_blank">pagina unde apare</a>@endif</dd></div>
      @if ($f->phone)<div><dt>Telefon</dt><dd>{{ $f->phone }}</dd></div>@endif
      @if ($f->website)<div><dt>Site</dt><dd><a href="{{ $f->website }}" rel="nofollow noopener" target="_blank">{{ $f->domain ?? $f->website }}</a></dd></div>@endif
    </dl>

    @if ($p->status === 'sent' || $done === 'approved')
      <div class="notice notice--ok" role="status">
        @if ($p->status === 'sent')
          <p><strong>Mesajul a fost trimis</strong> la {{ $p->to_email }} pe {{ $p->sent_at?->format('d.m.Y, H:i') }}. Răspunsul firmei vine pe adresa firmei noastre.</p>
        @else
          <p><strong>Ai aprobat mesajul.</strong> Se trimite în câteva minute la {{ $p->to_email }}{{ $p->send_error ? ' (serverul de e-mail nu a răspuns la prima încercare; se reîncearcă automat)' : '' }}.</p>
        @endif
      </div>
    @elseif ($p->status === 'approved')
      <div class="notice" role="status"><p>Mesajul este aprobat și așteaptă trimiterea{{ $p->send_error ? ': '.$p->send_error : '.' }}</p></div>
    @elseif ($p->status === 'rejected' || $done === 'rejected')
      <div class="notice" role="status"><p><strong>Nu se trimite.</strong> {{ $p->review_note }}</p></div>
    @elseif ($p->status !== 'pending')
      <div class="notice" role="status"><p>Propunerea a fost modificată în panou și nu se mai aprobă de aici. Deschide-o în panou.</p></div>
    @else
      <form method="post" action="{{ request()->fullUrl() }}" class="lead-form outreach__form">
        @csrf
        @if ($p->flags)
          <div class="notice"><p><strong>De verificat înainte de trimitere:</strong></p><ul>@foreach ($p->flags as $flag)<li>{{ $flag }}</li>@endforeach</ul></div>
        @endif
        @if ($placeholders)
          <div class="notice"><p>Completează în text: {{ implode(', ', $placeholders) }}.</p></div>
        @endif
        <div class="form-grid">
          @include('site.forms.field', ['name' => 'to_email', 'label' => 'Se trimite la', 'type' => 'email', 'value' => $p->to_email, 'required' => true, 'class' => 'span-2'])
          @include('site.forms.field', ['name' => 'subject', 'label' => 'Subiect', 'value' => $p->subject, 'required' => true, 'class' => 'span-2'])
          <div @class(['field', 'span-2', 'field--error' => $errors->has('body')])>
            <label for="f-body">Mesaj<span class="req" aria-hidden="true"> *</span></label>
            <textarea id="f-body" name="body" rows="16" required maxlength="5000" aria-describedby="f-body-err">{{ old('body', $p->body) }}</textarea>
            <p class="field__error" id="f-body-err">{{ $errors->first('body') }}</p>
          </div>
        </div>
        <p class="field__hint">Mesajul pleacă de pe adresa firmei, iar răspunsurile vin la {{ \App\Models\Setting::get('company', 'email') }}. Sub mesaj se adaugă o notă scurtă: unde am găsit adresa și un link prin care firma poate cere să nu mai fie contactată.</p>
        <div class="btn-row">
          <button class="btn btn--primary" type="submit" name="decision" value="send">Sunt de acord — trimite</button>
        </div>
      </form>

      <form method="post" action="{{ request()->fullUrl() }}" class="outreach__reject" id="nu">
        @csrf
        <h2>Nu trimit</h2>
        <label class="check-line"><input type="checkbox" name="forget" value="1" checked><span>Nu mai propune această firmă</span></label>
        <div class="btn-row"><button class="btn" type="submit" name="decision" value="reject">Nu trimite</button></div>
      </form>
    @endif
  </div></section>
@endsection
