{{-- Sign-in, recovery and password reset (C56 redesign of the Phase 3A split layout). Branding comes from the published portal branding. --}}
@php $brand = App\Branding::current(); $reset = isset($token); $forgot = request()->is('forgot'); $team = isset($team); @endphp
<!doctype html>
<html lang="en" data-theme="system">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $reset ? 'Choose a password' : ($forgot ? 'Recover access' : 'Sign in') }} | {{ $brand['short_name'] }}</title>
@if($brand['favicon'])<link rel="icon" href="/brand/asset/{{ $brand['favicon'] }}">@endif
<link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/brand.css?v={{ $brand['version'] }}">
<link rel="manifest" href="/app.webmanifest"><meta name="theme-color" content="{{ $brand['primary'] }}"><link rel="apple-touch-icon" href="/app-icon/180.png"><script defer src="/ask.js"></script><script defer src="/offline.js"></script><script defer src="/login.js"></script>
</head>
<body class="auth-page">
<main class="auth">
  <section class="auth-brand" aria-label="{{ $brand['board_name'] }}">
    <a class="auth-crest" href="/">@if($brand['logo'])<img src="/brand/asset/{{ $brand['logo'] }}" alt="{{ $brand['short_name'] }} logo">@else<span class="crest" aria-hidden="true">{{ mb_substr($brand['short_name'], 0, 2) }}</span>@endif
      <span><strong>{{ $brand['short_name'] }}</strong><small>{{ $brand['state_name'] }}</small></span></a>
    <div class="auth-hero">
      <h1>{{ $brand['board_name'] }}</h1>
      <p>One secure workspace for headquarters, education authorities, schools, teachers and learners.</p>
      <ul class="auth-points">
        <li><x-icon name="school"/><span><strong>Schools and staff</strong>Every school, class and teacher in one register.</span></li>
        <li><x-icon name="chart-column"/><span><strong>Results and reports</strong>Live figures for the school, the LGEA and the state.</span></li>
        <li><x-icon name="monitor-play"/><span><strong>Learning anywhere</strong>Lessons, videos and practice, even without internet.</span></li>
      </ul>
    </div>
    <small class="auth-credit">{{ $brand['short_name'] }} · Education Management Information System · Powered by <a href="https://www.kemisng.com" rel="noopener">KEMIS</a></small>
  </section>
  <section class="auth-form">
    <div class="auth-card">
      <span class="auth-tag">{{ $team ? 'Customer service' : 'Staff and learner portal' }}</span>
      <h2>{{ $reset ? 'Choose a password' : ($forgot ? 'Recover access' : ($team ? 'KEMIS team sign in' : 'Welcome back')) }}</h2>
      <p class="auth-lead">{{ $reset ? 'Type a new password for your account.' : ($forgot ? 'We send a link to reset your password.' : ($team ? 'Sign in with your KEMIS team email.' : 'Sign in with your user ID or your Board email.')) }}</p>
      @if(session('status'))<x-alert type="success">{{ session('status') }}</x-alert>@endif
      @if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
      <form method="post" action="{{ $reset ? '/reset' : ($team ? '/login' : request()->getPathInfo()) }}">@csrf
        <label for="auth-id">{{ $reset ? 'Email address' : 'User ID or email address' }}</label>
        <div class="auth-field"><x-icon name="user"/><input id="auth-id" name="email" type="text" @readonly($reset && request('email')) autocomplete="username" autocapitalize="none" spellcheck="false" value="{{ request('email') }}" @unless($reset || $forgot) placeholder="{{ $team ? 'Your email address' : 'e.g. STU/2026/LAF-LEP/00001' }}" @endunless required></div>
        @if($forgot)<p class="auth-help">Staff: type your Board email, your own email or your user ID, and we send a link to your email. No email on your account? Ask your office for a new password. Learners: ask your school for a new login card.</p>@endif
        @if($reset)
          <input type="hidden" name="token" value="{{ $token }}">
          <label for="auth-new">New password (at least 8 characters, officers 14)</label>
          <div class="auth-field"><x-icon name="key-round"/><input id="auth-new" type="password" name="password" autocomplete="new-password" required><button type="button" class="auth-eye" data-show-password aria-label="Show password" aria-pressed="false"><x-icon name="eye"/></button></div>
          <label for="auth-again">Confirm password</label>
          <div class="auth-field"><x-icon name="key-round"/><input id="auth-again" type="password" name="password_confirmation" autocomplete="new-password" required></div>
        @elseif(! $forgot)
          <div class="auth-row"><label for="auth-pw">Password</label>@if(request()->is('login', 'kemis'))<a href="/forgot">Forgot password?</a>@endif</div>
          <div class="auth-field"><x-icon name="key-round"/><input id="auth-pw" name="password" type="password" autocomplete="current-password" required><button type="button" class="auth-eye" data-show-password aria-label="Show password" aria-pressed="false"><x-icon name="eye"/></button></div>
        @endif
        <button class="auth-submit">{{ $reset ? 'Update password' : ($forgot ? 'Request reset link' : 'Sign in') }}<x-icon name="arrow-right"/></button>
      </form>
      @unless($reset || $forgot || $team)<p class="auth-note"><x-icon name="info"/><span>Learners: your user ID and password are on the login card from your school.</span></p>@endunless
      <nav class="auth-links" aria-label="More">@unless(request()->is('login', 'kemis'))<a href="/login"><x-icon name="arrow-left"/>Return to sign in</a>@endunless<a href="/verify"><x-icon name="medal"/>Check a certificate</a><a href="/"><x-icon name="globe"/>Public website</a></nav>
    </div>
  </section>
</main>
@include('support._widget')
</body>
</html>
