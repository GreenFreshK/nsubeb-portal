@props(['name', 'label', 'options' => [], 'selected' => null, 'placeholder' => null])
@php $id = 'f-'.str_replace(['[', ']'], ['-', ''], $name); $error = $errors->first($name); $current = old($name, $selected); @endphp
<label for="{{ $id }}">{{ $label }}
<select id="{{ $id }}" name="{{ $name }}" @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif {{ $attributes }}>
@if($placeholder)<option value="">{{ $placeholder }}</option>@endif
@foreach($options as $value => $text)<option value="{{ $value }}" @selected((string) $current === (string) $value)>{{ $text }}</option>@endforeach
</select></label>
@if($error)<span class="field-error" id="{{ $id }}-error">{{ $error }}</span>@endif
