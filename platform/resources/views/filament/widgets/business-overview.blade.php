@php
  $val = function (array $m) {
      $v = $m[1];
      if ($v === null || $v === '') return '—';
      return isset($m[3]) ? \App\Support\BiReport::money($v, $m[3]) : (is_numeric($v) ? number_format($v, 0, ',', '.') : $v);
  };
  $states = ['ok' => 'Funcționează', 'set' => 'Configurat', 'off' => 'Neconfigurat', 'bad' => 'Necesită atenție'];
  $has = fn ($s) => in_array($s, $sections, true);
@endphp
<x-filament-widgets::widget>
  <section class="fp-bi" aria-labelledby="fp-bi-title">
    <header class="fp-bi__head">
      <h2 id="fp-bi-title" class="fp-bi__title">Situația afacerii</h2>
      <p class="fp-bi__range">{{ $r->from->format('d.m.Y') }} – {{ $r->to->format('d.m.Y') }}</p>
      <p class="fp-bi__legend">Cifrele fără etichetă sunt <strong>date reale</strong>, numărate din ce a înregistrat platforma.
        Cele marcate <span class="fp-est">estimare</span> sunt valori introduse de echipă sau calculate după reguli fixe (valori, scoruri, costuri după tarife). Tabloul nu face predicții.</p>
    </header>

    @if ($has('crm'))
      @php($l = $r->leads())
      <h3 class="fp-bi__section">Solicitări și vânzări</h3>
      <div class="fp-kpis">
        @foreach ($l as $key => $m)
          <div class="fp-kpi">
            <div class="fp-kpi__label">{{ $m[0] }} @if ($m[2] === 'estimate')<span class="fp-est">estimare</span>@endif</div>
            <div class="fp-kpi__value">{{ $val($m) }}</div>
          </div>
        @endforeach
      </div>

      <div class="fp-report-grid fp-bi__grid">
        @foreach ([['Produse solicitate', $r->products(), 'Produs'], ['Județe', $r->counties(), 'Județ'], ['Surse ale solicitărilor', $r->sources(), 'Sursă / mediu']] as [$title, $rows, $col])
          <div class="fp-panel">
            <h4 class="fp-panel__title">{{ $title }}</h4>
            <table class="fp-table">
              <thead><tr><th scope="col">{{ $col }}</th><th scope="col">Solicitări</th><th scope="col">Câștigate</th></tr></thead>
              <tbody>
                @forelse ($rows as $row)
                  <tr><td>{{ $row['label'] }}</td><td>{{ $row['count'] }} <small>{{ $row['share'] }}%</small></td><td>{{ $row['won'] }}</td></tr>
                @empty
                  <tr><td colspan="3" class="fp-table__empty">Nicio solicitare în perioadă.</td></tr>
                @endforelse
              </tbody>
            </table>
            @if ($title === 'Surse ale solicitărilor')
              <p class="fp-kpi__note">De unde au venit solicitările (UTM, site de proveniență). Traficul total al site-ului se vede în Google Analytics.</p>
            @endif
          </div>
        @endforeach
        <div class="fp-panel">
          <h4 class="fp-panel__title">Țări</h4>
          <table class="fp-table">
            <thead><tr><th scope="col">Țară</th><th scope="col">Solicitări</th><th scope="col">Câștigate</th></tr></thead>
            <tbody>
              @forelse ($r->countries() as $row)
                <tr><td>{{ $row['label'] }}</td><td>{{ $row['count'] }} <small>{{ $row['share'] }}%</small></td><td>{{ $row['won'] }}</td></tr>
              @empty
                <tr><td colspan="3" class="fp-table__empty">Nicio solicitare în perioadă.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        <div class="fp-panel">
          <h4 class="fp-panel__title">Campanii</h4>
          <table class="fp-table">
            <thead><tr><th scope="col">Campanie (utm_campaign)</th><th scope="col">Solicitări</th><th scope="col">Câștigate</th></tr></thead>
            <tbody>
              @forelse ($r->campaigns() as $row)
                <tr><td>{{ $row['label'] }}@if ($row['source'])<br><small>{{ $row['source'] }}</small>@endif</td><td>{{ $row['count'] }}</td><td>{{ $row['won'] }}</td></tr>
              @empty
                <tr><td colspan="3" class="fp-table__empty">Nicio solicitare cu campanie marcată în perioadă.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    @endif

    <div class="fp-report-grid fp-bi__grid">
      @foreach (['ai' => ['Asistentul AI', $has('ai') ? $r->ai() : null, \App\Filament\Pages\AiSettingsPage::class, 'Setările și consumul asistentului'],
                 'b2b' => ['Oportunități B2B și prospectare', $has('b2b') ? $r->b2b() : null, \App\Filament\Resources\Prospects\ProspectResource::class, 'Firmele potențiale'],
                 'seo' => ['Calitatea paginilor (SEO)', $has('seo') ? $r->seo() : null, \App\Filament\Pages\SeoInspector::class, 'Problemele găsite în SEO Inspector']] as $key => [$title, $metrics, $target, $link])
        @continue($metrics === null)
        <div class="fp-panel">
          <h3 class="fp-panel__title">{{ $title }}</h3>
          <dl class="fp-bi__list">
            @foreach ($metrics as $m)
              <div><dt>{{ $m[0] }} @if ($m[2] === 'estimate')<span class="fp-est">estimare</span>@endif</dt><dd>{{ $val($m) }}</dd></div>
            @endforeach
          </dl>
          @if ($key === 'seo')
            <p class="fp-kpi__note">Scorul intern al platformei pentru conținut și structură. Nu este scorul Lighthouse și nici poziția în Google.</p>
          @endif
          @if ($target::canAccess())
            <a class="fp-bi__more" href="{{ $target::getUrl() }}">{{ $link }}</a>
          @endif
        </div>
      @endforeach

      @if ($has('integrations'))
        <div class="fp-panel">
          <h3 class="fp-panel__title">Starea integrărilor</h3>
          <ul class="fp-bi__status">
            @foreach ($r->integrations() as $row)
              <li class="is-{{ $row['state'] }}"><span class="fp-bi__dot" aria-hidden="true"></span><strong>{{ $row['label'] }}</strong>
                <em>{{ $states[$row['state']] }}</em><small>{{ $row['detail'] }}</small></li>
            @endforeach
          </ul>
        </div>
      @endif

      @if ($has('security'))
        @php($b = $r->backups())
        <div class="fp-panel">
          <h3 class="fp-panel__title">Backup și securitate</h3>
          <ul class="fp-bi__status">
            <li class="is-{{ $b['state'] }}"><span class="fp-bi__dot" aria-hidden="true"></span><strong>Copii de siguranță</strong>
              <em>{{ $states[$b['state']] }}</em><small>{{ $b['detail'] }}</small></li>
            @foreach ($r->security() as $row)
              <li class="is-{{ $row['state'] }}"><span class="fp-bi__dot" aria-hidden="true"></span><strong>{{ $row['label'] }}</strong>
                <em>{{ $states[$row['state']] === 'Configurat' ? 'De îmbunătățit' : $states[$row['state']] }}</em><small>{{ $row['detail'] }}</small></li>
            @endforeach
          </ul>
        </div>
      @endif
    </div>
  </section>
</x-filament-widgets::widget>
