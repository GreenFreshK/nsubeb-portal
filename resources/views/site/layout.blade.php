@php
$nav = ['' => 'Home', 'about' => 'About', 'leadership' => 'Leadership', 'departments' => 'Departments', 'programmes' => 'Programmes', 'news' => 'News', 'publications' => 'Resources', 'contact' => 'Contact'];
$name = 'Nasarawa State Universal Basic Education Board';
$description = $v->options['description'] ?? $v->summary ?? $title.' | '.$name;
$phones = array_filter(array_map('trim', explode(',', $office->options['phone'] ?? '')));
$social = $global->get('social', collect());
$demo = ! app()->environment('production');
@endphp
<!doctype html><html lang="en-NG"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $title }} | {{ $brand?->title ? $brand->title.' '.$brand->summary : 'Nasarawa SUBEB' }}</title><meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ url()->current() }}"><meta property="og:url" content="{{ url()->current() }}">
<meta property="og:title" content="{{ $title }}"><meta property="og:description" content="{{ $description }}">
<meta property="og:type" content="{{ isset($v) ? 'article' : 'website' }}">
@if(isset($v) && $v->cover())<meta property="og:image" content="{{ url('/media/'.$v->cover()->key) }}">@endif
@if($demo || request()->is('search'))<meta name="robots" content="noindex,nofollow">@endif
@if($brand?->cover())<link rel="icon" type="image/webp" href="/media/{{ $brand->cover()->key }}?small=1">@endif
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'GovernmentOrganization', 'name' => $name, 'url' => url('/'), 'telephone' => $phones[0] ?? null, 'address' => $office->options['address'] ?? null, 'sameAs' => $social->pluck('options.url')->filter()->values()->all()]), JSON_HEX_TAG) !!}</script>
<link rel="manifest" href="/app.webmanifest"><link rel="apple-touch-icon" href="/app-icon/180.png"><link rel="stylesheet" href="/site/site.css?v=8"><link rel="stylesheet" href="/theme.css"><script src="/ask.js" defer></script><script src="/site/menu.js" defer></script><script src="/site/slides.js" defer></script><script src="/site/install.js" defer></script>
</head><body id="top" class="hybrid"><a class="skip" href="#content">Skip to main content</a>
<div class="utility"><div class="wrap"><ul><li><i class="flag"></i>Nasarawa State Government</li>
@foreach($phones as $phone)<li class="hide"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}"><x-site-icon i="phone"/>{{ $phone }}</a></li>@endforeach</ul>
<ul><li class="hide"><a href="/notices">Public notices</a></li><li class="hide"><a href="/verify">Check a certificate</a></li>@foreach($social->whereNotNull('options.url') as $link)<li><a href="{{ $link->options['url'] }}" rel="noopener noreferrer" aria-label="{{ config('website.networks')[$link->options['network'] ?? 'other'] }}: {{ $link->title }}"><x-site-icon :i="$link->options['network'] ?? 'other'"/></a></li>@endforeach</ul></div></div>
<header class="mast"><div class="wrap">
<a class="brand" href="/">@if($brand?->cover())<img src="/media/{{ $brand->cover()->key }}?small=1" width="62" height="62" alt="{{ $brand->cover()->alt }}">@else @include('site.emblem') @endif
<span><strong>{{ $brand?->title ?? 'Nasarawa State' }}</strong><em>{{ $brand?->summary ?? 'Universal Basic Education Board' }}</em></span></a>
<nav aria-label="Main" id="navigation"><div class="in">
@if($global->has('navigation'))
@foreach($global['navigation'] as $link)<a href="{{ $link->options['url'] }}">{{ $link->title }}</a>@endforeach
@else
@foreach($nav as $path => $label)<a href="/{{ $path }}" @if(request()->is($path ?: '/')) aria-current="page" @endif>{{ $label }}</a>@endforeach
@endif
</div></nav>
<div class="tools"><a class="round find" href="/search" aria-label="Search"><x-site-icon i="search"/></a>
<a class="btn" href="{{ auth()->check() ? '/portal' : '/login' }}">{{ auth()->check() ? 'My portal' : 'Portal login' }}<x-site-icon i="arrow-right"/></a>
<button id="toggle" class="round" type="button" aria-label="Menu" aria-controls="navigation" aria-expanded="false"><x-site-icon i="menu"/></button></div>
</div></header>
<main id="content">@yield('body')</main>
<footer><div class="wrap"><div class="foot">
<div><a class="brand" href="/">@if($brand?->cover())<img src="/media/{{ $brand->cover()->key }}?small=1" loading="lazy" width="62" height="62" alt="">@else @include('site.emblem') @endif<span><strong>{{ $brand?->title ?? 'Nasarawa State' }}</strong><em>{{ $brand?->summary ?? 'Universal Basic Education Board' }}</em></span></a>
<p>{{ $brand->options['footer'] ?? $name }}</p>
@if($social->isNotEmpty())<div class="social">@foreach($social as $link)@php $network = $link->options['network'] ?? 'other'; $words = config('website.networks')[$network].': '.$link->title; @endphp
@if($link->options['url'] ?? null)<a href="{{ $link->options['url'] }}" rel="noopener noreferrer" aria-label="{{ $words }}" title="{{ $words }}"><x-site-icon :i="$network"/></a>@else<span role="img" aria-label="{{ $words }}" title="{{ $words }}"><x-site-icon :i="$network"/></span>@endif @endforeach</div>@endif</div>
<div><h2>The Board</h2><ul>@foreach(['about' => 'About the Board', 'chairman' => 'Executive Chairman', 'leadership' => 'Board and management', 'departments' => 'Departments', 'mandate' => 'Our mandate'] as $key => $label)<li><a href="/{{ $key }}">{{ $label }}</a></li>@endforeach</ul></div>
<div><h2>Find</h2><ul>@foreach(['services' => 'Digital services', 'news' => 'News', 'notices' => 'Public notices', 'publications' => 'Publications', 'photos' => 'Photo gallery', 'videos' => 'Video gallery', 'verify' => 'Check a certificate', 'search' => 'Search'] as $key => $label)<li><a href="/{{ $key }}">{{ $label }}</a></li>@endforeach</ul></div>
<div><h2>Contact the Board</h2><address>
@if($office)@if($office->options['address'] ?? null)<span><x-site-icon i="map-pin"/><span class="lines">{{ $office->options['address'] }}</span></span>@endif
@foreach($phones as $phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}"><x-site-icon i="phone"/>{{ $phone }}</a>@endforeach
@if($office->options['email'] ?? null)<a href="mailto:{{ $office->options['email'] }}"><x-site-icon i="mail"/>{{ $office->options['email'] }}</a>@endif
@if($office->summary)<span>{{ $office->summary }}</span>@endif @endif
<a href="/contact"><x-site-icon i="arrow-right"/>Contact page</a></address></div>
</div><div class="end"><div class="end-who"><span>&copy; {{ date('Y') }} {{ $name }}</span><a class="kemis" href="{{ App\Branding::POWERED_URL }}" target="_blank" rel="noopener">Powered by <strong>KEMIS</strong></a></div><nav class="end-links" aria-label="More links"><button type="button" data-install>Install app</button><a href="/privacy">Privacy notice</a><a href="/accessibility">Accessibility</a><a href="#top">Back to top &uarr;</a></nav></div>
</div></footer>
<dialog id="install" aria-labelledby="install-title"><h2 id="install-title">Install the app</h2>
<p data-for="iphone">Press the Share button at the bottom of Safari, then "Add to Home Screen".</p><p data-for="android">Open the menu of your browser (three dots), then "Install app" or "Add to Home screen".</p><p data-for="computer">Open this website in Chrome or Edge, then press the install sign at the end of the address line.</p>
<button type="button" class="btn">Close</button></dialog>@include('support._widget')</body></html>
