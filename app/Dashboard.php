<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 3A role dashboards and dashboard context. The context unit only narrows what is shown: every figure is
 * intersected with Registry::units(user, right), so choosing a context can never widen server-side scope.
 * Figures that need Phase 4+ academic data are reported as unavailable rather than estimated.
 */
class Dashboard
{
    /** True while sample-tagged people exist (Phase 4A notice; nsubeb:sample-purge clears it). */
    public static function hasSample(): bool
    {
        return DB::table('people')->where('extra', 'like', '%"sample":true%')->whereNull('archived_at')->exists();
    }

    const PENDING = 'Available after academic setup';

    /** Units the user is directly assigned to (active role, active unit). These are the only selectable contexts. */
    public static function contexts(?User $u)
    {
        if (! $u) {
            return collect();
        }

        return DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('units as u', 'u.id', 'a.unit_id')->where('a.user_id', $u->id)
            ->whereNull('a.revoked_at')->where(['r.active' => 1, 'u.active' => 1])->orderByRaw("field(u.kind,'hq','department','unit','lgea','school')")->orderBy('u.name')
            ->select('u.id', 'u.name', 'u.kind', 'u.code')->distinct()->get()->keyBy('id');
    }

    public static function contextUnit(?User $u): ?int
    {
        $options = self::contexts($u);
        if ($options->isEmpty()) {
            if ($u && ($p = DB::table('people')->where('user_id', $u->id)->first())) {
                return (int) DB::table($p->kind === 'staff' ? 'postings' : 'enrolments')->where(['person_id' => $p->id, 'current' => 1])->value('unit_id') ?: null;
            }

            return null;
        }
        $chosen = (int) ($u->id === auth()->id() ? Ui::pref('context_unit') : $u->preference('context_unit'));

        return $options->has($chosen) ? $chosen : (int) $options->keys()->first();
    }

