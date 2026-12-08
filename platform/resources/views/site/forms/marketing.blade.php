{{-- Optional marketing consent, separate from the privacy consent and never pre-ticked (GDPR, brief §12). --}}
<div class="check-line check-line--optional">
  <input type="checkbox" id="f-marketing" name="marketing" value="1" @checked(old('marketing'))>
  <label for="f-marketing">{{ __('forms.marketing') }}</label>
</div>
