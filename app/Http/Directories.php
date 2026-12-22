<?php

namespace App\Http;

use App\Impersonation;
use App\Registry;
use App\Reports\Definition;
use App\Reports\LgeasReport;
use App\Reports\PeopleReport;
use App\Reports\Reports;
use App\Reports\SchoolsReport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Phase 3B directories: schools, LGEA offices, learners and staff. Each page renders a ReportResult, and the
 * export buttons write the same result, so screen and files always agree. Figures are live and scoped.
 */
class Directories
{
    const PER_PAGE = 25;

    private function guard(Definition $d): void
    {
        abort_unless(app(Registry::class)->units(auth()->user(), $d->permission())->exists(), 403);
    }

    private function page(array $rows, Request $r): LengthAwarePaginator
    {
        $page = max(1, $r->integer('page', 1));

        return (new LengthAwarePaginator(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($rows), self::PER_PAGE, $page, ['path' => $r->url()]))->withQueryString();
    }

    /** Office users the signed-in user can enter at each unit, for the eye button. Only for the visible page. */
    private function entries(array $units): array
    {
        $actor = auth()->user();
        return Impersonation::batch(function () use ($actor, $units) {
            $out = [];
            foreach (array_unique($units) as $unit) {
                $out[$unit] = Impersonation::candidates($actor, $unit);
            }

            return $out;
        });
    }

    private function modal(): array
    {
        $actor = auth()->user();
        $root = app(Registry::class)->root($actor, 'impersonate.view') || app(Registry::class)->root($actor, 'impersonate.act');

        return ['defaultMode' => Impersonation::defaultMode($actor), 'root' => $root,
            'canEnter' => app(Registry::class)->units($actor, 'impersonate.view')->exists() || app(Registry::class)->units($actor, 'impersonate.act')->exists()];
    }

    private function respond(Definition $d, Request $r, callable $extra, string $view)
    {
        $this->guard($d);
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS), 'page' => 'nullable|integer|min:1']);
        $result = $d->result($r);
        if ($r->filled('export')) {
            return Reports::export($result, $r->input('export'));
        }
        $rows = $this->page($result->rows, $r);

        return view($view, ['result' => $result, 'rows' => $rows, 'canExport' => Reports::canExport(), 'query' => $r->except('page', 'export')] + $this->modal() + $extra($result, $rows));
    }

    public function schools(Request $r)
    {
        $d = new SchoolsReport;
        $this->guard($d);
        if ($r->filled('lgea')) {
            abort_unless(app(Registry::class)->units(auth()->user(), 'directory-read')->where(['id' => $r->integer('lgea'), 'kind' => 'lgea'])->exists(), 403);
        }

        return $this->respond($d, $r, function ($result, $rows) use ($d) {
            $all = $d->rows([]);
            $stats = ['total' => count($all), 'active' => count(array_filter($all, fn ($s) => $s['_active'])), 'learners' => array_sum(array_column($all, 'learners'))];
            $stats['inactive'] = $stats['total'] - $stats['active'];
            $lgeas = app(Registry::class)->units(auth()->user(), 'directory-read')->where('kind', 'lgea')->orderBy('name')->get(['id', 'name']);

            return ['stats' => $stats, 'lgeas' => $lgeas, 'entries' => $this->entries(array_column($rows->items(), '_unit'))];
        }, 'directories.schools');
    }

    public function lgeas(Request $r)
    {
        $d = new LgeasReport;

        return $this->respond($d, $r, fn ($result, $rows) => ['entries' => $this->entries(array_column($rows->items(), '_unit'))], 'directories.lgeas');
    }

    public function people(Request $r, string $kind)
    {
        $kind = $kind === 'learners' ? 'learner' : 'staff';
        $d = new PeopleReport($kind);
        $this->guard($d);
        $registry = app(Registry::class);
        $schools = $registry->units(auth()->user(), "$kind.view")->where('kind', 'school')->orderBy('name')->get(['id', 'name', 'code']);
        // A user posted at one school sees that school by default; wider users see their whole scope.
        if (! $r->has('unit') && $schools->count() === 1) {
            $r->merge(['unit' => $schools->first()->id]);
        }
        if ($r->filled('unit')) {
            abort_unless($schools->contains('id', $r->integer('unit')), 403);
        }

        return $this->respond($d, $r, function ($result, $rows) use ($d, $r, $kind, $schools) {
            $all = $d->rows(array_filter(['unit' => $r->input('unit')]));
            $tiles = ['total' => count($all), 'active' => count(array_filter($all, fn ($p) => $p['_active'])), 'male' => count(array_filter($all, fn ($p) => $p['_gender'] === 'male')),
                'female' => count(array_filter($all, fn ($p) => $p['_gender'] === 'female'))];
            $tiles['inactive'] = $tiles['total'] - $tiles['active'];
            $unit = $r->filled('unit') ? $r->integer('unit') : null;
            $classes = $kind === 'learner' && $unit ? DB::table('class_groups')->where('unit_id', $unit)->orderBy('name')->get(['id', 'name']) : collect();
            $sessions = $kind === 'learner' ? DB::table('catalog')->where(['type' => 'session', 'active' => 1])->whereIn('id', DB::table('class_groups')->whereIn('unit_id', $schools->pluck('id'))->select('session'))->orderByDesc('starts')->get(['id', 'name']) : collect();
            $users = array_filter(array_column($rows->items(), '_user'));
            $enter = Impersonation::batch(fn () => collect($users)->mapWithKeys(fn ($id) => [$id => Impersonation::modesFor(\App\Models\User::find($id))])->all());
            $right = $kind === 'learner' ? 'learner.create' : 'staff.onboard';

            return ['kind' => $kind, 'tiles' => $tiles, 'schools' => $schools, 'unit' => $unit, 'classes' => $classes, 'sessions' => $sessions, 'enter' => $enter,
                'canAdmit' => $unit ? app(\App\Education::class)->units($right)->where('units.id', $unit)->exists() : app(\App\Education::class)->units($right)->exists(),
                'opens' => $kind === 'staff' ? \App\StaffRecord::opens() : [], 'canCard' => \App\Ops::can('cards.issue')];
        }, 'directories.people');
    }
}
