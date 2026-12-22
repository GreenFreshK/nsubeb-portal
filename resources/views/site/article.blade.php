@extends('site.layout')
@php $type = $v->entry->type; $up = ['leader' => 'leadership', 'chairman' => 'chairman', 'department' => 'departments', 'news' => 'news', 'announcement' => 'news', 'notice' => 'notices', 'publication' => 'publications', 'programme' => 'programmes', 'project' => 'programmes', 'album' => 'photos', 'video' => 'videos', 'about' => 'about', 'mandate' => 'mandate', 'contact' => 'contact'][$type] ?? null; @endphp
@section('body')
@if($type === 'chairman')@include('site.chairman')
@elseif($type === 'department')@include('site.department-page')
@elseif($type === 'leader')
<div class="wrap band"><p class="crumbs"><a href="/{{ $up }}">{{ config('website.pages.'.$up) }}</a><span aria-hidden="true">/</span><span>{{ $v->title }}</span></p>
<article class="profile">@include('site.portrait')<div><p class="kicker">{{ $type === 'leader' ? config('website.leaders.'.($v->options['group'] ?? 'management')) : 'Executive Chairman' }}</p><h1>{{ $v->title }}</h1><p class="role">{{ $v->options['role'] ?? '' }}</p>@if($v->summary)<p class="lead">{{ $v->summary }}</p>@endif<div class="rich">{!! $v->html() !!}</div>
@if($department)<h3>Department</h3><div class="narrow">@include('site.department', ['v' => $department, 'heads' => []])</div>@endif</div></article></div>
@else
<section class="banner">@if($header)<img src="/media/{{ $header->cover()->key }}" alt="">@endif<div class="wrap"><p class="crumbs"><a href="/">Home</a>@if($up)<span aria-hidden="true">/</span><a href="/{{ $up }}">{{ config('website.pages.'.$up) }}</a>@endif</p><h1>{{ $v->title }}</h1>@unless(in_array($type, ['department', 'statistic', 'about', 'mandate', 'contact']))<p>{{ $v->category ?? config('website.types.'.$type) }} &middot; {{ $v->publish_at->format('j F Y') }}</p>@endunless</div></section>
<article class="wrap band"><div class="copy">@include('site.content')</div>
@if($related->count())<div class="copy gap"><h2>Read next</h2>@foreach($related as $item)<a class="item" href="/read/{{ $item->entry->slug }}">{{ $item->title }}<x-site-icon i="chevron-right"/></a>@endforeach</div>@endif</article>
@endif
@endsection
