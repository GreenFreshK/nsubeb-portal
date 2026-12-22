@props(['title' => null])
<section {{ $attributes->class(['card']) }}>
@if($title || isset($actions))<div class="card-header">@if($title)<h2>{{ $title }}</h2>@endif @isset($actions)<div class="page-actions">{{ $actions }}</div>@endisset</div>@endif
{{ $slot }}
</section>
