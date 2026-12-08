@php
  $flagLabels = ['blocked_figures' => 'Răspuns înlocuit: conținea cifre (preț, termen, garanție sau valoare tehnică) care nu apar în sursele aprobate',
    'refused' => 'Furnizorul AI a refuzat să răspundă', 'empty' => 'Răspuns gol', 'injection_attempt' => 'Mesaj care încearcă să schimbe regulile asistentului'];
@endphp
<div class="fp-panel">
  <p class="fp-board-hint" style="margin:0 0 1rem">
    Limba: {{ strtoupper($c->locale) }} · Pagina: {{ $c->page ?: '—' }} · Rezultat: {{ \App\Models\AiConversation::STATUSES[$c->status] ?? $c->status }}
    @if ($c->lead) · Solicitare: <a class="underline" href="{{ \App\Filament\Resources\Leads\LeadResource::getUrl('edit', ['record' => $c->lead]) }}">{{ $c->lead->reference }}</a>@endif
    @can('ai.manage') · Tokeni: {{ number_format($c->input_tokens, 0, ',', '.') }} intrare, {{ number_format($c->output_tokens, 0, ',', '.') }} ieșire · cost estimat ${{ number_format((float) $c->cost, 4, ',', '.') }}@endcan
  </p>
  <div class="fp-ai-chat">
    @foreach ($c->items as $m)
      <div class="fp-ai-chat__msg fp-ai-chat__msg--{{ $m->role }}">@if ($m->role === 'assistant')<div class="fp-ai-chat__md">{!! \App\Support\SafeMarkdown::render($m->content) !!}</div>@else{{ $m->content }}@endif
        @if ($m->role !== 'event')<span class="fp-ai-chat__meta">{{ $m->role === 'user' ? 'Vizitator' : 'Partner AI' }} · {{ $m->created_at->timezone('Europe/Bucharest')->format('H:i') }}
          @if ($m->sources) · surse: {{ collect($m->sources)->pluck('title')->unique()->take(4)->implode('; ') }}@endif
          @if ($m->actions) · a propus: {{ collect($m->actions)->pluck('type')->map(fn ($t) => $t === 'quote' ? 'cerere de ofertă' : 'transfer la echipă')->implode(', ') }}@endif
        </span>@endif
        @foreach ((array) ($m->flags['codes'] ?? $m->flags ?? []) as $f)
          @if (is_string($f))<span class="fp-ai-chat__flag">{{ $flagLabels[$f] ?? $f }}</span>@endif
        @endforeach
        @if (! empty($m->flags['review']))
          <span class="fp-ai-chat__meta"><strong>Răspunsul inițial (nevăzut de vizitator):</strong> {{ $m->flags['review']['original'] ?? '' }}<br>Cifre nesusținute: {{ implode(', ', $m->flags['review']['figures'] ?? []) }}</span>
        @endif
      </div>
    @endforeach
  </div>
</div>
