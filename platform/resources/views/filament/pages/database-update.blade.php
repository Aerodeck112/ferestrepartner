<x-filament-panels::page>
  @if ($pending)
    <p>Actualizarea încărcată pe server aduce {{ count($pending) }} {{ count($pending) === 1 ? 'modificare' : 'modificări' }} ale bazei de date, încă neaplicate.
      Până le aplici, funcțiile noi nu sunt disponibile. Apasă „Actualizează baza de date” sus, în dreapta.</p>
    <ul class="fp-migrations">@foreach ($pending as $m)<li><code>{{ $m }}</code></li>@endforeach</ul>
  @else
    <p>Baza de date este la zi. Nu e nimic de făcut.</p>
  @endif
</x-filament-panels::page>
