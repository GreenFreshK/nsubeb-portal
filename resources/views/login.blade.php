{{-- Sign-in, recovery and password reset (Phase 3A split layout). Branding comes from the published portal branding. --}}
@php $brand = App\Branding::current(); $reset = isset($token); $forgot = request()->is('forgot'); @endphp
<!doctype html>
<html lang="en" data-theme="system">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Account access | {{ $brand['short_name'] }}</title>
@if($brand['favicon'])<link rel="icon" href="/brand/asset/{{ $brand['favicon'] }}">@endif
<link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/brand.css?v={{ $brand['version'] }}">
<link rel="manifest" href="/app.webmanifest"><meta name="theme-color" content="{{ $brand['primary'] }}"><link rel="apple-touch-icon" href="/app-icon/180.png"><script defer src="/ask.js"></script><script defer src="/offline.js"></script>
</head>
<body>
<main class="auth">
  <section class="auth-brand" aria-label="{{ $brand['board_name'] }}">
    <div>
      @if($brand['logo'])<img src="/brand/asset/{{ $brand['logo'] }}" alt="{{ $brand['short_name'] }} logo">@else<span class="crest" aria-hidden="true">{{ mb_substr($brand['short_name'], 0, 2) }}</span>@endif
      <h1>{{ $brand['board_name'] }}</h1>
      <div class="accent-bar"></div>
    </div>
    <div class="lead"><p>{{ $brand['state_name'] }}. One secure workspace for headquarters, education authorities, schools, teachers and learners.</p></div>
    <small>{{ $brand['short_name'] }} &middot; Education Management Information System</small>
  </section>
  <section class="auth-form">
    <div class="auth-card">
      <small>{{ isset($team) ? 'CUSTOMER SERVICE' : 'STAFF & LEARNER PORTAL' }}</small>
      <h2>{{ $reset ? 'Choose a password' : ($forgot ? 'Recover access' : (isset($team) ? 'KEMIS team sign in' : 'Sign in')) }}</h2>
      @if(session('status'))<x-alert type="success">{{ session('status') }}</x-alert>@endif
      @if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
      <form method="post" action="{{ $reset ? '/reset' : (isset($team) ? '/login' : request()->getPathInfo()) }}">@csrf
        <label>{{ $reset ? 'Email address' : 'User ID or email address' }}<input name="email" type="text" @readonly($reset && request('email')) autocomplete="username" autocapitalize="none" spellcheck="false" value="{{ request('email') }}" @unless($reset || $forgot) placeholder="{{ isset($team) ? 'Your email address' : 'e.g. STU/2026/LAF-LEP/00001' }}" @endunless required></label>@if($forgot)<p class="muted">Staff: type your Board email, your own email or your user ID, and we send a link to your email. No email on your account? Ask your office for a new password. Learners: ask your school for a new login card.</p>@endif
        @if($reset)
          <input type="hidden" name="token" value="{{ $token }}">
          <label>New password (at least 8 characters, officers 14)<input type="password" name="password" autocomplete="new-password" required></label>
          <label>Confirm password<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
        @elseif(!$forgot)
          <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
        @endif
        <button>{{ $reset ? 'Update password' : ($forgot ? 'Request reset link' : 'Sign in') }}</button>
      </form>
      <p>@if(request()->is('login', 'kemis'))<a href="/forgot">Forgot password?</a>@else<a href="/login">Return to sign in</a>@endif</p>
      <p><a href="/verify">Check a certificate</a></p>
      <p><a href="/">&larr; Public website</a></p>
    </div>
  </section>
</main>
@include('support._widget')
</body>
</html>
