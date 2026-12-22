@props(['label', 'value' => null, 'icon' => 'chart-column', 'href' => null, 'sub' => null, 'color' => 'blue'])
@php $tag = $href ? 'a' : 'div'; $pending = $value === null; @endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->class(['stat', 'stat-'.$color, 'pending' => $pending]) }}>
<span class="stat-icon" aria-hidden="true"><x-icon :name="$icon"/></span>
<span class="stat-body"><span class="stat-label">{{ $label }}</span>
<strong>{{ $pending ? ($sub ?? 'Not yet available') : (is_numeric($value) ? number_format($value) : $value) }}</strong>
@if($sub && ! $pending)<span class="sub">{{ $sub }}</span>@endif</span>
</{{ $tag }}>
