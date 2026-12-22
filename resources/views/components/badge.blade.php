@props(['type' => null])
<span {{ $attributes->class(['badge', 'badge-'.$type => $type]) }}>{{ $slot }}</span>
