@props(['label', 'value', 'color' => 'blue', 'href' => null])
@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->class(['tile', 'tile-'.$color]) }}><span>{{ $label }}</span><strong>{{ is_numeric($value) ? number_format($value) : $value }}</strong></{{ $tag }}>
