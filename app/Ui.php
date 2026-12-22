<?php

namespace App;

use Illuminate\Support\Facades\DB;

// Presentation helpers for the admin shell. Nothing here grants or checks access.
class Ui
{
    public static function pref(string $key, $default = null)
    {
        $user = auth()->user();
        if (! $user) {
            return $default;
        }
        if (Impersonation::active()) {
            $session = request()->session()->get('ui.preferences', []);
            if (array_key_exists($key, $session)) {
                return $session[$key];
            }
        }

        return $user->preference($key, $default);
    }

    /** Active rows of a reference list, in order. */
    public static function refs(string $type)
    {
        return DB::table('catalog')->where(['type' => $type, 'active' => 1])->orderBy('position')->orderBy('name')->get();
    }

    public static function theme(): string
    {
        $t = self::pref('theme', 'system');

        return in_array($t, ['light', 'dark', 'system'], true) ? $t : 'system';
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $name)));

        return strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }

    /** Notices available now for the dashboard unit (the existing in-app inbox). */
    /** The passport photo of the signed-in member of staff, for the avatar, or null. */
    public static function photo(): ?string
    {
        $me = Ops::me();
        if ($me?->kind !== 'staff') {
            return null;
        }
        $has = DB::table('registry_files as f')->join('catalog as c', 'c.id', 'f.document')->where(['f.person_id' => $me->id, 'c.code' => 'document-passport'])->exists();

        return $has ? "/staff/$me->id/photo" : null;
    }

    public static function notices(?int $unit): int
    {
        if (! $unit) {
            return 0;
        }
        $muted = DB::table('muted_events')->where('user_id', auth()->id())->pluck('event');

        return DB::table('inbox as i')->join('print_versions as v', 'v.id', 'i.version_id')->where('i.unit_id', $unit)->where('i.available', '<=', now())
            ->where('i.available', '>=', now()->subDays(30))->whereNotIn('v.event', $muted)->count();
    }

    /** Role names and the main unit, for the sidebar user card. */
    public static function identity(): array
    {
        $u = auth()->user();
        $rows = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('units as n', 'n.id', 'a.unit_id')->where('a.user_id', $u->id)->whereNull('a.revoked_at')
            ->orderByRaw("field(n.kind,'hq','department','unit','lgea','school')")->get(['r.name as role', 'n.name as unit']);

        return ['role' => $rows->pluck('role')->unique()->implode(', ') ?: 'Account', 'unit' => $rows->first()->unit ?? ''];
    }
}
