@php $stats = $this->getStats(); @endphp
<x-filament-panels::page>
  <div class="fp-langs">
    @foreach ($stats as $s)
      @php $c = $s['counts']; $pct = $s['total'] ? round($s['public'] / $s['total'] * 100) : 0; @endphp
      <section class="fp-kpi fp-lang {{ $s['lang']->is_active ? '' : 'is-off' }}" aria-labelledby="lang-{{ $s['lang']->code }}">
        <header class="fp-lang__head">
          <h2 id="lang-{{ $s['lang']->code }}" class="fp-lang__name">{{ $s['lang']->native_name }} <span>{{ strtoupper($s['lang']->code) }}</span></h2>
          <span class="fp-lang__badge">{{ $s['lang']->is_active ? 'pe site' : 'inactivă' }}</span>
        </header>
        <p class="fp-kpi__value">{{ $s['public'] }}<small> / {{ $s['total'] }} pagini</small></p>
        <span class="fp-meter" role="img" aria-label="{{ $pct }}% din pagini au versiune publică"><span style="--v: {{ $pct }}%"></span></span>
        <ul class="fp-lang__list">
          <li><span class="fp-dot fp-dot--approved"></span>Aprobate <b>{{ $c['approved'] }}</b></li>
          <li><span class="fp-dot fp-dot--review"></span>De revizuit <b>{{ $c['review'] }}</b></li>
          <li><span class="fp-dot fp-dot--outdated"></span>De actualizat <b>{{ $c['outdated'] }}</b></li>
          <li><span class="fp-dot"></span>Lipsă / ciornă <b>{{ $c['missing'] + $c['draft'] }}</b></li>
        </ul>
        <p class="fp-kpi__note">
          Fără descriere Google: {{ $s['no_desc'] }}
          @if ($s['term_pages']) · termeni din dicționar nefolosiți: {{ $s['term_pages'] }} pagini @endif
          <br>Proiecte portofoliu: {{ $s['projects'] }} / {{ $s['projects_total'] }} · texte interfață: {{ $s['ui'] }} / {{ $s['ui_total'] }}
        </p>
      </section>
    @endforeach
  </div>
  <p class="fp-board-hint">{{ \App\Support\Translations::STATES_HELP }} „De actualizat” = textul în română s-a schimbat după traducere. Paginile fără versiune într-o limbă nu apar în acea limbă și nici în hreflang.</p>

  {{ $this->table }}
</x-filament-panels::page>
