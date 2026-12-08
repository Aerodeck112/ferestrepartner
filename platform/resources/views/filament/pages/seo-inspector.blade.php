@php $s = $this->getStats(); @endphp
<x-filament-panels::page>
  <div class="fp-kpis fp-seo-kpis">
    <section class="fp-kpi"><h2 class="fp-kpi__label">Scor intern mediu</h2><p class="fp-kpi__value">{{ $s['score'] }}<small> / 100</small></p>
      <p class="fp-kpi__note">{{ $s['pages'] }} pagini analizate @if ($s['checked_at']) · {{ \Illuminate\Support\Carbon::parse($s['checked_at'])->format('d.m.Y H:i') }} @endif</p></section>
    <section class="fp-kpi"><h2 class="fp-kpi__label">Pagini cu probleme critice</h2><p class="fp-kpi__value">{{ $s['critical_pages'] }}</p>
      <p class="fp-kpi__note">Linkuri defecte: {{ $s['broken'] }} · titluri lipsă: {{ $s['no_title'] }}</p></section>
    <section class="fp-kpi"><h2 class="fp-kpi__label">Descrieri Google lipsă</h2><p class="fp-kpi__value">{{ $s['no_description'] }}</p>
      <p class="fp-kpi__note">Conținut sau titluri duplicate: {{ $s['duplicates'] }} pagini</p></section>
    <section class="fp-kpi"><h2 class="fp-kpi__label">Imagini fără text alternativ</h2><p class="fp-kpi__value">{{ $s['images'] }}</p>
      <p class="fp-kpi__note">Imagini distincte. Textul se completează o dată în Biblioteca media și apare peste tot unde e folosită imaginea.</p></section>
  </div>
  @if ($s['running'])
    <p class="fp-board-hint">Analiza rulează acum (pornită la {{ \Illuminate\Support\Carbon::parse($s['running'])->format('H:i') }}).</p>
  @endif
  {{ $this->table }}
</x-filament-panels::page>
