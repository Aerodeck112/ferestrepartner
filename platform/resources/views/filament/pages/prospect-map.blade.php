@php($points = $this->points())
<x-filament-panels::page>
  <div class="fp-board-tools">
    <label class="fp-field">
      <span class="fp-field__label">Categorie</span>
      <select class="fp-control" wire:model.live="category">
        <option value="">Toate</option>
        @foreach (\App\Support\Prospecting::categories() as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
      </select>
    </label>
    <label class="fp-field">
      <span class="fp-field__label">Stare</span>
      <select class="fp-control" wire:model.live="status">
        <option value="open">De analizat și potrivite</option>
        @foreach (\App\Support\Prospecting::STATUSES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
        <option value="">Toate</option>
      </select>
    </label>
    <label class="fp-field">
      <span class="fp-field__label">Scor minim</span>
      <select class="fp-control" wire:model.live="minScore">
        @foreach ([0 => 'Oricare', 40 => '40+ (relevanță medie)', 65 => '65+ (relevanță ridicată)'] as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
      </select>
    </label>
  </div>

  <div class="fp-map-wrap">
    <div id="fp-prospect-map" class="fp-map" wire:ignore role="region" aria-label="Harta firmelor potențiale pe județe"
         data-points='@json($points)'></div>
    <aside class="fp-map-side" aria-live="polite">
      <h2 class="fp-map-side__title">Pe județe și țări</h2>
      @if ($points)
        <ol class="fp-map-list">
          @foreach (collect($points)->sortByDesc('count') as $p)
            <li><a href="{{ $p['url'] }}"><span>{{ $p['label'] }}</span><strong>{{ $p['count'] }}</strong></a>
              <small>{{ $p['high'] }} cu relevanță ridicată · scor mediu {{ $p['avg'] }}</small></li>
          @endforeach
        </ol>
      @else
        <p class="fp-muted">Nicio firmă pentru filtrele alese.</p>
      @endif
      @if ($n = $this->unplaced())
        <p class="fp-muted">{{ $n }} {{ $n === 1 ? 'firmă nu are' : 'firme nu au' }} județul sau țara pe hartă.</p>
      @endif
      <p class="fp-muted fp-map-note">Cercurile stau în reședința de județ (sau capitala țării), nu la adresa firmelor. Mărimea arată câte firme sunt; culoarea, cât de multe au relevanță ridicată.</p>
    </aside>
  </div>
  @vite('resources/js/prospect-map.js')
</x-filament-panels::page>
