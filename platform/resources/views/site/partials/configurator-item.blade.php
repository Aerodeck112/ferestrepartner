{{-- One configurator element. $i = index (or "__I__" inside the <template>), $opt = Configurator::options().
     Without JavaScript this is a complete form for one element; configurator.js adds the drawing, filtering and more elements. --}}
@php
  $n = is_int($i) ? $i + 1 : '__N__';
  $name = fn ($f) => "items[$i][$f]";
  $id = fn ($f) => "cfg-$i-$f";
  $kind0 = 'window'; $k0 = $opt['kinds'][$kind0];
@endphp
<fieldset class="cfg-item is-open" data-item>
  <legend class="cfg-item__head">
    <span class="cfg-item__n" data-item-title>{{ __('configurator.item_n', ['n' => $n]) }}</span>
    <span class="cfg-item__desc" data-item-desc></span>
  </legend>
  <div class="cfg-item__mini" data-item-mini aria-hidden="true"></div>
  <div class="cfg-item__actions" data-item-actions hidden>
    <button type="button" class="link-btn" data-item-edit>{{ __('configurator.edit') }}</button>
    <button type="button" class="link-btn" data-item-dup>{{ __('configurator.duplicate') }}</button>
    <button type="button" class="link-btn link-btn--danger" data-item-remove>{{ __('configurator.remove') }}</button>
  </div>

  <div class="cfg-item__body" data-item-body>
    <figure class="cfg-drawing">
      <div class="cfg-drawing__svg" data-drawing></div>
      <figcaption>{{ __('configurator.drawing_note') }} <span data-drawing-hint hidden>{{ __('configurator.drawing_hint') }}</span></figcaption>
    </figure>

    <div class="cfg-fields">
      <fieldset class="field group">
        <legend>{{ __('configurator.kind') }}</legend>
        <div class="chips">
          @foreach ($opt['kinds'] as $key => $k)
            <label class="chip"><input type="radio" name="{{ $name('kind') }}" value="{{ $key }}" data-f="kind" @checked($key === $kind0)><span>{{ $k['label'] }}</span></label>
          @endforeach
        </div>
      </fieldset>

      <fieldset class="field group">
        <legend>{{ __('configurator.material') }}</legend>
        <div class="chips">
          @foreach ($opt['materials'] as $key => $label)
            <label class="chip"><input type="radio" name="{{ $name('material') }}" value="{{ $key }}" data-f="material" @checked($key === 'pvc')><span>{{ $label }}</span></label>
          @endforeach
        </div>
      </fieldset>

      <div class="form-grid">
        <div class="field">
          <label for="{{ $id('system') }}">{{ __('configurator.system') }}</label>
          <select id="{{ $id('system') }}" name="{{ $name('system') }}" data-f="system">
            <option value="unsure">{{ __('configurator.system_unsure') }}</option>
            @foreach ($opt['systems'] as $key => $s)<option value="{{ $key }}">{{ $s['label'] }}</option>@endforeach
          </select>
          <a class="field__hint cfg-syslink" data-system-link href="#" target="_blank" rel="noopener" hidden>{{ __('configurator.system_details') }}</a>
        </div>
        <div class="field" data-sliding-field hidden>
          <label for="{{ $id('sliding_type') }}">{{ __('configurator.sliding_type') }}</label>
          <select id="{{ $id('sliding_type') }}" name="{{ $name('sliding_type') }}" data-f="sliding_type">
            <option value="">{{ __('forms.choose') }}</option>
            @foreach ($opt['sliding_types'] as $key => $s)<option value="{{ $key }}" data-materials="{{ implode(' ', $s['materials']) }}">{{ $s['label'] }}</option>@endforeach
          </select>
        </div>
      </div>

      <div class="cfg-dims">
        <div class="field">
          <label for="{{ $id('width') }}">{{ __('configurator.width') }} <span class="cfg-unit">({{ __('configurator.mm') }})</span><span class="req" aria-hidden="true"> *</span></label>
          <input id="{{ $id('width') }}" name="{{ $name('width') }}" type="number" inputmode="numeric" required data-f="width"
                 min="{{ $opt['limits']['width'][0] }}" max="{{ $opt['limits']['width'][1] }}" step="1" value="{{ $k0['size'][0] }}" aria-describedby="{{ $id('width') }}-err {{ $id('size') }}-hint">
          <p class="field__error" id="{{ $id('width') }}-err" data-error-for="{{ $name('width') }}"></p>
        </div>
        <span class="cfg-dims__x" aria-hidden="true">×</span>
        <div class="field">
          <label for="{{ $id('height') }}">{{ __('configurator.height') }} <span class="cfg-unit">({{ __('configurator.mm') }})</span><span class="req" aria-hidden="true"> *</span></label>
          <input id="{{ $id('height') }}" name="{{ $name('height') }}" type="number" inputmode="numeric" required data-f="height"
                 min="{{ $opt['limits']['height'][0] }}" max="{{ $opt['limits']['height'][1] }}" step="1" value="{{ $k0['size'][1] }}" aria-describedby="{{ $id('height') }}-err {{ $id('size') }}-hint">
          <p class="field__error" id="{{ $id('height') }}-err" data-error-for="{{ $name('height') }}"></p>
        </div>
        <div class="field cfg-dims__qty">
          <label for="{{ $id('qty') }}">{{ __('configurator.qty') }}<span class="req" aria-hidden="true"> *</span></label>
          <input id="{{ $id('qty') }}" name="{{ $name('qty') }}" type="number" inputmode="numeric" required data-f="qty"
                 min="{{ $opt['limits']['qty'][0] }}" max="{{ $opt['limits']['qty'][1] }}" step="1" value="1" aria-describedby="{{ $id('qty') }}-err">
          <p class="field__error" id="{{ $id('qty') }}-err" data-error-for="{{ $name('qty') }}"></p>
        </div>
        <p class="field__hint cfg-dims__hint" id="{{ $id('size') }}-hint">{{ __('configurator.size_hint') }}</p>
      </div>

      <fieldset class="field group cfg-sashes">
        <legend><span data-sash-label data-sashes="{{ __('configurator.sashes') }}" data-panels="{{ __('configurator.panels') }}">{{ __('configurator.sashes') }}</span></legend>
        <div class="cfg-count">
          <button type="button" class="cfg-count__btn" data-sash-minus aria-label="−">−</button>
          <input type="number" name="{{ $name('sash_count') }}" value="{{ $k0['default_sashes'] }}" min="1" max="7" data-f="sash_count" aria-label="{{ __('configurator.sashes') }}">
          <button type="button" class="cfg-count__btn" data-sash-plus aria-label="+">+</button>
        </div>
        <div class="cfg-sash-list" data-sash-list>
          @for ($s = 0; $s < 4; $s++)
            <div class="field cfg-sash" data-sash-row>
              <label for="{{ $id('sash'.$s) }}" data-sash-name data-sash="{{ __('configurator.sash_n', ['n' => '{n}']) }}" data-panel="{{ __('configurator.panel_n', ['n' => '{n}']) }}">{{ __('configurator.sash_n', ['n' => $s + 1]) }}</label>
              <select id="{{ $id('sash'.$s) }}" name="items[{{ $i }}][sashes][]" data-f="sash">
                @foreach ($opt['openings'] as $key => $label)<option value="{{ $key }}" @selected($key === ($s === 0 ? 'turn_left' : 'tilt_turn_right'))>{{ $label }}</option>@endforeach
              </select>
            </div>
          @endfor
        </div>
      </fieldset>

      <div class="cfg-colors">
        @foreach (['color_in', 'color_out'] as $side)
          <fieldset class="field group">
            <legend>{{ __('configurator.'.$side) }}: <span class="cfg-color-name" data-color-name="{{ $side }}">{{ $opt['colors']['white']['label'] }}</span></legend>
            <div class="swatches">
              @foreach ($opt['colors'] as $key => $c)
                <label class="swatch" title="{{ $c['label'] }}">
                  <input type="radio" name="{{ $name($side) }}" value="{{ $key }}" data-f="{{ $side }}" @checked($key === 'white')>
                  <span class="swatch__chip swatch__chip--{{ $key }}" aria-hidden="true"></span><span class="swatch__label">{{ $c['label'] }}</span>
                </label>
              @endforeach
            </div>
          </fieldset>
        @endforeach
      </div>

      <fieldset class="field group">
        <legend>{{ __('configurator.glazing') }}</legend>
        <div class="chips">
          @foreach ($opt['glazing'] as $key => $label)
            <label class="chip"><input type="radio" name="{{ $name('glazing') }}" value="{{ $key }}" data-f="glazing" @checked($key === 'unsure')><span>{{ $label }}</span></label>
          @endforeach
        </div>
      </fieldset>
      <fieldset class="field group">
        <legend>{{ __('configurator.glass_features') }}</legend>
        <div class="chips">
          @foreach ($opt['glass_features'] as $key => $label)
            <label class="chip"><input type="checkbox" name="items[{{ $i }}][glass][]" value="{{ $key }}" data-f="glass"><span>{{ $label }}</span></label>
          @endforeach
        </div>
      </fieldset>
      <fieldset class="field group">
        <legend>{{ __('configurator.accessories') }}</legend>
        <div class="chips">
          @foreach ($opt['accessories'] as $key => $label)
            <label class="chip"><input type="checkbox" name="items[{{ $i }}][accessories][]" value="{{ $key }}" data-f="accessories"><span>{{ $label }}</span></label>
          @endforeach
        </div>
      </fieldset>
      <div class="field">
        <label for="{{ $id('notes') }}">{{ __('configurator.item_notes') }}</label>
        <input id="{{ $id('notes') }}" name="{{ $name('notes') }}" type="text" maxlength="500" placeholder="{{ __('configurator.item_notes_ph') }}" data-f="notes">
      </div>
      <div class="cfg-item__foot" data-item-foot hidden>
        <button type="button" class="btn" data-item-done>{{ __('configurator.done') }}</button>
      </div>
    </div>
  </div>
</fieldset>
