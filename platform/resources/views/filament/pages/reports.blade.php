@php
  $r = $this->report();
  $k = $r->kpis();
  $num = fn ($v, $d = 0) => $v === null ? '—' : number_format($v, $d, ',', '.');
  $hours = fn ($h) => $h === null ? '—' : ($h < 24 ? $num($h, 1).' ore' : $num($h / 24, 1).' zile');
  $trend = $r->trend();
  $max = max(1, collect($trend)->max('count'));
  $tables = [
    'Județe și țări' => $r->byCounty(), 'Produse solicitate' => $r->byProduct(), 'Surse de marketing' => $r->bySource(),
    'Tip client' => $r->byClientType(), 'Tip solicitare' => $r->byType(),
  ];
@endphp
<x-filament-panels::page>
  <div class="fp-board-tools">
    <label class="fp-field">
      <span class="fp-field__label">Perioada</span>
      <select class="fp-control" wire:model.live="period">
        @foreach (\App\Filament\Pages\Reports::PERIODS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
      </select>
    </label>
    @if ($period === 'custom')
      <label class="fp-field"><span class="fp-field__label">De la</span><input type="date" class="fp-control" wire:model.live="from"></label>
      <label class="fp-field"><span class="fp-field__label">Până la</span><input type="date" class="fp-control" wire:model.live="to"></label>
    @endif
    <p class="fp-report-range">{{ $r->from->format('d.m.Y') }} – {{ $r->to->format('d.m.Y') }} · solicitări primite în perioadă, fără spam</p>
  </div>

  <div class="fp-kpis" wire:loading.class="is-busy">
    <div class="fp-kpi"><p class="fp-kpi__label">Solicitări</p><p class="fp-kpi__value">{{ $num($k['total']) }}</p><p class="fp-kpi__note">{{ $num($k['quotes']) }} cereri de ofertă / configurator</p></div>
    <div class="fp-kpi"><p class="fp-kpi__label">Rată de conversie</p><p class="fp-kpi__value">{{ $k['conversion'] === null ? '—' : $num($k['conversion'], 1).' %' }}</p><p class="fp-kpi__note">{{ $num($k['won']) }} au ajuns la contract semnat</p></div>
    <div class="fp-kpi"><p class="fp-kpi__label">Timp de răspuns (mediana)</p><p class="fp-kpi__value">{{ $hours($k['response_median']) }}</p><p class="fp-kpi__note">de la primire până la primul contact · {{ $num($k['uncontacted']) }} încă necontactate</p></div>
    <div class="fp-kpi"><p class="fp-kpi__label">Valoarea oportunităților</p><p class="fp-kpi__value">{{ $num($k['pipeline_value']) }} lei</p><p class="fp-kpi__note">în lucru · contracte: {{ $num($k['won_value']) }} lei</p></div>
  </div>
  @if ($k['pipeline_value'] == 0 && $k['total'])
    <p class="fp-board-hint">Valorile apar după ce echipa completează „Valoare estimată” pe solicitări.</p>
  @endif

  <div class="fp-report-grid">
    <section class="fp-panel fp-panel--wide">
      <h2 class="fp-panel__title">Solicitări pe {{ count($trend) && str_contains($trend[0]['label'], ' ') ? 'luni' : 'săptămâni' }}</h2>
      <div class="fp-trend" role="img" aria-label="Solicitări în timp: {{ collect($trend)->map(fn ($t) => $t['label'].' '.$t['count'])->implode(', ') }}">
        @foreach ($trend as $t)
          <div class="fp-trend__col" title="{{ $t['label'] }}: {{ $t['count'] }} solicitări, {{ $t['won'] }} contracte">
            <span class="fp-trend__n">{{ $t['count'] ?: '' }}</span>
            <span class="fp-trend__bar" style="--h: {{ round($t['count'] / $max * 100) }}%"><span class="fp-trend__won" style="--w: {{ $t['count'] ? round($t['won'] / $t['count'] * 100) : 0 }}%"></span></span>
            <span class="fp-trend__label">{{ $t['label'] }}</span>
          </div>
        @endforeach
      </div>
      <p class="fp-legend"><span class="fp-legend__a"></span> solicitări <span class="fp-legend__b"></span> din care au ajuns la contract</p>
    </section>

    <section class="fp-panel">
      <h2 class="fp-panel__title">Unde se află acum (etapa curentă)</h2>
      <ol class="fp-funnel">
        @php $smax = max(1, collect($r->byStage())->max('count')); @endphp
        @foreach ($r->byStage() as $key => $s)
          <li><span class="fp-funnel__label">{{ $s['label'] }}</span><span class="fp-bar fp-bar--{{ $key }}" style="--v: {{ round($s['count'] / $smax * 100) }}%"></span><span class="fp-funnel__n">{{ $s['count'] }}</span></li>
        @endforeach
      </ol>
    </section>

    <section class="fp-panel">
      <h2 class="fp-panel__title">Responsabili</h2>
      <table class="fp-table">
        <thead><tr><th scope="col">Cine</th><th scope="col">Solicitări</th><th scope="col">Contracte</th><th scope="col">Răspuns</th></tr></thead>
        <tbody>
          @forelse ($r->byOwner() as $o)
            <tr><td>{{ $o['label'] }}</td><td>{{ $o['count'] }}</td><td>{{ $o['won'] }} <small>({{ $o['rate'] }} %)</small></td><td>{{ $hours($o['response']) }}</td></tr>
          @empty <tr><td colspan="4" class="fp-table__empty">Nicio solicitare în perioadă</td></tr> @endforelse
        </tbody>
      </table>
      @if ($lost = $r->byLostReason())
        <h3 class="fp-panel__sub">De ce am pierdut</h3>
        <ul class="fp-plain">@foreach ($lost as $x)<li>{{ $x['label'] }} — {{ $x['count'] }} ({{ $num($x['share'], 0) }} %)</li>@endforeach</ul>
      @endif
    </section>

    @php $b = $r->b2b(); @endphp
    <section class="fp-panel">
      <h2 class="fp-panel__title">Oportunități B2B și proiecte</h2>
      <table class="fp-table">
        <thead><tr><th scope="col">Deschise acum</th><th scope="col">Nr.</th><th scope="col">Valoare</th><th scope="col">Ponderată</th></tr></thead>
        <tbody>
          @foreach ($b['stages'] as $x)
            <tr><td>{{ $x['label'] }}</td><td>{{ $x['count'] }}</td><td>{{ $x['value'] ? $num($x['value']).' lei' : '—' }}</td><td>{{ $x['weighted'] ? $num($x['weighted']).' lei' : '—' }}</td></tr>
          @endforeach
          <tr class="fp-table__total"><td>Total</td><td>{{ $b['open_count'] }}</td><td>{{ $num($b['open_value']) }} lei</td><td>{{ $num($b['open_weighted']) }} lei</td></tr>
        </tbody>
      </table>
      <ul class="fp-plain">
        <li>În perioadă: {{ $b['won'] }} câștigate ({{ $num($b['won_value']) }} lei), {{ $b['lost'] }} pierdute</li>
        <li>Proiecte în lucru: {{ $b['projects_active'] }} ({{ $num($b['projects_active_value']) }} lei){{ $b['projects_by_status'] ? ' — '.collect($b['projects_by_status'])->map(fn ($x) => mb_strtolower($x['label']).' '.$x['count'])->implode(', ') : '' }}</li>
        <li>Proiecte finalizate în perioadă: {{ $b['projects_done'] }} ({{ $num($b['projects_done_value']) }} lei)</li>
      </ul>
    </section>

    @foreach ($tables as $title => $rows)
      <section class="fp-panel">
        <h2 class="fp-panel__title">{{ $title }}</h2>
        <table class="fp-table">
          <thead><tr><th scope="col"></th><th scope="col">Solicitări</th><th scope="col" class="fp-table__bar">Pondere</th><th scope="col">Contracte</th><th scope="col">Valoare</th></tr></thead>
          <tbody>
            @forelse ($rows as $x)
              <tr>
                <td>{{ $x['label'] }}</td><td>{{ $x['count'] }}</td>
                <td class="fp-table__bar"><span class="fp-bar" style="--v: {{ min(100, $x['share']) }}%"></span> <small>{{ $num($x['share'], 0) }} %</small></td>
                <td>{{ $x['won'] }}</td><td>{{ $x['value'] ? $num($x['value']).' lei' : '—' }}</td>
              </tr>
            @empty <tr><td colspan="5" class="fp-table__empty">Nicio solicitare în perioadă</td></tr> @endforelse
          </tbody>
        </table>
      </section>
    @endforeach
  </div>
  <p class="fp-board-hint">Conversie = solicitările din perioadă care au ajuns la „Contract semnat” sau mai departe, raportat la toate solicitările din perioadă. Timpul de răspuns se măsoară până la prima mutare din „Lead nou”. Sursa vine din parametrii UTM, din clicurile pe reclame (gclid/fbclid) sau din site-ul de pe care a venit vizitatorul.</p>
</x-filament-panels::page>
