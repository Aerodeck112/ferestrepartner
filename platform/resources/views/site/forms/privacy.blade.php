@php $privacy = $sysPages['legal.politica-de-confidentialitate']['url'] ?? null; $err = $errors->first('privacy'); @endphp
<div @class(['check-line', 'field--error' => $err])>
  <input type="checkbox" id="f-privacy" name="privacy" value="1" required @checked(old('privacy')) aria-describedby="f-privacy-err">
  <label for="f-privacy">{!! __('forms.privacy_'.$kind, ['link' => $privacy ? '<a href="'.e($privacy).'" target="_blank" rel="noopener">'.e(__('forms.privacy_link')).'</a>' : e(__('forms.privacy_link'))]) !!}</label>
  <p class="field__error" id="f-privacy-err" data-error-for="privacy">{{ $err }}</p>
</div>
