@props(['label', 'icon' => 'plus', 'href', 'items' => []])
{{-- items: list of [href, icon, title, subtitle] --}}
<div class="split">
<a class="btn" href="{{ $href }}"><x-icon :name="$icon"/>{{ $label }}</a>
<details class="menu" data-menu><summary aria-label="More {{ strtolower($label) }} options"><x-icon name="chevron-down"/></summary>
<div class="menu-panel">@foreach($items as [$url, $itemIcon, $title, $subtitle])<a href="{{ $url }}"><x-icon :name="$itemIcon"/><span><strong>{{ $title }}</strong><small class="muted">{{ $subtitle }}</small></span></a>@endforeach</div></details>
</div>
