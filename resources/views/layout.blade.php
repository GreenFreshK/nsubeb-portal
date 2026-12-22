{{-- Admin shell (Phase 3A structure, Phase 3B look). Every admin page extends this layout. Theme and sidebar state
     are rendered on the server from the user's stored preferences, so the first paint is already correct. --}}
@php
  $user = auth()->user();
  $brand = App\Branding::current();
  $theme = App\Ui::theme();
  $menu = $user ? App\Menu::build($user) : [];
  $rail = $user && App\Ui::pref('sidebar') === 'rail';
  $contexts = App\Dashboard::contexts($user);
  $context = App\Dashboard::contextUnit($user);
  $bell = $user ? App\Notices::for($context) : [];
  $ring = array_sum(array_column($bell, 'count'));
  $photo = $user ? App\Ui::photo() : null;
  $identity = $user ? App\Ui::identity() : null;
  // Short sections arrive already escaped; decode them once so & is not printed as &amp;.
  $pageTitle = html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES);
  $crumb = html_entity_decode(trim($__env->yieldContent('crumb')), ENT_QUOTES) ?: $pageTitle;
@endphp
<!doctype html>
<html lang="en" data-theme="{{ $theme }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $pageTitle }} | {{ $brand['short_name'] }}</title>
@if($brand['favicon'])<link rel="icon" href="/brand/asset/{{ $brand['favicon'] }}">@endif
<link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/brand.css?v={{ $brand['version'] }}">
<script defer src="/ask.js"></script><script defer src="/admin.js"></script><script defer src="/registry.js"></script><script defer src="/select-search.js"></script><script defer src="/offline.js"></script>
<link rel="manifest" href="/app.webmanifest"><meta name="theme-color" content="{{ $brand['primary'] }}"><link rel="apple-touch-icon" href="/app-icon/180.png">
</head>
@auth
<body class="app{{ $rail ? ' rail' : '' }}{{ ($impersonation ?? null) ? ' impersonating' : '' }}" @unless($impersonation ?? null) data-user="{{ $user->id }}" data-offline-days="{{ App\Offline::days() }}" @endunless>
<a class="sr-only" href="#content">Skip to content</a>
@if($impersonation ?? null)
<div class="impersonation-banner" role="status"><div class="bar">
  <x-icon name="triangle-alert"/><span class="mode">Impersonation mode:</span>
  <span>Viewing as <span class="who-pill">{{ $impersonation['name'] }}</span> ({{ $impersonation['unit'] }})</span>
  <span class="meta">&middot; {{ $impersonation['mode'] === 'view' ? 'View only' : 'Acting as' }} &middot; expires {{ $impersonation['expires'] }}</span>
  <form method="post" action="/impersonation/stop">@csrf<button><x-icon name="undo-2"/>Exit &amp; Return to {{ $impersonation['back'] }}</button></form>
</div></div>
@endif
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
  <div class="sidebar-head">
    <a class="sidebar-brand" href="/dashboard">@if($brand['logo'])<img src="/brand/asset/{{ $brand['logo'] }}" alt="">@else<span class="crest" aria-hidden="true">{{ mb_substr($brand['short_name'], 0, 2) }}</span>@endif
      <span>{{ $brand['short_name'] }}<small>{{ $brand['state_name'] }}</small></span></a>
    <button type="button" class="icon-btn" id="nav-toggle" aria-controls="sidebar" aria-label="Toggle navigation" data-rail="{{ $rail ? 'rail' : 'full' }}"><x-icon name="menu"/></button>
  </div>
  <nav class="sidebar-nav">
    @forelse($menu as $section)
      <div class="nav-section"><span class="nav-section-label">{{ $section['label'] }}</span>
      <ul class="nav-list">
      @foreach($section['items'] as $item)
        <li class="nav-item{{ $item['children'] ? ' has-children' : '' }}{{ $item['open'] ? ' open' : '' }}">
        @if($item['children'])
          <button type="button" class="nav-link{{ $item['open'] ? ' active' : '' }}" data-tip="{{ $item['label'] }}" aria-expanded="{{ $item['open'] ? 'true' : 'false' }}" data-nav-toggle><x-icon :name="$item['icon']"/><span class="label">{{ $item['label'] }}</span><x-icon name="chevron-right" class="chev"/></button>
          <div class="nav-sub"><ul><li class="nav-flyout-title">{{ $item['label'] }}</li>
          @if($item['url'])<li class="nav-item"><a class="nav-link{{ $item['active'] ? ' active' : '' }}" href="{{ $item['url'] }}" data-search="{{ $section['label'] }}"><x-icon :name="$item['icon']"/><span class="label">{{ $item['label'] }}</span></a></li>@endif
          @foreach($item['children'] as $child)<li class="nav-item"><a class="nav-link{{ $child['active'] ? ' active' : '' }}" href="{{ $child['url'] }}" data-search="{{ $section['label'] }}" @if($child['active']) aria-current="page" @endif><x-icon :name="$child['icon']"/><span class="label">{{ $child['label'] }}</span></a></li>@endforeach
          </ul></div>
        @else
          <a class="nav-link{{ $item['active'] ? ' active' : '' }}" href="{{ $item['url'] }}" data-tip="{{ $item['label'] }}" data-search="{{ $section['label'] }}" @if($item['active']) aria-current="page" @endif><x-icon :name="$item['icon']"/><span class="label">{{ $item['label'] }}</span></a>
        @endif
        </li>
      @endforeach
      </ul></div>
    @empty
      <p class="muted">No menu items are available to your account.</p>
    @endforelse
  </nav>
  <div class="sidebar-user"><x-avatar :name="$user->name" :photo="$photo" size="sm"/><div><strong>{{ $user->name }}</strong><small>{{ $identity['role'] }}</small></div>
    <form method="post" action="/logout">@csrf<button class="signout" data-confirm="Do you really want to sign out?" data-title="Sign out" data-yes="Yes, sign out" data-no="No, stay" aria-label="Sign out" title="Sign out"><x-icon name="log-out" class="icon-sm"/></button></form></div>
  <div class="sidebar-foot"><strong>{{ $brand['short_name'] }} &copy; {{ now('Africa/Lagos')->year }} All Rights Reserved</strong>Education Management Information System<br><a class="kemis" href="{{ App\Branding::POWERED_URL }}" target="_blank" rel="noopener">Powered by <strong>KEMIS</strong></a></div>
</aside>
<div class="backdrop" data-drawer-close></div>
<div class="main">
  <header class="topbar">
    <button type="button" class="icon-btn nav-toggle-mobile" data-drawer-open aria-controls="sidebar" aria-label="Open navigation"><x-icon name="menu"/></button>
    <div class="search" role="search"><input id="menu-search" type="search" placeholder="Search here..." aria-label="Search menu" autocomplete="off"><x-icon name="search"/><ul class="search-results" id="menu-search-results" hidden></ul></div>
    <div class="topbar-tools">
      @if($contexts->count() > 1)
      <form class="unit-switch" method="post" action="/preferences">@csrf<label class="sr-only" for="context-unit">Dashboard unit</label>
        <select id="context-unit" name="context_unit" data-autosubmit>@foreach($contexts as $c)<option value="{{ $c->id }}" @selected($c->id === $context)>{{ $c->name }}</option>@endforeach</select><noscript><button>Switch</button></noscript></form>
      @endif
      <details class="menu" data-menu><summary class="icon-btn theme-btn" aria-label="Colour theme"><x-icon :name="$theme === 'dark' ? 'sun' : 'moon'"/></summary>
        <div class="menu-panel"><form method="post" action="/preferences" data-theme-form>@csrf
          @foreach(['light' => ['sun', 'Light'], 'dark' => ['moon', 'Dark'], 'system' => ['monitor', 'System']] as $value => [$icon, $label])
          <button name="theme" value="{{ $value }}" class="{{ $theme === $value ? 'current' : '' }}" aria-pressed="{{ $theme === $value ? 'true' : 'false' }}"><x-icon :name="$icon"/>{{ $label }}</button>
          @endforeach</form></div></details>
      <a class="icon-btn" href="/offline" data-outbox hidden><x-icon name="upload"/><span class="dot"></span></a>
      <details class="menu bell" data-menu><summary class="icon-btn" aria-label="Notifications{{ $ring ? ', '.$ring.' new' : '' }}"><x-icon name="bell"/>@if($ring)<span class="dot">{{ $ring > 99 ? '99+' : $ring }}</span>@endif</summary>
        <div class="menu-panel bell-panel"><div class="menu-head"><strong>Notifications</strong></div>
          @forelse($bell as $b)@if($b['url'])<a href="{{ $b['url'] }}">@else<div class="bell-item">@endif<x-icon :name="$b['icon']"/><span><strong>{{ $b['title'] }}</strong><small>{{ $b['text'] }}</small></span>@if($b['url'])</a>@else</div>@endif
          @empty<p class="bell-none">Nothing new.</p>@endforelse</div></details>
      <details class="menu" data-menu><summary class="user-block"><span class="who"><strong>{{ \Illuminate\Support\Str::limit($user->name, 26) }}</strong><small class="muted">{{ \Illuminate\Support\Str::limit($identity['unit'] ?: $user->email, 32) }}</small></span><x-avatar :name="$user->name" :photo="$photo"/></summary>
        <div class="menu-panel"><div class="menu-head"><strong>{{ $user->name }}</strong><br><small>{{ $user->username ?? $user->email }}</small><br><small>{{ $identity['role'] }}</small></div>
          <a href="/account"><x-icon name="user"/>My account</a>
          <a href="/offline"><x-icon name="download"/>Use without internet</a>
          @if($impersonation ?? null)<form method="post" action="/impersonation/stop">@csrf<button><x-icon name="undo-2"/>Return to my account</button></form>@endif
          <form method="post" action="/logout">@csrf<button data-confirm="Do you really want to sign out?" data-title="Sign out" data-yes="Yes, sign out" data-no="No, stay"><x-icon name="log-out"/>Sign out</button></form></div></details>
    </div>
  </header>
  <main class="content" id="content">
    @if($pageTitle !== '')
    <nav class="crumb-card" aria-label="Breadcrumb"><a href="/dashboard">Dashboard</a>@if(! request()->is('dashboard'))<span class="sep">/</span><span class="current" aria-current="page">{{ $crumb }}</span>@endif</nav>
    @endif
    @if(session('status') || $errors->any())<div class="toasts">@if(session('status'))<x-toast>{{ session('status') }}</x-toast>@endif @if($errors->any())<x-toast type="danger">{{ $errors->first() }}</x-toast>@endif</div>@endif
    @if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
    @yield('body')
  </main>
  <footer class="app-footer"><span>{{ $brand['board_name'] }}</span><a class="kemis" href="{{ App\Branding::POWERED_URL }}" target="_blank" rel="noopener">Powered by <strong>KEMIS</strong></a></footer>
</div>
<x-confirm/>
@include('support._widget')
</body>
@else
<body>
<main class="guest-shell" id="content">
  <p><a class="sidebar-brand" href="/">@if($brand['logo'])<img src="/brand/asset/{{ $brand['logo'] }}" alt="">@else<span class="crest" aria-hidden="true">{{ mb_substr($brand['short_name'], 0, 2) }}</span>@endif<span>{{ $brand['short_name'] }}<small>{{ $brand['state_name'] }}</small></span></a></p>
  @if(session('status'))<x-alert type="success">{{ session('status') }}</x-alert>@endif
  @if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
  @yield('body')
</main>
@include('support._widget')
</body>
@endauth
</html>
