{{-- Shared by the quote form and the configurator (brief §12): project stage, timeline, indicative budget. --}}
<div class="form-grid">
  <div class="field">
    <label for="f-project_stage">{{ __('forms.project_stage') }}</label>
    <select id="f-project_stage" name="project_stage">
      <option value="">{{ __('forms.choose') }}</option>
      @foreach (\App\Models\Lead::PROJECT_STAGES as $k)<option value="{{ $k }}" @selected(old('project_stage') === $k)>{{ __("forms.options.project_stages.$k") }}</option>@endforeach
    </select>
  </div>
  <div class="field">
    <label for="f-budget">{{ __('forms.budget') }}</label>
    <select id="f-budget" name="budget" aria-describedby="f-budget-hint">
      <option value="">{{ __('forms.choose') }}</option>
      @foreach (\App\Models\Lead::BUDGETS as $k)<option value="{{ $k }}" @selected(old('budget') === $k)>{{ __("forms.options.budgets.$k") }}</option>@endforeach
    </select>
    <p class="field__hint" id="f-budget-hint">{{ __('forms.budget_hint') }}</p>
  </div>
</div>
<fieldset class="field group">
  <legend>{{ __('forms.timeline') }}</legend>
  <div class="chips">
    @foreach (config('configurator.timelines') as $k)
      <label class="chip"><input type="radio" name="timeline" value="{{ $k }}" @checked(old('timeline') === $k)><span>{{ __("configurator.options.timelines.$k") }}</span></label>
    @endforeach
  </div>
</fieldset>
