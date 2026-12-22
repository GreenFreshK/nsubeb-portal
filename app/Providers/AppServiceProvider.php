<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AppServiceProvider extends \Illuminate\Support\ServiceProvider
{
    public function register(): void
    {
        // Asset requests (brand.css, branding images) must not become the "previous page" that refused forms return to.
        $this->app->singleton(\Illuminate\Session\Middleware\StartSession::class, fn ($app) => new \App\Http\StartSessionForPages($app->make(\Illuminate\Session\SessionManager::class), fn () => $app->make(\Illuminate\Contracts\Cache\Factory::class)));
    }

    public function boot(): void
    {
        // Outgoing requests are refused, except to the AI services in config/ai.php and to the video, picture and email
        // services, each only once its keys are in .env. Tests may not reach any of them.
        Http::preventStrayRequests();
        if (! $this->app->environment('testing')) {
            $allowed = array_map(fn ($p) => $p['base'].'/*', array_values(config('ai.providers')));
            if (\App\Bunny::ready()) {
                $allowed[] = \App\Bunny::API.'/*';
                $allowed[] = 'https://'.\App\Bunny::host().'/*';
            }
            if (\App\Images::ready()) {
                array_push($allowed, \App\Images::API.\App\Images::cloud().'/*', \App\Images::CDN.\App\Images::cloud().'/*');
            }
            if ((string) config('brevo.key') !== '') {
                $allowed[] = config('brevo.url');
            }
            Http::allowStrayRequests($allowed);
        }
        DB::prohibitDestructiveCommands();
        config(['mail.default' => 'array', 'session.cookie' => 'nsubeb_portal', 'session.lifetime' => 30,
            'session.http_only' => true, 'session.same_site' => 'lax', 'session.encrypt' => true,
            'filesystems.default' => 'local', 'app.debug' => false, 'queue.default' => 'sync']);
    }
}
