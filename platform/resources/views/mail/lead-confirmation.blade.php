@extends('mail.layout', ['lang' => $l->locale])
@section('body')
  <p style="margin:0 0 14px;">{{ __('forms.mail.hello', ['name' => \Illuminate\Support\Str::limit((string) $l->name, 60)]) }}</p>
  <p style="margin:0 0 18px;">{{ __($l->type === 'contact' ? 'forms.mail.confirm_contact' : 'forms.mail.confirm_quote') }}</p>
  @if ($l->reference)<p style="margin:0 0 18px;">{{ __('forms.reference') }}: <strong>{{ $l->reference }}</strong></p>@endif
  <p style="margin:0;font-weight:bold;">{{ __('forms.mail.summary') }}</p>
  @include('mail.partials.summary', ['rows' => $l->summary($l->locale, forVisitor: true)])
  <p style="margin:22px 0 0;">{{ __('forms.urgent') }} <a href="tel:{{ preg_replace('/[^0-9+]/', '', \App\Models\Setting::get('company', 'phone')) }}" style="color:#c4161c;font-weight:bold;">{{ \App\Models\Setting::get('company', 'phone') }}</a></p>
  <p style="margin:18px 0 0;">{{ __('forms.mail.signature') }}</p>
  <p style="margin:22px 0 0;font-size:12px;color:#5d666b;">{{ __('forms.mail.no_reply') }}</p>
@endsection
