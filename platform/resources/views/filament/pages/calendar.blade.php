@php
  $weeks = $this->getWeeks();
  $first = $this->first();
  $tz = 'Europe/Bucharest';
  $days = ['Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă', 'Duminică'];
  $types = \App\Models\LeadTask::TYPES;
  $appointments = \App\Models\LeadTask::APPOINTMENTS;
  $empty = collect($weeks)->flatten(1)->every(fn ($d) => ! $d['in'] || ($d['tasks']->isEmpty() && $d['installs']->isEmpty()));
@endphp
<x-filament-panels::page>
  <div class="fp-board-tools fp-cal-tools">
    <div class="fp-cal-nav" role="group" aria-label="Lună">
      <button type="button" class="fp-btn" wire:click="shift(-1)" aria-label="Luna anterioară">‹</button>
      <h2 class="fp-cal-month" aria-live="polite">{{ \Illuminate\Support\Str::ucfirst($first->locale('ro')->isoFormat('MMMM YYYY')) }}</h2>
      <button type="button" class="fp-btn" wire:click="shift(1)" aria-label="Luna următoare">›</button>
      <button type="button" class="fp-btn" wire:click="today">Azi</button>
    </div>
    <label class="fp-field">
      <span class="fp-field__label">Ale cui</span>
      <select class="fp-control" wire:model.live="owner">
        <option value="me">Ale mele</option>
        <option value="">Toată echipa</option>
        @foreach ($this->getOwners() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
      </select>
    </label>
    <label class="fp-check"><input type="checkbox" wire:model.live="appointments"> Doar programări (măsurători, întâlniri, montaje)</label>
    <label class="fp-check"><input type="checkbox" wire:model.live="showDone"> Arată și cele făcute</label>
  </div>

  <div class="fp-cal" wire:loading.class="is-busy">
    <div class="fp-cal__head" aria-hidden="true">@foreach ($days as $d)<span>{{ $d }}</span>@endforeach</div>
    @foreach ($weeks as $week)
      <div class="fp-cal__week">
        @foreach ($week as $day)
          @php $has = $day['tasks']->isNotEmpty() || $day['installs']->isNotEmpty(); @endphp
          <section @class(['fp-day', 'is-out' => ! $day['in'], 'is-today' => $day['today'], 'is-weekend' => $day['weekend'], 'is-empty' => ! $has])
                   aria-label="{{ $day['date']->locale('ro')->isoFormat('dddd, D MMMM') }}">
            <h3 class="fp-day__n"><span class="fp-day__dow">{{ $day['date']->locale('ro')->isoFormat('ddd') }}</span> {{ $day['date']->day }}<span class="fp-day__mon"> {{ $day['date']->locale('ro')->isoFormat('MMM') }}</span></h3>
            <ul class="fp-day__list">
              @foreach ($day['installs'] as $p)
                <li class="fp-ev fp-ev--install">
                  <a href="{{ $this->projectUrl($p) }}" class="fp-ev__link"><span class="fp-ev__time">Montaj</span> {{ $p->name }}</a>
                </li>
              @endforeach
              @foreach ($day['tasks'] as $t)
                @php $about = $t->about(); @endphp
                <li @class(['fp-ev', 'fp-ev--appt' => in_array($t->type, $appointments, true), 'is-done' => $t->done_at, 'is-late' => $t->isOverdue()])>
                  @if ($this->canEdit($t))
                    <input type="checkbox" class="fp-ev__check" @checked($t->done_at) wire:click="toggleDone({{ $t->id }})"
                           aria-label="{{ $t->done_at ? 'Redeschide' : 'Marchează ca făcută' }}: {{ $t->title }}">
                  @endif
                  <a href="{{ $this->taskUrl($t) }}" class="fp-ev__link" title="{{ $types[$t->type] ?? '' }}{{ $t->location ? ' · '.$t->location : '' }}{{ $about ? ' · '.$about[0] : '' }}">
                    <span class="fp-ev__time">{{ $t->due_at->timezone($tz)->format('H:i') }}</span> {{ $t->title }}
                    @if ($this->owner !== 'me' && $t->assignee)<span class="fp-ev__who">{{ $t->assignee->name }}</span>@endif
                  </a>
                </li>
              @endforeach
            </ul>
          </section>
        @endforeach
      </div>
    @endforeach
  </div>
  @if ($empty)
    <p class="fp-board-hint">Nicio sarcină sau programare în această lună{{ $this->owner === 'me' ? ' pentru tine' : '' }}. Adaugă una cu „Programare nouă” sau din fișa unei solicitări.</p>
  @endif
  <p class="fp-cal-legend"><span class="fp-ev fp-ev--appt">Programare</span> <span class="fp-ev">Sarcină</span> <span class="fp-ev fp-ev--install">Montaj (din proiecte)</span> <span class="fp-ev is-late">Întârziată</span></p>
</x-filament-panels::page>
