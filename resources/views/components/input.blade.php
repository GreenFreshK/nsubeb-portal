@props(['name', 'label', 'type' => 'text', 'value' => null, 'help' => null])
@php $id = $attributes->get('id', 'f-'.str_replace(['[', ']'], ['-', ''], $name)); $error = $errors->first($name); @endphp
<label for="{{ $id }}">{{ $label }}
<input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}" @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif {{ $attributes->except('id') }}>
</label>
@if($help)<span class="help">{{ $help }}</span>@endif
@if($error)<span class="field-error" id="{{ $id }}-error">{{ $error }}</span>@endif
