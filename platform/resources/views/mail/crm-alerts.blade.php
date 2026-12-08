@extends('mail.layout', ['lang' => 'ro'])
@section('body')
  <h1 style="margin:0 0 16px;font-size:22px;line-height:1.25;color:#383e42;">Bună, {{ \Illuminate\Support\Str::before($u->name, ' ') }}</h1>
  @foreach ([
    'tasks' => 'Sarcini și programări la termen',
    'uncontacted' => 'Solicitări încă necontactate',
    'offers' => 'Oferte transmise fără răspuns',
  ] as $key => $title)
    @if (! empty($g[$key]))
      <h2 style="margin:20px 0 8px;font-size:16px;color:#383e42;">{{ $title }} ({{ count($g[$key]) }})</h2>
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;">
        @foreach ($g[$key] as $row)
          <tr>
            <td style="padding:8px 0;border-top:1px solid #e3e6e8;">
              <a href="{{ $row['url'] }}" style="color:#c4161c;font-weight:bold;text-decoration:none;">{{ $row['title'] }}</a><br>
              <span style="color:#5d666b;font-size:13px;">{{ $row['meta'] }}</span>
            </td>
          </tr>
        @endforeach
      </table>
    @endif
  @endforeach
  <p style="margin:24px 0 0;">
    <a href="{{ url('/admin') }}" style="display:inline-block;background:#c4161c;color:#ffffff;text-decoration:none;padding:12px 20px;font-weight:bold;">Deschide CRM-ul</a>
  </p>
  <p style="margin:16px 0 0;font-size:12px;color:#5d666b;">Pragurile alertelor se schimbă din Setări › Firmă › Solicitări.</p>
@endsection
