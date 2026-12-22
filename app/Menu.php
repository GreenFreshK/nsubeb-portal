<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Builds the sidebar from config/menu.php. An item is shown only when the user holds its permission through an
 * active assignment (that is, Registry::units(user, code) is not empty), and, for root items, at an HQ unit.
 * This is presentation only: every route still performs its own server-side check.
 */
class Menu
{
    /** permission code => true when held anywhere; 'root:'.code when held at an HQ unit. One query. */
    public static function held(User $u): array
    {
        $rows = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('units as u', 'u.id', 'a.unit_id')
            ->join('permission_role as pr', 'pr.role_id', 'a.role_id')->join('permissions as p', 'p.id', 'pr.permission_id')
            ->where('a.user_id', $u->id)->whereNull('a.revoked_at')->where(['r.active' => 1, 'u.active' => 1])->select('p.code', 'u.kind')->distinct()->get();
        $held = [];
        foreach ($rows as $r) {
            $held[$r->code] = true;
            if ($r->kind === 'hq') {
                $held['root:'.$r->code] = true;
            }
        }

        // Subject developers are named by headquarters for a time, not through a role.
        if (Content::assignments($u->id)->isNotEmpty()) {
            $held['content.develop'] = true;
        }

        return $held;
    }

    public static function audience(User $u, array $rule, array $held, $kinds, ?string $person): bool
    {
        if (isset($rule['person'])) {
            return $person === $rule['person'];
        }
        if (isset($rule['assignment']) && ! $kinds->intersect($rule['assignment'])->count()) {
            return false;
        }

        return ! isset($rule['permission']) || (bool) array_intersect_key($held, array_flip((array) $rule['permission']));
    }

    /** Visible sections with nested items, in order. Planned items are never returned. */
    public static function build(?User $u, ?string $path = null): array
    {
        if (! $u) {
            return [];
        }
        $held = self::held($u);
        $kinds = DB::table('assignments as a')->join('units as u', 'u.id', 'a.unit_id')->join('roles as r', 'r.id', 'a.role_id')->where('a.user_id', $u->id)
            ->whereNull('a.revoked_at')->where(['u.active' => 1, 'r.active' => 1])->distinct()->pluck('u.kind');
        $person = DB::table('people')->where('user_id', $u->id)->whereNull('archived_at')->value('kind');
        $path = '/'.ltrim($path ?? request()->getPathInfo(), '/');
        $items = collect(config('menu.items'))->filter(fn ($i) => empty($i['planned']))
            ->filter(fn ($i) => isset($held[(! empty($i['root']) ? 'root:' : '').$i['permission']]));
        $sections = [];
        foreach (collect(config('menu.sections'))->sortBy('order') as $key => $section) {
            if (! self::audience($u, $section['audience'], $held, $kinds, $person)) {
                continue;
            }
            $mine = $items->where('section', $key)->sortBy('order');
            $tree = [];
            foreach ($mine->filter(fn ($i) => empty($i['parent'])) as $item) {
                $children = $mine->filter(fn ($c) => ($c['parent'] ?? null) === $item['key'])->values()->all();
                if ($item['url'] === null && ! $children) {
                    continue;
                }
                $item['children'] = $children;
                $tree[] = $item;
            }
            if ($tree) {
                $sections[] = ['key' => $key, 'label' => $section['label'], 'items' => $tree];
            }
        }

        return self::markActive($sections, $path);
    }

    /** The longest matching URL is active; its parent opens. */
    private static function markActive(array $sections, string $path): array
    {
        $best = '';
        $match = fn ($url) => $url && ($path === $url || str_starts_with($path, rtrim($url, '/').'/'));
        foreach ($sections as $s) {
            foreach ($s['items'] as $i) {
                foreach (array_merge([$i], $i['children']) as $x) {
                    if ($match($x['url']) && strlen($x['url']) > strlen($best)) {
                        $best = $x['url'];
                    }
                }
            }
        }
        foreach ($sections as &$s) {
            foreach ($s['items'] as &$i) {
                $i['active'] = $i['url'] === $best;
                foreach ($i['children'] as &$c) {
                    $c['active'] = $c['url'] === $best;
                }
                $i['open'] = $i['active'] || collect($i['children'])->contains('active', true);
            }
        }

        return $sections;
    }

    /** Flat list of visible links for the search box and tests. */
    public static function links(array $sections): array
    {
        $out = [];
        foreach ($sections as $s) {
            foreach ($s['items'] as $i) {
                foreach (array_merge([$i], $i['children']) as $x) {
                    if ($x['url']) {
                        $out[] = ['section' => $s['label'], 'label' => $x['label'], 'url' => $x['url']];
                    }
                }
            }
        }

        return $out;
    }

    /** Every icon name used by the menu, for building the vendored sprite. */
    public static function icons(): array
    {
        return collect(config('menu.items'))->pluck('icon')->unique()->values()->all();
    }
}
