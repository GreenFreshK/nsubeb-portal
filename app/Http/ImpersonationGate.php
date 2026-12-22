<?php

namespace App\Http;

use App\Impersonation;
use App\Models\User;
use App\Registry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;

// Runs on every web request. Ends expired, closed or no-longer-eligible impersonation sessions and
// blocks every change in view mode. Actions that are blocked in act mode use Impersonation::guard().
class ImpersonationGate
{
    public function handle($request, $next)
    {
        View::share('impersonation', null);
        if (! $request->hasSession() || ! $request->session()->has(Impersonation::KEY)) {
            return $next($request);
        }
        Impersonation::forget();
        $row = Impersonation::current();
        $why = null;
        if (! $row || $row->ended_at !== null) {
            $why = 'ended';
        } elseif (now()->greaterThanOrEqualTo($row->expires_at)) {
            $why = 'expired';
        } elseif ((int) $row->target_id !== (int) Auth::id()) {
            $why = 'invalid';
        } else {
            $actor = User::find($row->actor_id);
            $target = User::find($row->target_id);
            if (! $actor || ! $target || Impersonation::refusal($actor, $target, $row->mode, true) !== null) {
                $why = 'revoked';
            }
        }
        if ($why) {
            Impersonation::end($request, $why);

            return redirect('/dashboard')->with('status', "Impersonation ended ($why). You are back in your own account.");
        }
        if ($row->mode === 'view' && ! in_array($request->method(), ['GET', 'HEAD'], true) && ! in_array($request->path(), ['impersonation/stop', 'preferences'], true)) {
            Registry::audit('impersonation.blocked', ['action' => 'view-mode-change', 'session' => $row->id, 'path' => $request->path(), 'method' => $request->method()]);

            return back()->withErrors(['impersonation' => 'View-only impersonation: changes are not allowed. Return to your account to make changes.']);
        }
        View::share('impersonation', Impersonation::banner());
        $response = $next($request);
        if (($response->exception ?? null) instanceof \App\ImpersonationBlocked) {
            Registry::audit('impersonation.blocked', ['action' => $response->exception->action, 'session' => $row->id, 'path' => $request->path(), 'method' => $request->method()]);
        }

        return $response;
    }
}
