@php
  $board = $this->getBoard();
  $canMove = $this->canMove();
  $tz = 'Europe/Bucharest';
  $money = fn ($v) => number_format($v, 0, ',', '.').' lei';
@endphp
<x-filament-panels::page>
  <div class="fp-board-tools" role="search">
    <label class="fp-field fp-field--grow">
      <span class="fp-field__label">Caută</span>
      <input type="search" class="fp-control" wire:model.live.debounce.400ms="search" placeholder="Nume, nr. cerere, firmă, localitate, telefon">
    </label>
    <label class="fp-field">
      <span class="fp-field__label">Responsabil</span>
      <select class="fp-control" wire:model.live="owner">
        <option value="">Toți</option>
        <option value="me">Ale mele</option>
        <option value="none">Nealocate</option>
        @foreach ($this->getOwners() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
      </select>
    </label>
    <label class="fp-field">
      <span class="fp-field__label">Tip</span>
      <select class="fp-control" wire:model.live="type">
        <option value="">Toate</option>
        @foreach (\App\Models\Lead::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
      </select>
    </label>
    <label class="fp-field">
      <span class="fp-field__label">Prioritate</span>
      <select class="fp-control" wire:model.live="priority">
        <option value="">Toate</option>
        @foreach (\App\Models\Lead::PRIORITIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
      </select>
    </label>
  </div>

  <p class="fp-board-hint">
    @if ($canMove) Trage un card în altă coloană sau alege etapa din lista de pe card. „Finalizat” și „Pierdut” arată ultimele 60 de zile.
    @else Ai acces doar la vizualizare. @endif
  </p>

  <div class="fp-board" wire:loading.class="is-busy"
       x-data="{
         can: @js($canMove), drag: null,
         start(e) { if (!this.can) return; this.drag = e.target.closest('[data-id]'); this.drag.classList.add('is-dragging'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', this.drag.dataset.id); },
         end() { this.drag?.classList.remove('is-dragging'); this.drag = null; this.$root.querySelectorAll('.is-over').forEach(c => c.classList.remove('is-over')); },
         over(e) {
           if (!this.drag) return;
           const col = e.currentTarget; col.classList.add('is-over');
           const list = col.querySelector('[data-list]');
           const after = [...list.querySelectorAll('[data-id]:not(.is-dragging)')].find(c => e.clientY < c.getBoundingClientRect().top + c.offsetHeight / 2);
           after ? list.insertBefore(this.drag, after) : list.appendChild(this.drag);
         },
         leave(e) { if (!e.currentTarget.contains(e.relatedTarget)) e.currentTarget.classList.remove('is-over'); },
         drop(e) {
           if (!this.drag) return;
           const col = e.currentTarget, id = Number(this.drag.dataset.id);
           const order = [...col.querySelectorAll('[data-list] [data-id]')].map(c => Number(c.dataset.id));
           this.end();
           $wire.move(id, col.dataset.stage, order);
         },
       }">
    @foreach ($board as $stage => $col)
      <section class="fp-col fp-col--{{ $stage }}" data-stage="{{ $stage }}" aria-labelledby="col-{{ $stage }}"
               x-on:dragover.prevent="over($event)" x-on:dragleave="leave($event)" x-on:drop.prevent="drop($event)">
        <header class="fp-col__head">
          <h2 id="col-{{ $stage }}" class="fp-col__title">{{ $col['label'] }}</h2>
          <span class="fp-col__count" aria-label="{{ $col['count'] }} solicitări">{{ $col['count'] }}</span>
          @if ($col['value'] > 0)<p class="fp-col__value">{{ $money($col['value']) }}</p>@endif
        </header>
        <ol class="fp-col__list" data-list>
          @foreach ($col['leads'] as $l)
            @php
              $pieces = $l->type === 'configurator' ? (int) collect($l->items ?? [])->sum('qty') : (int) $l->openings;
              $days = (int) floor(($l->stage_changed_at ?? $l->created_at)->diffInDays(now()));
            @endphp
            <li class="fp-card fp-card--{{ $l->priority }}" data-id="{{ $l->id }}" wire:key="lead-{{ $l->id }}"
                @if ($canMove) draggable="true" x-on:dragstart="start($event)" x-on:dragend="end()" @endif>
              <div class="fp-card__top">
                <span class="fp-card__ref">{{ $l->reference }}</span>
                @if ($l->score !== null)<span class="fp-card__score fp-card__score--{{ \App\Support\LeadScore::color($l->score) }}" title="Scor orientativ">{{ $l->score }}</span>@endif
              </div>
              <a class="fp-card__name" href="{{ route('filament.admin.resources.leads.view', $l) }}">{{ $l->name }}</a>
              <p class="fp-card__meta">
                {{ \App\Models\Lead::TYPES[$l->type] ?? $l->type }}@if ($pieces) · {{ $pieces }} {{ $pieces === 1 ? 'element' : 'elemente' }}@endif
                @if ($l->company)<br>{{ $l->company }}@endif
                @if ($l->city)<br>{{ $l->city }}@endif
              </p>
              @if ($l->tags)
                <p class="fp-card__tags">@foreach ($l->tags as $tag)<span>{{ $tag }}</span>@endforeach</p>
              @endif
              <div class="fp-card__foot">
                <span title="În această etapă de {{ $days }} {{ $days === 1 ? 'zi' : 'zile' }}" @class(['fp-card__age', 'is-late' => $stage === 'new' && $l->created_at->lt(now()->subHours(max(1, (int) \App\Models\Setting::get('leads', 'alert_new_hours', 4))))])>
                  {{ $days === 0 ? 'azi' : ($days === 1 ? '1 zi' : $days.' zile') }}
                </span>
                @if ($l->estimated_value)<span class="fp-card__value">{{ $money((float) $l->estimated_value) }}</span>@endif
                <span class="fp-card__owner" title="{{ $l->assignee?->name ?? 'Nealocată' }}">{{ $l->assignee ? collect(explode(' ', $l->assignee->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') : '—' }}</span>
              </div>
              @if ($canMove)
                <label class="fp-card__move">
                  <span class="fp-sr">Mută {{ $l->name }} în etapa</span>
                  <select class="fp-control fp-control--sm" x-on:change="$wire.move({{ $l->id }}, $event.target.value)">
                    @foreach (\App\Filament\Pages\Kanban::COLUMNS as $s)<option value="{{ $s }}" @selected($s === $stage)>{{ \App\Models\Lead::STATUSES[$s] }}</option>@endforeach
                  </select>
                </label>
              @endif
            </li>
          @endforeach
        </ol>
        @if ($col['more'])
          <a class="fp-col__more" href="{{ route('filament.admin.resources.leads.index') }}?filters[status][values][0]={{ $stage }}">încă {{ $col['more'] }} în listă</a>
        @elseif (! $col['count'])
          <p class="fp-col__empty">Nicio solicitare</p>
        @endif
      </section>
    @endforeach
  </div>
</x-filament-panels::page>
