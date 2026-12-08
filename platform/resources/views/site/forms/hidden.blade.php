{{-- shared hidden fields: CSRF, language, page, signed render time, honeypot --}}
@csrf
<input type="hidden" name="locale" value="{{ app()->getLocale() }}">
<input type="hidden" name="source_page" value="{{ $seo->canonical }}">
<input type="hidden" name="ts" value="{{ \App\Http\Controllers\LeadController::formToken() }}">
<div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
