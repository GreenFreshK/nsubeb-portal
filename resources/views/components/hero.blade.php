@props(['title', 'subtitle' => null, 'initials' => null, 'logo' => null, 'chips' => []])
<section {{ $attributes->class(['hero']) }}>
<span class="hero-logo" aria-hidden="true">@if($logo)<img src="{{ $logo }}" alt="">@else{{ $initials }}@endif</span>
<div><h1>{{ $title }}</h1>@if($subtitle)<p><x-icon name="map-pin" class="icon-sm"/> {{ $subtitle }}</p>@endif
@foreach($chips as $chip)<span class="chip">{{ $chip }}</span>@endforeach
{{ $slot }}</div>
</section>
