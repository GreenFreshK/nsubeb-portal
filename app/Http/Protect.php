<?php

namespace App\Http;

class Protect
{
    public function handle($request, $next)
    {
        if ($request->user() && ! $request->user()->active) {
            auth()->logout();
            $request->session()->invalidate();
            abort(403);
        }
        // A person brought back by "stay signed in" gets a new session: it keeps the version of the learner's password,
        // because a new password also ends every remembered sign-in.
        if ($request->user() && auth()->viaRemember() && ! $request->session()->has('learner_login')) {
            $request->session()->put('learner_login', \App\LearnerLogin::version((int) $request->user()->id));
        }
        // A learner whose password was changed is signed out everywhere.
        $version = $request->user() ? $request->session()->get('learner_login') : null;
        if ($version !== null && \App\LearnerLogin::version((int) $request->user()->id) !== $version) {
            auth()->logout();
            $request->session()->invalidate();

            return redirect('/login')->with('status', 'Your password was changed. Sign in with the new one.');
        }
        $response = $next($request);
        // A published picture never changes under its address, so a browser may keep it for ten minutes.
        $response->headers->set('Cache-Control', $request->is('media/*', 'mail-media/*') && $response->isOk() ? 'private, max-age=600' : 'private, no-store');
        // Emails carry their styles in the text, and are shown in a frame on the pages about messages.
        $mail = $request->is('mail', 'mail/*', 'messages/*');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; ".($mail ? "style-src 'self' 'unsafe-inline'; " : '')."media-src 'self' blob:".(\App\Images::ready() ? ' '.\App\Images::CDN.\App\Images::cloud().'/video/' : '')."; img-src 'self' blob:".($mail ? ' data:' : '').(\App\Bunny::ready() ? ' https://'.\App\Bunny::host()."; connect-src 'self' https://video.bunnycdn.com" : '')."; frame-ancestors ".($mail ? "'self'" : "'none'")."; form-action 'self'; object-src 'none'; frame-src ".($mail ? "'self' " : '')."https://www.youtube-nocookie.com https://player.vimeo.com".(\App\Bunny::ready() ? ' https://player.mediadelivery.net' : '')."; base-uri 'none'");
        $response->headers->set('Referrer-Policy', $request->is('admin/website*') ? 'same-origin' : 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // The browser never asks a visitor for these. The microphone is for voice notes, and only after a press on its button.
        $response->headers->set('Permissions-Policy', 'camera=(), geolocation=(), microphone=(self), usb=(), serial=(), hid=(), bluetooth=(), midi=()');

        if (! app()->environment('production')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return $response;
    }
}
