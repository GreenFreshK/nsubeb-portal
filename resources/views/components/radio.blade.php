@props(['name', 'label', 'options' => [], 'selected' => null])
<fieldset><legend>{{ $label }}</legend>@foreach($options as $value => $text)<label><input type="radio" name="{{ $name }}" value="{{ $value }}" @checked((string) old($name, $selected) === (string) $value)>{{ $text }}</label>@endforeach</fieldset>
