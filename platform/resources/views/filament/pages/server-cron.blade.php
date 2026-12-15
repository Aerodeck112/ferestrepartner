<div class="fp-server">
  <div class="fp-kpis">
    <section class="fp-kpi"><h2 class="fp-kpi__label">Cron-ul</h2>
      <p class="fp-kpi__value">{{ $ok ? 'Funcționează' : ($beat ? 'Oprit' : 'Nu a rulat încă') }}</p>
      <p class="fp-kpi__note">{{ $beat ? 'Ultima rulare: '.$beat.'.' : 'Pe acest server nu a rulat niciodată: adaugă comanda de mai jos în cPanel.' }}</p></section>
    <section class="fp-kpi"><h2 class="fp-kpi__label">E-mailuri în așteptare</h2>
      <p class="fp-kpi__value">{{ $pending }}</p>
      <p class="fp-kpi__note">{{ $failed ? $failed.' eșuate definitiv (vezi jurnalul serverului).' : 'Niciun e-mail eșuat.' }}</p></section>
  </div>

  <h3 class="fp-server__h">Comanda de adăugat în cPanel</h3>
  <ol class="fp-server__steps">
    <li>Intră în cPanel › <strong>Cron Jobs</strong>.</li>
    <li>La „Common Settings” alege <strong>Once Per Minute (* * * * *)</strong>.</li>
    <li>La „Command” lipește exact rândul de mai jos și apasă <strong>Add New Cron Job</strong>.</li>
  </ol>
  <div class="fp-server__cmd">
    <code id="fp-cron">{{ $command }}</code>
    <button type="button" class="fp-server__copy" x-data="{ done: false }"
            x-on:click="navigator.clipboard.writeText(document.getElementById('fp-cron').textContent); done = true; setTimeout(() => done = false, 2000)"
            x-text="done ? 'Copiat' : 'Copiază'">Copiază</button>
  </div>
  <p class="fp-server__note">Un singur cron este de ajuns: el pornește la timp toate sarcinile de mai jos. După ce îl adaugi, în câteva minute starea de sus devine „Funcționează”.
    Dacă hostingul spune că nu găsește <code>php</code>, înlocuiește-l cu calea afișată în cPanel › Select PHP Version (de ex. <code>/usr/local/bin/ea-php83</code>).</p>

  <h3 class="fp-server__h">Ce face cron-ul</h3>
  <table class="fp-table fp-server__tasks">
    <tbody>
      @foreach ($tasks as [$when, $what])<tr><th scope="row">{{ $when }}</th><td>{{ $what }}</td></tr>@endforeach
    </tbody>
  </table>
</div>
