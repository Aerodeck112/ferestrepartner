@php
  $levels = \App\Models\SeoAudit::LEVELS;
  $groups = collect($audit->issues)->groupBy('level');
@endphp
<div class="fp-seo">
  <dl class="fp-seo__facts">
    <div><dt>Scor intern</dt><dd>{{ $audit->score }} / 100</dd></div>
    <div><dt>Titlu</dt><dd>{{ $audit->title ?: '—' }}</dd></div>
    <div><dt>Descriere Google</dt><dd>{{ $audit->description ?: '—' }}</dd></div>
    <div><dt>În Google</dt><dd>{{ $audit->indexable ? 'da' : 'nu (noindex)' }} · {{ $audit->words }} cuvinte · {{ $audit->inbound === 1 ? '1 pagină are' : $audit->inbound.' pagini au' }} link aici</dd></div>
  </dl>
  @forelse (['critical', 'warning', 'notice', 'info'] as $level)
    @continue(! $groups->has($level))
    <h3 class="fp-seo__level fp-seo__level--{{ $level }}">{{ $levels[$level] }} ({{ $groups[$level]->count() }})</h3>
    <ul class="fp-seo__issues">
      @foreach ($groups[$level] as $i)
        <li>
          <strong>{{ \App\Models\SeoAudit::CODES[$i['code']] ?? $i['code'] }}</strong> — {{ $i['message'] }}
          @if ($i['detail'])
            <ul class="fp-seo__detail">@foreach ($i['detail'] as $d)<li>{{ $d }}</li>@endforeach</ul>
          @endif
        </li>
      @endforeach
    </ul>
  @empty
  @endforelse
  @if (! $audit->issues)
    <p>Nicio problemă găsită de verificările interne.</p>
  @endif
  <p class="fp-seo__note">Verificat {{ $audit->checked_at?->format('d.m.Y H:i') }}. Scorul intern nu e scorul Lighthouse și nu garantează poziția în Google.</p>
</div>
