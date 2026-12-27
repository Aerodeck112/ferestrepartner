@php
  $states = ['installed' => 'fișiere instalate, baza de date neactualizată', 'done' => 'instalată', 'db_failed' => 'baza de date nu s-a actualizat', 'undone' => 'anulată'];
  $fmt = fn ($iso) => $iso ? \Carbon\CarbonImmutable::parse($iso)->timezone('Europe/Bucharest')->format('d.m.Y H:i') : '';
@endphp
<x-filament-panels::page>
  <x-filament::section>
    <x-slot name="heading">Versiunea instalată: {{ $version ?? 'fără număr (instalată înainte de această pagină)' }}</x-slot>
    <x-slot name="description">Actualizările se instalează de aici: încărcați arhiva primită, verificați ce se schimbă și apăsați „Instalează”.
      Fișierele înlocuite se păstrează deoparte, așa că ultima actualizare se poate anula. Datele site-ului (.env, pozele din public/media, storage) nu sunt atinse.</x-slot>

    @if ($down)
      <p class="fp-upd__warn">⚠ Site-ul public este în mentenanță (o actualizare s-a oprit la jumătate?).
        <x-filament::button size="sm" color="danger" wire:click="siteUp">Repornește site-ul public</x-filament::button></p>
    @endif
    @if ($unfinished)
      <p class="fp-upd__warn">⚠ Ultima actualizare are fișierele instalate, dar baza de date nu a fost actualizată.
        <x-filament::button size="sm" wire:click="resumeFinish">Actualizează baza de date</x-filament::button></p>
    @endif
    @foreach ($problems as $p)
      <p class="fp-upd__warn">⚠ {{ $p }}</p>
    @endforeach

    @if (! $step || $step === 'failed')
      <div class="fp-upd__drop" x-data="{
          file: null, busy: false, pct: 0, error: '',
          async send() {
            if (!this.file) return;
            if (!/\.zip$/i.test(this.file.name)) { this.error = 'Alegeți arhiva .zip a actualizării.'; return; }
            this.busy = true; this.error = ''; this.pct = 0;
            const size = {{ (int) $chunk }}, total = Math.max(1, Math.ceil(this.file.size / size));
            const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => (b % 36).toString(36)).join('') + Date.now().toString(36);
            const token = document.querySelector('meta[name=csrf-token]')?.content || '{{ csrf_token() }}';
            for (let i = 0; i < total; i++) {
              const body = new FormData();
              body.append('id', id); body.append('index', i); body.append('total', total);
              body.append('chunk', this.file.slice(i * size, (i + 1) * size), 'bucata');
              let res, tries = 0;
              while (true) {
                try { res = await fetch('{{ $uploadUrl }}', { method: 'POST', body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } }); } catch (e) { res = null; }
                if (res && (res.ok || res.status === 409 || res.status === 403 || res.status === 422)) break;
                if (++tries >= 4) break;
                await new Promise(r => setTimeout(r, 1500 * tries));
              }
              if (!res || !res.ok) {
                let msg = 'Încărcarea s-a întrerupt. Verificați internetul și încercați din nou.';
                try { const j = await res.json(); if (j.message) msg = j.message; } catch (e) {}
                this.error = msg; this.busy = false; return;
              }
              this.pct = Math.round((i + 1) / total * 100);
            }
            await $wire.inspect('u:' + id);
            this.busy = false;
          } }">
        <label class="fp-upd__label" for="fp-upd-file">Arhiva actualizării (.zip)</label>
        <input id="fp-upd-file" type="file" accept=".zip,application/zip" x-on:change="file = $event.target.files[0]; error = ''" :disabled="busy">
        <x-filament::button type="button" icon="heroicon-o-arrow-up-tray" x-on:click="send()" x-bind:disabled="!file || busy">
          <span x-show="!busy">Încarcă și verifică</span><span x-show="busy" x-text="'Se încarcă… ' + pct + '%'"></span>
        </x-filament::button>
        <progress x-show="busy" max="100" x-bind:value="pct" class="fp-upd__bar"></progress>
        <p class="fp-upd__err" x-show="error" x-text="error" role="alert"></p>
        <p class="fp-upd__hint">Arhiva se trimite în bucăți de 1 MB, așa că limita de încărcare a serverului nu contează.
          Alternativ: urcați arhiva prin File Manager în <code>storage/app/actualizari/</code> și apare mai jos.</p>
        @if ($manual)
          <ul class="fp-upd__manual">
            @foreach ($manual as $m)
              <li><code>{{ $m }}</code> <x-filament::button size="sm" color="gray" wire:click="inspect('m:{{ $m }}')">Verifică</x-filament::button></li>
            @endforeach
          </ul>
        @endif
      </div>
    @endif

    @if ($step === 'failed' && $message)
      <p class="fp-upd__err" role="alert">{{ $message }}</p>
    @endif
  </x-filament::section>

  @if ($check && in_array($step, ['checked', 'installed', 'done'], true))
    <x-filament::section>
      <x-slot name="heading">{{ $check['ok'] ? 'Actualizarea '.$check['version'] : 'Arhiva nu poate fi instalată' }}</x-slot>
      <x-slot name="description">{{ $check['title'] }}{{ $check['created_at'] ? ' · pregătită la '.$fmt($check['created_at']) : '' }}</x-slot>

      @if (! $check['ok'])
        <ul class="fp-upd__errors">@foreach ($check['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
        <x-filament::button color="gray" wire:click="discard">Renunță</x-filament::button>
      @else
        <ul class="fp-upd__sum">
          <li><strong>{{ count($check['changed']) }}</strong> fișiere se înlocuiesc</li>
          <li><strong>{{ count($check['new']) }}</strong> fișiere noi</li>
          @if ($check['remove'])<li><strong>{{ count($check['remove']) }}</strong> fișiere se șterg</li>@endif
          <li><strong>{{ $check['same'] }}</strong> sunt deja la zi</li>
          <li>{{ $check['migrations'] ? count($check['migrations']).' modificări ale bazei de date' : 'Fără modificări ale bazei de date' }}</li>
        </ul>
        @if ($check['notes'])
          <details class="fp-upd__notes"><summary>Ce aduce actualizarea</summary><pre>{{ $check['notes'] }}</pre></details>
        @endif

        @if ($step === 'checked')
          <div class="fp-upd__actions">
            <x-filament::button icon="heroicon-o-check" wire:click="install" wire:loading.attr="disabled" wire:target="install"
              wire:confirm="Instalez actualizarea {{ $check['version'] }}? Recomandat: o copie a bazei de date din cPanel (phpMyAdmin › Export) înainte.">
              <span wire:loading.remove wire:target="install">Instalează actualizarea</span><span wire:loading wire:target="install">Se instalează…</span>
            </x-filament::button>
            <x-filament::button color="gray" wire:click="discard">Renunță</x-filament::button>
          </div>
        @elseif ($step === 'installed')
          <p wire:init="finish" class="fp-upd__ok">{{ $message }} Acum se actualizează baza de date…</p>
        @elseif ($step === 'done')
          <p class="fp-upd__ok" role="status">{{ $message }}</p>
          <x-filament::button color="gray" wire:click="discard">Încarcă altă actualizare</x-filament::button>
        @endif
      @endif
    </x-filament::section>
  @endif

  @if ($history)
    <x-filament::section>
      <x-slot name="heading">Istoric</x-slot>
      @if (! $step && $message)<p class="fp-upd__ok" role="status">{{ $message }}</p>@endif
      <table class="fp-upd__table">
        <thead><tr><th>Data</th><th>Versiunea</th><th>Ce aduce</th><th>Cine</th><th>Stare</th><th></th></tr></thead>
        <tbody>
          @foreach ($history as $h)
            <tr>
              <td>{{ $fmt($h['at']) }}</td><td>{{ $h['version'] }}</td><td>{{ $h['title'] }}</td><td>{{ $h['by'] }}</td>
              <td>{{ $states[$h['state']] ?? $h['state'] }}{{ ($h['written'] ?? 0) ? ' · '.$h['written'].' fișiere' : '' }}</td>
              <td>
                @if ($undoable && $undoable['backup'] === $h['backup'])
                  <x-filament::button size="sm" color="danger" icon="heroicon-o-arrow-uturn-left" wire:click="undo('{{ $h['backup'] }}')"
                    wire:confirm="Anulez actualizarea {{ $h['version'] }}? Se pun la loc fișierele versiunii de dinainte. Tabelele noi din baza de date rămân (nu deranjează).">Anulează</x-filament::button>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </x-filament::section>
  @endif

  <style>
    .fp-upd__drop { display: grid; gap: .75rem; justify-items: start; }
    .fp-upd__label { font-weight: 600; font-size: .875rem; }
    .fp-upd__bar { width: 100%; max-width: 28rem; height: .5rem; }
    .fp-upd__warn, .fp-upd__err, .fp-upd__errors { color: rgb(185 28 28); }
    .fp-upd__errors { list-style: disc; padding-left: 1.25rem; margin-bottom: 1rem; }
    .fp-upd__ok { color: rgb(21 128 61); font-weight: 500; }
    .fp-upd__hint { font-size: .8125rem; color: rgb(107 114 128); max-width: 48rem; }
    .fp-upd__manual { display: grid; gap: .5rem; }
    .fp-upd__sum { display: flex; flex-wrap: wrap; gap: .5rem 1.5rem; margin-bottom: 1rem; }
    .fp-upd__notes { margin-bottom: 1rem; } .fp-upd__notes pre { white-space: pre-wrap; font-size: .8125rem; margin-top: .5rem; max-height: 24rem; overflow: auto; }
    .fp-upd__actions { display: flex; gap: .75rem; }
    .fp-upd__table { width: 100%; font-size: .875rem; border-collapse: collapse; }
    .fp-upd__table th, .fp-upd__table td { text-align: left; padding: .5rem .5rem; border-bottom: 1px solid rgb(229 231 235); vertical-align: top; }
  </style>
</x-filament-panels::page>
