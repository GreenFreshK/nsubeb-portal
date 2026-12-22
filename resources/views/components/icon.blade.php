@props(['name', 'size' => null])
<svg {{ $attributes->class(['icon', 'icon-lg' => $size === 'lg']) }} aria-hidden="true" focusable="false"><use href="/vendor/lucide/icons.svg#{{ $name }}"></use></svg>
