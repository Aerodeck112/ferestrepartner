{{-- text-like field with label, hint and server error. $name, $label, $type, $required, $ph, $auto, $hint, $attrs --}}
@php $id = 'f-'.str_replace(['[', ']', '.'], '-', $name); $err = $errors->first($name); @endphp
<div @class(['field', 'field--error' => $err, $class ?? null])>
  <label for="{{ $id }}">{{ $label }}@if ($required ?? false)<span class="req" aria-hidden="true"> *</span>@endif</label>
  @if (($type ?? 'text') === 'textarea')
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows ?? 5 }}" @if ($ph ?? null) placeholder="{{ $ph }}" @endif @required($required ?? false)
      maxlength="5000" @if ($err) aria-invalid="true" @endif aria-describedby="{{ $id }}-err">{{ old($name) }}</textarea>
  @else
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" value="{{ old($name, $value ?? null) }}" @if ($ph ?? null) placeholder="{{ $ph }}" @endif
      @if ($auto ?? null) autocomplete="{{ $auto }}" @endif @required($required ?? false) {!! $attrs ?? '' !!}
      @if ($err) aria-invalid="true" @endif aria-describedby="{{ $id }}-err">
  @endif
  <p class="field__error" id="{{ $id }}-err" data-error-for="{{ $name }}">{{ $err }}</p>
</div>
