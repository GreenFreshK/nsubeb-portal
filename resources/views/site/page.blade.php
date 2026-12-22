@extends('site.layout')
@section('body')
@if($section === 'chairman' && $items->isNotEmpty())@include('site.chairman', ['v' => $items->first()])@else
<section class="banner">@if($header)<img src="/media/{{ $header->cover()->key }}" alt="">@endif<div class="wrap"><p class="crumbs"><a href="/">Home</a><span aria-hidden="true">/</span><span>{{ $title }}</span></p><h1>{{ $title }}</h1>
@if($section === 'leadership')<p>The Executive Chairman, the members of the Board and the directors who run its departments.</p>@elseif($section === 'departments')<p>The Board works through ten departments, each headed by a director, and the Information and Protocol Unit.</p>@endif</div></section>
<div class="wrap band">
@if($section === 'search')
<form method="get" class="searchform" role="search"><label for="q">What are you looking for?</label><div><input id="q" name="q" type="search" value="{{ $term }}" maxlength="100" required><button class="btn">Search</button></div></form>
@elseif(in_array($section, ['about', 'mandate', 'chairman', 'leadership', 'departments']))
<nav class="tabs" aria-label="About the Board">@foreach(['about' => 'Our history', 'mandate' => 'Our mandate', 'chairman' => 'Executive Chairman', 'leadership' => 'Board and management', 'departments' => 'Departments'] as $to => $label)<a href="/{{ $to }}" @if($to === $section) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
@elseif(in_array($section, ['news', 'publications', 'notices', 'photos', 'videos']))
<nav class="tabs" aria-label="News and media">@foreach(['news' => 'News', 'notices' => 'Public notices', 'publications' => 'Publications', 'photos' => 'Photos', 'videos' => 'Videos'] as $to => $label)<a href="/{{ $to }}" @if($to === $section) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
@endif
@if($section === 'leadership')
@if($chairman)<section class="feature">@if($chairman->cover())<img src="/media/{{ $chairman->cover()->key }}?small=1" width="640" height="800" alt="{{ $chairman->cover()->alt }}">@endif<div><p class="kicker">Executive Chairman</p><h2>{{ $chairman->title }}</h2><p>{{ $chairman->options['role'] ?? '' }}</p>@if($chairman->summary)<blockquote>{{ $chairman->summary }}</blockquote>@endif<a class="btn" href="/chairman">Read the welcome message<x-site-icon i="arrow-right"/></a></div></section>@endif
@foreach(config('website.leaders') as $group => $label)@if($leaders->has($group))<h2 class="part" id="{{ $group }}">{{ $label }}</h2><div class="people {{ $leaders[$group]->count() > 4 ? 'five' : '' }}">@foreach($leaders[$group] as $v)@include('site.person')@endforeach</div>@endif @endforeach
@if(! $chairman && $leaders->isEmpty())<div class="empty"><h2>Coming soon</h2><p>The profiles will be published here.</p></div>@endif
@elseif($section === 'departments')
@if($items->isEmpty())<div class="empty"><h2>Coming soon</h2><p>The departments will be published here.</p></div>@else<div class="depts">@foreach($items as $v)@include('site.department')@endforeach</div>@endif
@elseif($section === 'chairman')<div class="empty"><h2>Coming soon</h2><p>The profile and message of the Executive Chairman will be published here.</p></div>
@elseif($section === 'contact')
@forelse($items as $v)<h2 class="part">{{ $v->title }}</h2>@if($v->summary)<p class="lead">{{ $v->summary }}</p>@endif<div class="cards">
@if($v->options['address'] ?? null)<div class="card"><span class="badge"><x-site-icon i="map-pin"/></span><h3>Office address</h3><p>{{ $v->options['address'] }}</p></div>@endif
@if(($v->options['phone'] ?? null) || ($v->options['email'] ?? null))<div class="card"><span class="badge"><x-site-icon i="phone"/></span><h3>Call or write</h3>@foreach(array_filter(array_map('trim', explode(',', $v->options['phone'] ?? ''))) as $phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a>@endforeach @if($v->options['email'] ?? null)<a href="mailto:{{ $v->options['email'] }}">{{ $v->options['email'] }}</a>@endif</div>@endif
<div class="card"><span class="badge"><x-site-icon i="message-circle"/></span><h3>Live chat</h3><p>Our customer service team answers questions from parents, pupils and staff.</p><a href="/chat">Start a chat</a></div>
@if($global->has('social'))<div class="card"><span class="badge"><x-site-icon i="globe"/></span><h3>Social media</h3>@foreach($global['social'] as $link)@if($link->options['url'] ?? null)<a href="{{ $link->options['url'] }}" rel="noopener noreferrer"><x-site-icon :i="$link->options['network'] ?? 'other'"/>{{ $link->title }}</a>@else<p>{{ config('website.networks')[$link->options['network'] ?? 'other'] }}: {{ $link->title }}</p>@endif @endforeach</div>@endif</div>
@if($v->body)<div class="rich copy">{!! $v->html() !!}</div>@endif
@empty<div class="empty"><h2>Coming soon</h2><p>The address, email and telephone number will be published here. You can write to us in the <a href="/chat">live chat</a>.</p></div>@endforelse
@elseif($section === 'services')<section class="dark panel" id="services">@include('site.services')</section>
@elseif(in_array($section, ['privacy', 'accessibility', 'about', 'mandate']))
@forelse($items as $v)<article class="copy"><h2>{{ $v->title }}</h2>@include('site.content')</article>
@empty
@if($section === 'privacy')<div class="copy"><p>This website uses one cookie to keep you signed in and to protect the forms. It does not follow you and shows no advertising. What you write in the live chat is read by the customer service team only.</p></div>
@elseif($section === 'accessibility')<div class="copy"><p>Use Tab to move between links, Enter to open one, and Escape to close the menu. The pages can be enlarged in the browser, and pictures have a description. If something does not work for you, tell us in the live chat.</p></div>
@else<div class="empty"><h2>Coming soon</h2><p>This page will be published here.</p></div>@endif
@endforelse
@elseif($items->isEmpty())<div class="empty"><h2>{{ $section === 'search' ? ($term === '' ? 'Type a word to search' : 'Nothing found') : 'Nothing here yet' }}</h2><p>{{ $section === 'search' ? ($term === '' ? 'For example the name of a department.' : 'Try another word.') : 'New entries will appear on this page.' }}</p></div>
@else<div class="news">@foreach($items as $item)@include('site.card')@endforeach</div>@endif
@if($items->hasPages())<nav class="pager" aria-label="Pages">@if($items->previousPageUrl())<a class="btn" href="{{ $items->previousPageUrl() }}">Newer</a>@endif @if($items->hasMorePages())<a class="btn" href="{{ $items->nextPageUrl() }}">Older</a>@endif</nav>@endif
</div>@endif
@endsection
