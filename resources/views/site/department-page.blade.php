{{-- One department in full. $v: the published entry, $head: who leads it. --}}
@php $parts = $v->parts(); $intro = array_shift($parts); $back = $v->cover() ?? $header?->cover(); $phone = trim(explode(',', $office->options['phone'] ?? '')[0]); @endphp
<section class="banner dept-top">@if($back)<img src="/media/{{ $back->key }}" alt="">@endif<div class="wrap"><p class="crumbs"><a href="/">Home</a><span aria-hidden="true">/</span><a href="/departments">Departments and units</a></p>
<span class="badge"><x-site-icon :i="$v->options['icon'] ?? 'building-2'"/></span><h1>{{ $v->title }}</h1><p>{{ $v->summary }}</p></div></section>
<div class="wrap band dept-page"><div class="dept-main">
@if($intro['html'])<div class="rich dept-intro">{!! $intro['html'] !!}</div>@endif
@foreach($parts as $part)
@if($part['items'] && $part['items'][0][1] !== '')<section><h2>{{ $part['title'] }}</h2><ul class="duties">@foreach($part['items'] as [$name, $words])<li><span class="tick"><x-site-icon i="check"/></span><div><h3>{{ $name }}</h3><p>{{ $words }}</p></div></li>@endforeach</ul></section>
@elseif($part['items'])<section class="ask"><h2>{{ $part['title'] }}</h2><ul>@foreach($part['items'] as [$name])<li><x-site-icon i="check"/>{{ $name }}</li>@endforeach</ul><div class="acts"><a class="btn btn-gold" href="/chat"><x-site-icon i="message-circle"/>Ask us now</a>@if($phone)<a class="btn btn-line" href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}"><x-site-icon i="phone"/>{{ $phone }}</a>@endif</div></section>
@else<section class="told"><h2>{{ $part['title'] }}</h2><div class="rich">{!! $part['html'] !!}</div></section>@endif
@endforeach</div>
<aside class="dept-side">@if($head)<div class="lead-card">@include('site.person', ['v' => $head])<a class="more" href="/read/{{ $head->entry->slug }}">View profile<x-site-icon i="arrow-right"/></a></div>@endif
@if($office)<div class="where"><h2>Find the department</h2>@if($office->options['address'] ?? null)<p><x-site-icon i="map-pin"/><span>{{ $office->options['address'] }}</span></p>@endif @if($phone)<p><x-site-icon i="phone"/><a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a></p>@endif</div>@endif</aside></div>
@if($related->count())<section class="band paper"><div class="wrap"><div class="top"><h2>Other departments</h2><a class="more" href="/departments">See them all<x-site-icon i="arrow-right"/></a></div><div class="mini">@foreach($related as $item)<a href="/read/{{ $item->entry->slug }}"><span class="badge"><x-site-icon :i="$item->options['icon'] ?? 'building-2'"/></span><strong>{{ $item->title }}</strong></a>@endforeach</div></div></section>@endif
