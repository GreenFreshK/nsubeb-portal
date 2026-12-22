@props(['variant' => 'primary', 'icon' => null, 'href' => null, 'type' => 'submit', 'size' => null])
@php $classes = ['btn', 'btn-'.$variant => $variant !== 'primary', 'btn-sm' => $size === 'sm']; @endphp
@if($href)<a href="{{ $href }}" {{ $attributes->class($classes) }}>@if($icon)<x-icon :name="$icon"/>@endif{{ $slot }}</a>
@else<button type="{{ $type }}" {{ $attributes->class($classes) }}>@if($icon)<x-icon :name="$icon"/>@endif{{ $slot }}</button>@endif
