<div class="fp-server">
  <p class="fp-server__note">Acum e-mailurile pleacă prin
    @if (in_array($cur['mailer'], ['log', 'array'], true))
      <strong>nicăieri</strong>: se scriu doar în jurnal (lipsesc datele SMTP). Completează formularul de mai jos.
    @else
      <strong>{{ $cur['host'] ?: $cur['mailer'] }}{{ $cur['port'] ? ':'.$cur['port'] : '' }}</strong>, cu expeditorul <strong>{{ $cur['from'] }}</strong>
      (date luate din {{ $cur['source'] === 'panou' ? 'acest panou' : 'fișierul .env' }}).
    @endif
  </p>
</div>
