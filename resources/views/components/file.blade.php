@props(['name', 'label', 'accept' => null, 'help' => null])
@php $id = 'f-'.$name; $error = $errors->first($name); @endphp
<label for="{{ $id }}">{{ $label }}<input id="{{ $id }}" type="file" name="{{ $name }}" @if($accept) accept="{{ $accept }}" @endif @if($error) aria-invalid="true" @endif {{ $attributes }}></label>
@if($help)<span class="help">{{ $help }}</span>@endif
@if($error)<span class="field-error">{{ $error }}</span>@endif
