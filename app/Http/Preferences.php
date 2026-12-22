<?php

namespace App\Http;

use App\Dashboard;
use Illuminate\Http\Request;

// Per-user interface preferences, stored server-side. The context unit must be one of the user's own assignment
// units; it changes what the dashboard shows, never what the server allows.
class Preferences
{
    public function __invoke(Request $r)
    {
        $d = $r->validate(['theme' => 'nullable|in:light,dark,system', 'sidebar' => 'nullable|in:full,rail', 'context_unit' => 'nullable|integer']);
        $user = $r->user();
        $impersonating = \App\Impersonation::active();
        // While impersonating, preferences live in the session only so the impersonated account is not changed.
        $prefs = $impersonating ? $r->session()->get('ui.preferences', []) : ($user->preferences ?? []);
        if (isset($d['context_unit'])) {
            abort_unless(Dashboard::contexts($user)->has($d['context_unit']), 422, 'Choose one of your own units.');
            $prefs['context_unit'] = $d['context_unit'];
        }
        foreach (['theme', 'sidebar'] as $k) {
            if (isset($d[$k])) {
                $prefs[$k] = $d[$k];
            }
        }
        // Saved quietly: interface preferences are not audited events, and the change is not an action on behalf of anyone.
        if ($impersonating) {
            $r->session()->put('ui.preferences', $prefs);
        } else {
            $user->forceFill(['preferences' => $prefs])->saveQuietly();
        }

        return $r->expectsJson() ? response()->noContent() : back();
    }
}
