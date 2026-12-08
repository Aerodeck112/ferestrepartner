{{-- error summary (server-side or filled by forms.js) --}}
<div class="form-alert" role="alert" tabindex="-1" data-form-alert @if (! $errors->any()) hidden @endif>
  <p>{{ $errors->first('form') ?: __('forms.error_summary') }}</p>
</div>
