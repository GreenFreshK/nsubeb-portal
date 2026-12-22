@php
    $nav=['home'=>'Home','about'=>'About Us','leadership'=>'Leadership','departments'=>'Departments','programmes'=>'Programmes & Projects','news'=>'News & Media','resources'=>'Resources','services'=>'Digital Services','contact'=>'Contact'];
    $titles=['a'=>'Modern government institution','b'=>'Education and community','c'=>'Institutional journal'];
    $alt=['a'=>'Pupil writing in a bright classroom','b'=>'Three pupils walking to school together','c'=>'A teacher helping two children read'];
    $sections=['a'=>['about','services','programmes','news','resources'],'b'=>['programmes','services','news','about','resources'],'c'=>['news','resources','about','programmes','services']];
@endphp
<!doctype html>
<html lang="en-NG">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<title>Nasarawa SUBEB | {{ $titles[$concept] }} &middot; Design preview</title>
<meta name="description" content="Local preview of the Nasarawa State Universal Basic Education Board homepage. Concept {{ strtoupper($concept) }}.">
<link rel="stylesheet" href="/review/home.css">
<script src="/review/menu.js" defer></script>
</head>
<body class="{{ $concept }}" id="home">
<a class="skip" href="#content">Skip to main content</a>
<header>
<div class="utility"><div class="wrap row">
<span><i class="flag"></i>Nasarawa State<span class="wide"> Government &nbsp; / &nbsp; Nigeria</span></span>
<span class="row"><a class="wide" href="#resources">Public notices</a><a class="wide" href="#contact">Contact</a><span>Preview {{ strtoupper($concept) }} &middot; AI imagery</span></span>
</div></div>
<div class="mast wrap row">
<a class="brand" href="#home" aria-label="Nasarawa SUBEB home">
<svg viewBox="0 0 72 72" aria-hidden="true">
<circle cx="36" cy="36" r="34" fill="#064936"/>
<circle cx="36" cy="36" r="30.5" fill="none" stroke="#d9b35f"/>
<path fill="#ecc573" d="M23 32a13 13 0 0 1 26 0l-13 6z"/>
<path fill="none" stroke="#ecc573" stroke-width="2" d="M36 11v5M25 14l2 5M47 14l-2 5M16 22l5 3M56 22l-5 3"/>
<path fill="white" d="M17 28q11 0 18 8v16q-8-7-18-7zM55 28q-11 0-18 8v16q8-7 18-7z"/>
<path fill="none" stroke="#e6be68" stroke-width="2" d="M13 33v16q13 0 23 8 10-8 23-8V33"/>
</svg>
<span>@if($concept==='a')Nasarawa State<em>Universal Basic Education Board</em>@else Nasarawa SUBEB @if($concept==='c')<em>Universal Basic Education Board</em>@endif @endif</span>
</a>
@if($concept==='c')<span class="wide journal">Education &nbsp; / &nbsp; Public information</span>@endif
<div class="row actions">
@if($concept==='a')<a class="wide" href="#services">Digital services <span aria-hidden="true">&#8600;</span></a>@endif
<a class="login" href="/login">Portal login <span aria-hidden="true">&#8599;</span></a>
<button id="toggle" type="button" aria-label="Menu" aria-controls="navigation" aria-expanded="false"><i></i><i></i><i></i></button>
</div>
</div>
<nav aria-label="Main" id="navigation"><div class="wrap row">
@foreach($nav as $target=>$label)
<a href="#{{ $target }}" @if($loop->first) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</div></nav>
</header>
<main id="content">
<section class="hero">
<picture><source media="(max-width: 680px)" srcset="/review/{{ $concept }}-small.webp">
<img fetchpriority="high" src="/review/{{ $concept }}.webp" alt="{{ $alt[$concept] }}"></picture>
<div class="message">
@if($concept==='a')
<div class="tag">Nasarawa SUBEB</div>
<h1>Quality basic education<br> for every child.</h1>
<p>Supporting teachers, strengthening schools and expanding access to learning across Nasarawa State.</p>
<a class="btn" href="#about">About the Board <b>&rarr;</b></a>
@elseif($concept==='b')
<div class="tag">Universal Basic Education Board</div>
<h1>Every child<br> deserves a place<br> to learn.</h1>
<p>Connecting families, teachers and schools across Nasarawa State.</p>
<a class="btn" href="#programmes">Explore programmes <b>&rarr;</b></a>
<a class="plain" href="#services">Digital services &nbsp;&darr;</a>
@else
<div class="tag">Nasarawa State &nbsp; / &nbsp; Education</div>
<h1>Learning begins<br> <i>in the classroom.</i></h1>
<p>Explore how the Board supports basic education, from the spaces where children learn to the teachers who guide them.</p>
<a class="textlink" href="#about">Discover the Board <b>&rarr;</b></a>
@endif
</div>
</section>
@if($concept==='a')
<div class="quick wrap">
@foreach(['services'=>['Digital services','M3 4H21V17H3ZM8 21H16M12 17V21M7 8H17M7 12H13'],'resources'=>['Public notices','M5 2H15L20 7V22H5ZM14 2V8H20M9 12H16M9 16H16'],'programmes'=>['Our programmes','M12 6Q6 2 2 4V18Q7 16 12 20Q17 16 22 18V4Q18 2 12 6V20'],'leadership'=>['Board leadership','M3 8L12 2L21 8ZM5 11V18M12 11V18M19 11V18M2 21H22']] as $key=>[$title,$path])
<a href="#{{ $key }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ $title }} <b>&rarr;</b></a>
@endforeach
</div>
@elseif($concept==='c')
<div class="strip wrap"><strong>Quick access</strong><a href="#services">Digital services &#8599;</a><a href="#resources">Public notices &#8599;</a><a href="#publications">Publications &#8599;</a><a href="#leadership">Leadership &#8599;</a></div>
@endif
@foreach($sections[$concept] as $part)
<section id="{{ $part }}" class="block"><div class="wrap">@include('review.'.$part)</div></section>
@endforeach
</main>
<footer id="contact"><div class="wrap">
<div class="foot">
<div><h2>Nasarawa SUBEB</h2><p>Nasarawa State Universal Basic Education Board</p></div>
<div><h3>Contact the Board</h3><p>Office address, telephone and email await confirmation.</p></div>
<div><a href="#about">About Us</a><a href="#services">Digital Services</a><a href="/login">Portal login &nearr;</a></div>
</div>
<details id="privacy"><summary>Privacy &amp; accessibility</summary><p>This design preview uses a local session cookie. Images are synthetic. No visitor analytics or public submissions are enabled. Tab through links and use Enter to open details. Official notices will follow review.</p></details>
<div class="row end"><span>&copy; {{ date('Y') }} Nasarawa SUBEB &middot; Development preview</span><a href="#home">Back to top &uarr;</a></div>
</div></footer>
</body></html>
