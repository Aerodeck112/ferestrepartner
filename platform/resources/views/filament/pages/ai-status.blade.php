@php
  $money = fn ($v) => '$'.number_format((float) $v, 2, ',', '.');
  $status = match (true) {
    $s['live'] => ['Activ pe site', 'ok'],
    ! $s['configured'] => ['Nefuncțional: lipsește cheia API sau modelul', 'bad'],
    $s['over_budget'] => ['Oprit: bugetul lunii a fost atins', 'bad'],
    ! $s['enabled'] => ['Configurat, dar ascuns de pe site', 'off'],
    default => ['Oprit', 'off'],
  };
@endphp
<div class="fp-kpis fp-ai-kpis">
  <section class="fp-kpi"><h2 class="fp-kpi__label">Asistentul pe site</h2>
    <p class="fp-kpi__value fp-ai-status fp-ai-status--{{ $status[1] }}">{{ $status[0] }}</p>
    <p class="fp-kpi__note">{{ $s['provider'] }} · {{ $s['model'] ?: 'model neales' }} · cheie: {{ ['admin' => 'salvată în admin', 'env' => 'din .env'][$s['key_source']] ?? 'lipsă' }}</p></section>
  <section class="fp-kpi"><h2 class="fp-kpi__label">Cost estimat luna aceasta</h2>
    <p class="fp-kpi__value">{{ $money($s['cost']) }}@if ($s['budget'] > 0)<small> / {{ $money($s['budget']) }}</small>@endif</p>
    <p class="fp-kpi__note">{{ $s['requests'] }} cereri către furnizor @if ($s['errors']) · {{ $s['errors'] }} eșuate @endif
      @if ($s['unknown_price']) · {{ $s['unknown_price'] }} fără preț configurat (cost necunoscut) @endif<br>
      Estimare din tokeni × prețurile din setări; factura furnizorului este cea reală.</p></section>
  <section class="fp-kpi"><h2 class="fp-kpi__label">Conversații luna aceasta</h2>
    <p class="fp-kpi__value">{{ $s['conversations'] }}</p>
    <p class="fp-kpi__note">{{ $s['leads'] }} transformate în solicitări · {{ $s['flagged'] }} de verificat (răspuns blocat sau tentativă de manipulare)</p></section>
  <section class="fp-kpi"><h2 class="fp-kpi__label">Baza de cunoștințe</h2>
    <p class="fp-kpi__value">{{ $s['chunks'] }}<small> pasaje</small></p>
    <p class="fp-kpi__note">@if ($s['indexed_at']) Actualizată la {{ \Illuminate\Support\Carbon::parse($s['indexed_at'])->timezone('Europe/Bucharest')->format('d.m.Y H:i') }} @else Neconstruită încă @endif</p></section>
</div>
@if ($s['last_error'] && $s['errors'])
  <p class="fp-board-hint">Ultima eroare a furnizorului: {{ $s['last_error'] }}</p>
@endif
