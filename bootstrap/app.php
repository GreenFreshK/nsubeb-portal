<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php')
    ->withMiddleware(function (Middleware $middleware) {
        // The addresses come from APP_HOSTS (config/portal.php); locally 127.0.0.1 and localhost.
        $middleware->trustHosts(at: fn () => array_map(fn ($h) => '^'.preg_quote($h).'$', config('portal.hosts')), subdomains: false);
        $middleware->web(append: [App\Http\Protect::class, App\Http\ImpersonationGate::class, App\Http\OfflineReplay::class]);
    })
    ->withExceptions(fn () => null)
    ->create();
