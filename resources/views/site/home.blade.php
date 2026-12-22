@extends('site.layout')
@section('body')
@php
$order = App\Publishing::order($brand->options['blocks'] ?? null);
$intro = $hero ? array_filter($hero->parts(), fn ($p) => $p['title'] || $p['html']) : [];
$demo = ! app()->environment('production');
$chair = $sets['chairman']->first();
$about = $sets['about']->first();
$mandate = $sets['mandate']->first();
$tasks = $mandate ? array_map(fn ($line) => ltrim($line, '-* '), preg_grep('/^\s*[-*]\s/', explode("\n", (string) $mandate->body))) : [];
@endphp
@foreach(collect($order)->filter()->sort() as $block => $rank)
@switch($block)
@case('hero')
@php $slides = $hero?->cover() ? collect([$hero]) : $pictures->get('banner', collect()); @endphp
<section class="hero"><div class="slides" @if($slides->count() > 1) data-slides @endif>
@forelse($slides as $s)@php $image = $s->cover(); @endphp<img @class(['on' => $loop->first]) src="/media/{{ $image->key }}" srcset="/media/{{ $image->key }}?small=1 640w, /media/{{ $image->key }} 1600w" sizes="100vw" alt="{{ $image->alt }}" @if($loop->first) fetchpriority="high" @else loading="lazy" aria-hidden="true" @endif>
@empty @if($demo)<picture><source media="(max-width:680px)" srcset="/site/b-small.webp"><img class="on" src="/site/b.webp" fetchpriority="high" alt="Illustration of three pupils outside their school"></picture>@endif @endforelse</div>
@if($slides->count() > 1)<div class="dots" role="group" aria-label="Pictures" hidden>@foreach($slides as $s)<button type="button" aria-label="Picture {{ $loop->iteration }}: {{ $s->title }}" @if($loop->first) aria-current="true" @endif><i></i></button>@endforeach<button type="button" class="stop" aria-label="Stop the moving pictures" aria-pressed="false"><b></b></button></div>@endif
<div class="wrap"><p class="kicker">{{ $brand ? $brand->title.' '.$brand->summary : 'Nasarawa State Universal Basic Education Board' }}</p>
<h1>{{ $hero->title ?? 'Quality basic education for every child' }}</h1><p>{{ $hero->summary ?? 'Supporting teachers, strengthening schools and expanding access to learning across Nasarawa State.' }}</p>
<div class="acts"><a class="btn btn-gold" href="/login">Learn online<x-site-icon i="arrow-right"/></a><button class="btn btn-line" type="button" data-install><x-site-icon i="download"/>Install app</button></div></div></section>
@if($intro)@php $first = reset($intro); @endphp<section class="wrap" aria-label="About this website"><div class="intro"><span class="badge"><x-site-icon i="graduation-cap"/></span><div>@if($first['title'])<h2>{{ $first['title'] }}</h2>@endif<div class="rich">{!! $first['html'] !!}</div></div><a class="btn" href="/about">Read more<x-site-icon i="arrow-right"/></a></div></section>@endif
@break
@case('statistics')
@if($sets['statistic']->isNotEmpty())<section class="wrap" aria-label="Education in figures"><div class="figures {{ empty($order['hero']) || $intro ? 'alone' : '' }}">@foreach($sets['statistic'] as $item)<a href="/read/{{ $item->entry->slug }}"><span class="badge"><x-site-icon :i="$item->options['icon'] ?? 'chart-column'"/></span><span><strong>{{ number_format((float) $item->options['value']) }}</strong><b>{{ $item->title }}</b><small>{{ $item->summary }}</small></span></a>@endforeach</div></section>@endif
@break
@case('chairman')
@if($chair)<section class="band" id="welcome"><div class="wrap welcome"><figure class="portrait">@if($chair->cover())<img src="/media/{{ $chair->cover()->key }}" width="1000" height="1250" alt="{{ $chair->cover()->alt }}">@endif<figcaption class="plate"><strong>{{ $chair->title }}</strong>{{ $chair->options['role'] ?? 'Executive Chairman' }}</figcaption></figure>
<div><p class="kicker">Welcome message</p><h2>From the Executive Chairman</h2>@if($chair->summary)<blockquote>{{ $chair->summary }}</blockquote>@endif
<div class="rich">{!! $chair->html(3) !!}</div><a class="btn" href="/chairman">Read the full message<x-site-icon i="arrow-right"/></a></div></div></section>@endif
@break
@case('links')
<section class="band paper"><div class="wrap">@include('site.quick')</div></section>
@break
@case('stories')
@if($pictures->has('story'))<section class="band stories" id="learning"><div class="wrap">@foreach($pictures['story'] as $s)<article class="story"><figure><img loading="lazy" src="/media/{{ $s->cover()->key }}" alt="{{ $s->cover()->alt }}"></figure><div><h2>{{ $s->title }}</h2>@if($s->summary)<p class="lead">{{ $s->summary }}</p>@endif<div class="rich checks">{!! $s->html() !!}</div><a class="more" href="/login">Open the learning platform<x-site-icon i="arrow-right"/></a></div></article>@endforeach</div></section>@endif
@break
@case('about')
@if($about || $mandate)<section class="band dark behind-band" id="about">@if($side = $pictures->get('about')?->first())<img loading="lazy" src="/media/{{ $side->cover()->key }}" alt="">@endif<div class="wrap about"><div><p class="kicker">About the Board</p><h2>{{ $about->title ?? 'About the Board' }}</h2>@if($about)<div class="rich">{!! $about->html(2) !!}</div>@endif<a class="btn btn-gold" href="/about">More about NSUBEB<x-site-icon i="arrow-right"/></a></div>
@if($tasks)<div><h3>{{ $mandate->title }}</h3><ul class="ticks">@foreach($tasks as $task)<li><x-site-icon i="check"/><span>{{ $task }}</span></li>@endforeach</ul></div>@endif</div></section>@endif
@break
@case('board')
@if($leaders->has('board'))<section class="band" id="board"><div class="wrap"><div class="top"><div><p class="kicker">Leadership</p><h2>Members of the Board</h2></div><a class="more" href="/leadership">Board and management<x-site-icon i="arrow-right"/></a></div>
<div class="people">@foreach($leaders['board'] as $v)@include('site.person')@endforeach</div></div></section>@endif
@break
@case('management')
@if($leaders->has('management'))<section class="band dark" id="management"><div class="wrap"><div class="top"><div><p class="kicker">Management</p><h2>Our management team</h2><p>The directors who lead the departments of the Board.</p></div></div>
<div class="people five">@foreach($leaders['management'] as $v)@include('site.person')@endforeach</div></div></section>@endif
@break
@case('departments')
@if($sets['departments']->isNotEmpty())<section class="band paper" id="departments"><div class="wrap"><div class="top"><div><p class="kicker">How we work</p><h2>Departments and units</h2></div><a class="more" href="/departments">All departments<x-site-icon i="arrow-right"/></a></div>
<div class="depts">@foreach($sets['departments'] as $v)@include('site.department')@endforeach</div></div></section>@endif
@break
@case('news')
@if($sets['news']->isNotEmpty())<section class="band" id="news"><div class="wrap"><div class="top"><div><p class="kicker">News and announcements</p><h2>Latest news</h2></div><a class="more" href="/news">All news<x-site-icon i="arrow-right"/></a></div><div class="news">@foreach($sets['news'] as $item)@include('site.card')@endforeach</div></div></section>@endif
@break
@case('programmes')
@if($sets['programmes']->isNotEmpty())<section class="band paper"><div class="wrap"><div class="top"><div><p class="kicker">Our work</p><h2>Programmes and projects</h2></div><a class="more" href="/programmes">All programmes<x-site-icon i="arrow-right"/></a></div><div class="news">@foreach($sets['programmes'] as $item)@include('site.card')@endforeach</div></div></section>@endif
@break
@case('services')
<section class="band dark" id="services"><div class="wrap">@include('site.services')</div></section>
@break
@case('documents')
@if($sets['notices']->isNotEmpty() || $sets['publications']->isNotEmpty())<section class="band"><div class="wrap two">@foreach(['notices', 'publications'] as $key)@if($sets[$key]->isNotEmpty())<div><h2>{{ config('website.pages.'.$key) }}</h2><div>@foreach($sets[$key] as $item)<a class="item" href="/read/{{ $item->entry->slug }}">{{ $item->title }}<x-site-icon i="chevron-right"/></a>@endforeach</div><a class="more" href="/{{ $key }}">View all<x-site-icon i="arrow-right"/></a></div>@endif @endforeach</div></section>@endif
@break
@case('gallery')
@php $photos = $sets['photos']->flatMap(fn ($album) => $album->media->where('kind', 'image')->map(fn ($image) => [$album, $image]))->take(4); @endphp
@if($photos->isNotEmpty())<section class="band paper"><div class="wrap"><div class="top"><h2>Photo gallery</h2><a class="more" href="/photos">All photos<x-site-icon i="arrow-right"/></a></div><div class="photos">@foreach($photos as [$album, $image])<a href="/read/{{ $album->entry->slug }}"><img src="/media/{{ $image->key }}?small=1" loading="lazy" alt="{{ $image->alt }}"></a>@endforeach</div></div></section>@endif
@break
@endswitch
@endforeach
@endsection
