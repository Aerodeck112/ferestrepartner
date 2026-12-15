<div class="fp-kpis">
  <section class="fp-kpi"><h2 class="fp-kpi__label">Ultima rulare</h2>
    <p class="fp-kpi__value">{{ $last ? \Illuminate\Support\Carbon::parse($last)->timezone('Europe/Bucharest')->format('d.m.Y H:i') : 'Încă nu' }}</p>
    <p class="fp-kpi__note">@if ($last)Următoarea: în jur de {{ \Illuminate\Support\Carbon::parse($last)->addDays($days)->timezone('Europe/Bucharest')->format('d.m.Y') }}, dimineața.@else Prima rulare: mâine dimineață (sau apasă „Rulează acum”).@endif
      Are nevoie de cron-ul din cPanel.</p></section>
  <section class="fp-kpi"><h2 class="fp-kpi__label">Google Places</h2>
    <p class="fp-kpi__value">{{ $places ? 'Cheie salvată' : 'Lipsește cheia' }}</p>
    <p class="fp-kpi__note">{{ $places ? 'Firmele noi se caută automat.' : 'Fără cheie se folosesc doar firmele deja găsite. Cheia se pune la Partner AI › Setări și consum.' }}</p></section>
</div>
@if ($digests->count())
  <div class="fp-digests">
    <table class="fp-table">
      <thead><tr><th>Data</th><th>Județ</th><th>Firme noi</th><th>Site-uri citite</th><th>E-mailuri găsite</th><th>Sugerate</th><th>Trimise după aprobare</th><th>E-mail</th></tr></thead>
      <tbody>
        @foreach ($digests as $d)
          @php $props = $d->proposals; @endphp
          <tr>
            <td>{{ $d->created_at->timezone('Europe/Bucharest')->format('d.m.Y H:i') }}</td>
            <td>{{ $d->county }}</td>
            <td>{{ $d->added }}</td>
            <td>{{ $d->sites_checked }}</td>
            <td>{{ $d->emails_found }}</td>
            <td>{{ count($d->proposal_ids ?? []) }}</td>
            <td>{{ $props->where('status', 'sent')->count() }}@if ($r = $props->where('status', 'rejected')->count()) · {{ $r }} respinse @endif</td>
            <td>{{ $d->sent_at ? 'trimis' : 'netrimis' }}@if ($d->error)<br><small>{{ \Illuminate\Support\Str::limit($d->error, 140) }}</small>@endif</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif
