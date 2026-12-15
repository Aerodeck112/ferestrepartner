@if (auth()->user()?->can('settings.manage') && ($n = count(\App\Support\DbUpdate::pending())) && ! request()->routeIs('filament.admin.pages.actualizare-baza-de-date'))
  <div class="fp-db-banner" role="status">
    Actualizarea are {{ $n }} {{ $n === 1 ? 'modificare' : 'modificări' }} ale bazei de date încă neaplicate.
    <a href="{{ \App\Filament\Pages\DatabaseUpdate::getUrl() }}">Actualizează baza de date</a>
  </div>
@endif
