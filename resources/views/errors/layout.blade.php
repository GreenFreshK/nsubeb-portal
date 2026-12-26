{{-- Our own error page for every status, so Laravel's built-in pages (with inline styles) are never shown. It must
     work when the database does not, so branding is read inside a try and the logo falls back to the file in public/. --}}
@php
    $code = isset($exception) && method_exists($exception, 'getStatusCode') ? (int) $exception->getStatusCode() : 500;
    try { $brand = App\Branding::current(); } catch (\Throwable) { $brand = App\Branding::DEFAULTS; }
    $logo = ! empty($brand['logo']) ? '/brand/asset/'.$brand['logo'] : '/nsubeb-logo.webp';
    [$icon, $title, $text] = match (true) {
        $code === 401 => ['key-round', 'Please sign in', 'Sign in to continue to this page.'],
        $code === 403 => ['shield', 'Access denied', 'Your account is not allowed to open this page. If you need it for your work, ask your administrator.'],
        $code === 404 => ['map', 'Page not found', 'This page does not exist or has moved. Check the address, or go back to the home page.'],
        $code === 409 => ['rotate-ccw', 'The record has changed', 'Someone changed this record while you were working. Reload the page before continuing.'],
        $code === 419 => ['clock', 'Your session expired', 'For your safety you were signed out after a while without activity. Sign in again to continue.'],
        $code === 429 => ['clock', 'Too many attempts', 'Please wait a minute and try again.'],
        $code === 503 => ['settings-2', 'Back in a moment', 'The portal is being updated. Please try again in a few minutes.'],
        $code >= 500 => ['triangle-alert', 'Something went wrong on our side', 'We could not complete your request. It is not your fault, and nothing you entered was lost before this page. Please try again in a moment. If it keeps happening, tell your school or office.'],
        default => ['info', 'Request unavailable', 'We could not complete your request.'],
    };
@endphp
<!doctype html>
<html lang="en" data-theme="system">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $title }} | {{ $brand['short_name'] }}</title>
<link rel="stylesheet" href="/admin.css">@if(! empty($brand['version']))<link rel="stylesheet" href="/brand.css?v={{ $brand['version'] }}">@endif
</head>
<body class="err-page">
<main class="err">
  <a class="err-brand" href="/"><img src="{{ $logo }}" alt="{{ $brand['short_name'] }} logo"><span><strong>{{ $brand['short_name'] }}</strong><small>{{ $brand['board_name'] }}</small></span></a>
  <section class="err-card" aria-labelledby="err-title">
    <span class="err-icon" aria-hidden="true"><svg class="icon"><use href="/vendor/lucide/icons.svg#{{ $icon }}"></use></svg></span>
    <p class="err-code">Error {{ $code }}</p>
    <h1 id="err-title">{{ $title }}</h1>
    <p class="err-text">{{ $text }}</p>
    <div class="err-actions">
      @if($code >= 500 || in_array($code, [409, 429], true))<a class="btn btn-primary" href="{{ request()->fullUrl() }}"><svg class="icon"><use href="/vendor/lucide/icons.svg#rotate-ccw"></use></svg>Try again</a>@endif
      <a class="btn {{ $code >= 500 || in_array($code, [409, 429], true) ? 'btn-secondary' : 'btn-primary' }}" href="/"><svg class="icon"><use href="/vendor/lucide/icons.svg#school"></use></svg>Home page</a>
      <a class="btn btn-secondary" href="/login"><svg class="icon"><use href="/vendor/lucide/icons.svg#door-open"></use></svg>Portal login</a>
    </div>
  </section>
  <p class="err-foot">{{ $brand['short_name'] }} · Education Management Information System · Powered by <a href="https://www.kemisng.com" rel="noopener">KEMIS</a></p>
</main>
</body>
</html>
