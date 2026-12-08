<!DOCTYPE html>
<html lang="{{ $lang ?? 'ro' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Ferestre Partner</title></head>
<body style="margin:0;padding:0;background:#eef2f1;font-family:Arial,Helvetica,sans-serif;color:#383e42;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f1;padding:24px 12px;">
    <tr><td align="center">
      <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fbfbfa;border-top:4px solid #c4161c;">
        <tr><td style="padding:24px 28px;border-bottom:1px solid #dde3e2;">
          <img src="{{ asset('images/logo-ferestre-partner.png') }}" width="150" alt="Ferestre Partner" style="display:block;border:0;">
        </td></tr>
        <tr><td style="padding:28px;font-size:15px;line-height:1.6;">
          @yield('body')
        </td></tr>
        <tr><td style="padding:18px 28px;background:#383e42;color:#c9cfd2;font-size:12px;line-height:1.6;">
          {{ \App\Models\Setting::get('company', 'legal_name') }} · {{ \App\Models\Setting::get('company', 'street') }}, {{ \App\Models\Setting::get('company', 'city') }}<br>
          {{ \App\Models\Setting::get('company', 'phone') }} · {{ \App\Models\Setting::get('company', 'email') }}
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