    /** Units in the user's scope for a right, limited to the context unit and its descendants. */
    public static function scoped(User $u, string $right, int $context): array
    {
        $mine = app(Registry::class)->units($u, $right)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_intersect($mine, Ops::below($context)));
    }

    private static function figure(string $label, $value, string $icon, ?string $url, string $sub = ''): array
    {
        return compact('label', 'value', 'icon', 'url', 'sub');
    }

    private static function staff(array $units): int
    {
        return $units ? DB::table('postings as h')->join('people as p', 'p.id', 'h.person_id')->whereIn('h.unit_id', $units)->where('h.current', 1)->whereNull('p.archived_at')->distinct()->count('p.id') : 0;
    }

    private static function learners(array $units): int
    {
        return $units ? DB::table('enrolments as e')->join('people as p', 'p.id', 'e.person_id')->whereIn('e.unit_id', $units)->where('e.current', 1)->whereNull('e.closed_on')->whereNull('p.archived_at')->distinct()->count('p.id') : 0;
    }

    /** Open-enrolment learners by gender code (gender-male, gender-female), for the school dashboard sub-line. */
    private static function learnerSplit(array $units): array
    {
        return $units ? DB::table('enrolments as e')->join('people as p', 'p.id', 'e.person_id')->leftJoin('catalog as g', 'g.id', 'p.gender')->whereIn('e.unit_id', $units)
            ->where('e.current', 1)->whereNull('e.closed_on')->whereNull('p.archived_at')->groupBy('g.code')->selectRaw('g.code, count(distinct p.id) as n')->pluck('n', 'code')->all() : [];
    }

    /** Staff with a current posting split by the work catalog eligible flag (1 = teaching). */
    private static function staffSplit(array $units): array
    {
        return $units ? DB::table('postings as h')->join('people as p', 'p.id', 'h.person_id')->leftJoin('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))
            ->leftJoin('catalog as w', 'w.id', 'a.work')->whereIn('h.unit_id', $units)->where('h.current', 1)->whereNull('p.archived_at')
            ->groupByRaw('coalesce(w.eligible,0)')->selectRaw('coalesce(w.eligible,0) as teaching, count(distinct p.id) as n')->pluck('n', 'teaching')->all() : [];
    }

    /** Hero facts for a school context: name, location and chips. Everything comes from the registry. */
    public static function school(int $unit): array
    {
        $s = DB::table('units as u')->leftJoin('units as l', 'l.id', 'u.parent_id')->leftJoin('lgas as g', 'g.id', 'u.lga_id')->leftJoin('school_profiles as sp', 'sp.unit_id', 'u.id')
            ->leftJoin('catalog as ow', 'ow.id', 'sp.ownership')->leftJoin('classifications as c', 'c.id', 'u.classification_id')->where('u.id', $unit)
            ->first(['u.name', 'u.code', 'l.name as lgea', 'g.name as lga', 'sp.address', 'ow.name as ownership', 'c.name as type']);
        $session = DB::table('catalog')->where(['type' => 'session', 'active' => 1])->where('starts', '<=', today())->where('ends', '>=', today())->orderByDesc('starts')->value('name');

        return ['name' => $s->name, 'initials' => Ui::initials($s->name), 'location' => trim(($s->address ? $s->address.', ' : '').($s->lga ?? ''), ', '),
            'chips' => array_values(array_filter([$s->lgea, $s->type, $s->ownership ? $s->ownership.' school' : null, $session ? 'Session '.$session : 'Session not set'])), 'code' => $s->code];
    }

    /** Role for the dashboard, from the context unit kind and the user's links. Never from role names. */
    public static function role(User $u, ?int $context): string
    {
        if (DB::table('people')->where(['user_id' => $u->id, 'kind' => 'learner'])->exists() && ! self::contexts($u)->contains(fn ($c) => $c->kind !== 'school')) {
            if (! Ops::can('classes.all') && ! Ops::can('lesson.write')) {
                return 'learner';
            }
        }
        $kind = $context ? DB::table('units')->where('id', $context)->value('kind') : null;

        return match (true) {
            in_array($kind, ['hq', 'department', 'unit'], true) => 'hq',
            $kind === 'lgea' => 'lgea',
            $kind === 'school' && $context && Ops::can('classes.all', $context) => 'school',
            $kind === 'school' && $context && Ops::can('lesson.write', $context) => 'teacher',
            default => 'none',
        };
    }

    public static function figures(User $u): array
    {
        $context = self::contextUnit($u);
        if (! $context) {
            return ['role' => 'none', 'context' => null, 'figures' => []];
        }
        $role = self::role($u, $context);
        $f = [];
        $schools = fn () => DB::table('units')->whereIn('id', self::scoped($u, 'school.view', $context))->where(['kind' => 'school', 'active' => 1]);
        switch ($role) {
            case 'hq':
            case 'lgea':
                if ($role === 'hq') {
                    $f[] = self::figure('Education authorities', DB::table('units')->whereIn('id', self::scoped($u, 'directory-read', $context))->where(['kind' => 'lgea', 'active' => 1])->count(), 'map', '/lgeas', 'Active LGEAs in your scope');
                }
                $f[] = self::figure('Schools', $schools()->count(), 'school', '/schools', 'Active schools');
                $posts = self::scoped($u, 'staff.view', $context);
                $offices = DB::table('units')->whereIn('id', $posts)->whereIn('kind', OfficeStaff::KINDS)->pluck('id')->all();
                $f[] = self::figure('School staff', self::staff(array_values(array_diff($posts, $offices))), 'users', '/staff', 'With a current posting');
                $f[] = self::figure('Management staff', self::staff($offices), 'building-2', '/office-staff', $role === 'hq' ? 'SUBEB and LGEA offices' : 'In the LGEA office');
                $f[] = self::figure('Learners', self::learners(self::scoped($u, 'learner.view', $context)), 'graduation-cap', '/learners', 'With an open enrolment');
                $f[] = self::figure('Class arms', null, 'layers', null, self::PENDING);
                $open = DB::table('findings')->whereIn('unit_id', self::scoped($u, 'inspection.view', $context))->whereIn('state', ['open', 'in_progress'])->count();
                $f[] = self::figure('Open inspection actions', $open, 'clipboard-list', '/inspections', 'Findings not yet resolved');
                break;
            case 'school':
                $learnerUnits = self::scoped($u, 'learner.view', $context);
                $split = self::learnerSplit($learnerUnits);
                $f[] = self::figure('Total enrolment', self::learners($learnerUnits), 'graduation-cap', '/learners', 'Male '.($split['gender-male'] ?? 0).' · Female '.($split['gender-female'] ?? 0));
                $staffUnits = self::scoped($u, 'staff.view', $context);
                $work = self::staffSplit($staffUnits);
                $f[] = self::figure('Staff strength', self::staff($staffUnits), 'users', '/staff', 'Teaching '.($work[1] ?? 0).' · Non-teaching '.($work[0] ?? 0));
                $f[] = self::figure('Classes and arms', null, 'layers', null, self::PENDING);
                $f[] = self::figure('Lesson notes awaiting review', DB::table('lesson_notes')->whereIn('unit_id', self::scoped($u, 'lesson.review', $context))->where('state', 'submitted')->count(), 'notebook-pen', '/lessons?state=submitted', 'Submitted by teachers');
                $f[] = self::figure('Active identity cards', DB::table('id_cards')->whereIn('unit_id', self::scoped($u, 'cards.view', $context))->where('state', 'active')->count(), 'id-card', '/cards', 'Issued and not revoked');
                break;
            case 'teacher':
                $f[] = self::figure('My classes', null, 'presentation', null, self::PENDING);
                $f[] = self::figure('My lesson notes', DB::table('lesson_notes')->where('author', $u->id)->whereIn('unit_id', self::scoped($u, 'lesson.write', $context))->count(), 'notebook-pen', '/lessons', 'All states');
                $f[] = self::figure('Returned for changes', DB::table('lesson_notes')->where(['author' => $u->id, 'state' => 'returned'])->count(), 'rotate-ccw', '/lessons?state=returned', 'Need your attention');
                $f[] = self::figure('Diary entries this week', DB::table('diary_entries')->where('author', $u->id)->where('day', '>=', today()->startOfWeek()->toDateString())->count(), 'calendar-check', '/lessons', 'Since Monday');
                break;
            case 'learner':
                $me = DB::table('people')->where(['user_id' => $u->id, 'kind' => 'learner'])->first();
                $released = DB::table('result_sheets')->where('state', 'released')->whereIn('id', DB::table('scores')->where('person_id', $me->id)->select('sheet_id'))->count();
                $f[] = self::figure('Published results', $released, 'clipboard-check', '/results/mine', 'Report cards released to you');
                $class = DB::table('placements')->where(['person_id' => $me->id, 'current' => 1])->value('class_id');
                $f[] = $class ? self::figure('Tests available', (($mine = LearnerOptions::mine()) ? Cbt::visible($mine)->where(['t.state' => 'published', 't.kind' => 'assessed'])->where('t.closes_at', '>=', now())->count() : 0), 'monitor-check', '/cbt', 'Open or upcoming')
                    : self::figure('Tests available', null, 'monitor-check', null, self::PENDING);
                $card = DB::table('id_cards')->where(['person_id' => $me->id, 'current' => 1])->first();
                $f[] = self::figure('Identity card', $card ? Cards::status($card) : 'none', 'id-card', '/cards/mine', $card ? 'Valid until '.$card->valid_until : 'No card issued yet');
                break;
        }

        return ['role' => $role, 'context' => $context, 'figures' => $f];
    }
}
