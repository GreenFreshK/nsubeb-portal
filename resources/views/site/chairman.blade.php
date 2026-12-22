{{-- The message of the Executive Chairman as a page of its own. $v: the published entry. --}}
@php $behind = $pictures->get('welcome')?->first(); $portrait = $v->cover(); $stories = $pictures->get('story', collect()); @endphp
<section class="chair-top">@if($behind)<img class="behind" src="/media/{{ $behind->cover()->key }}" alt="">@endif
<div class="wrap"><div class="chair-words"><p class="crumbs"><a href="/">Home</a><span aria-hidden="true">/</span><a href="/leadership">Board and management</a></p>
<p class="kicker">Welcome message</p><h1>{{ $v->title }}</h1><p class="chair-role">{{ $v->options['role'] ?? 'Executive Chairman' }}</p>
@if($v->summary)<blockquote>{{ $v->summary }}</blockquote>@endif</div>
@if($portrait)<figure class="chair-portrait"><img src="/media/{{ $portrait->key }}" fetchpriority="high" width="984" height="1230" alt="{{ $portrait->alt }}"></figure>@endif</div></section>
<section class="chair-letter"><div class="wrap"><article class="letter">@if($brand?->cover())<img class="seal" src="/media/{{ $brand->cover()->key }}?small=1" width="84" height="84" alt="">@endif
<div class="rich">{!! $v->html() !!}</div><p class="signed"><strong>{{ $v->title }}</strong>{{ $v->options['role'] ?? '' }}</p></article>
@if($leaders->has('board'))<aside class="with"><h2>Members of the Board</h2>@foreach($leaders['board'] as $one)<a href="/read/{{ $one->entry->slug }}">@if($image = $one->cover())<img loading="lazy" src="/media/{{ $image->key }}?small=1" width="64" height="80" alt="">@endif<span><strong>{{ $one->title }}</strong>{{ $one->options['role'] ?? '' }}</span></a>@endforeach<a class="btn" href="/leadership">Board and management<x-site-icon i="arrow-right"/></a></aside>@endif</div></section>
@if($stories->isNotEmpty())<section class="band paper"><div class="wrap"><div class="top"><div><p class="kicker">One-stop learning platform</p><h2>What is waiting for you</h2></div><a class="btn" href="/login">Learn online<x-site-icon i="arrow-right"/></a></div>
<div class="offers">@foreach($stories as $s)<article class="offer"><img loading="lazy" src="/media/{{ $s->cover()->key }}" alt="{{ $s->cover()->alt }}"><div><h3>{{ $s->title }}</h3><p>{{ $s->summary }}</p></div></article>@endforeach</div></div></section>@endif
