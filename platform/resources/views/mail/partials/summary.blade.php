<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:12px 0 4px;">
  @foreach ($rows as [$label, $value])
    <tr>
      <td style="padding:8px 12px 8px 0;border-top:1px solid #dde3e2;color:#5d666b;font-size:13px;vertical-align:top;width:38%;">{{ $label }}</td>
      <td style="padding:8px 0;border-top:1px solid #dde3e2;font-size:14px;vertical-align:top;">{!! nl2br(e($value)) !!}</td>
    </tr>
  @endforeach
</table>
