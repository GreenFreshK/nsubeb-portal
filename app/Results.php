<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8: online results (R04). Adapted from the KEMIS marks, grade-band, behavioural and publish-result patterns,
 * rebuilt around a single integer-tenths calculator used by the screen, report cards, broadsheets, Excel, PDF,
 * the learner view and statewide intelligence.
 */
class Results
{
    public function __construct(private Education $e) {}

    // ---- Scheme definitions -------------------------------------------------------------------------------

    /** Lines "code, name, maximum" and "minimum, grade, remark". Parsed and validated; never executed. */
    public static function schemeBody(Request $r): array
    {
        $d = $r->validate(['components' => 'required|string|max:2000', 'bands' => 'required|string|max:2000', 'pass_mark' => 'required|numeric|min:0|max:100',
            'behaviour_scale' => 'required|integer|min:0|max:10', 'education' => 'nullable|array', 'education.*' => 'exists:catalog,code,type,education']);
        $e = app(Education::class);
        $components = [];
        foreach (array_filter(array_map('trim', preg_split('/\R/', $d['components']))) as $line) {
            $p = array_map('trim', explode(',', $line));
            $e->check(count($p) === 3 && preg_match('/^[a-z][a-z0-9_]{0,30}$/D', $p[0]) && strlen($p[1]) && strlen($p[1]) <= 60 && self::tenths($p[2]) !== null && self::tenths($p[2]) > 0 && self::tenths($p[2]) <= 10000,
                "Component line \"$line\" must be: code, name, maximum (up to one decimal place).");
            $e->check(! isset($components[$p[0]]), "Component code {$p[0]} is repeated.");
            $components[$p[0]] = ['code' => $p[0], 'name' => $p[1], 'max' => self::tenths($p[2]) / 10];
        }
        $e->check(count($components) >= 1 && count($components) <= 12, 'Use between 1 and 12 components.');
        $bands = [];
        foreach (array_filter(array_map('trim', preg_split('/\R/', $d['bands']))) as $line) {
            $p = array_map('trim', explode(',', $line));
            $e->check(count($p) === 3 && self::tenths($p[0]) !== null && self::tenths($p[0]) <= 1000 && strlen($p[1]) && strlen($p[1]) <= 8 && strlen($p[2]) <= 60, "Band line \"$line\" must be: minimum percentage, grade, remark.");
            $bands[] = ['min' => self::tenths($p[0]) / 10, 'grade' => $p[1], 'remark' => $p[2]];
        }
        usort($bands, fn ($a, $b) => $b['min'] <=> $a['min']);
        $e->check(count($bands) >= 1 && count($bands) <= 15 && end($bands)['min'] == 0 && count(array_unique(array_column($bands, 'min'))) === count($bands), 'Bands need distinct minimums and one band starting at 0.');

        return ['components' => array_values($components), 'bands' => $bands, 'pass_mark' => (float) $d['pass_mark'], 'behaviour_scale' => (int) $d['behaviour_scale'], 'education' => $d['education'] ?? []];
    }

    /** Parse a score with at most one decimal place into integer tenths. */
    public static function tenths($value): ?int
    {
        $value = trim((string) $value);

        return preg_match('/^\d{1,4}(\.\d)?$/D', $value) ? (int) round(((float) $value) * 10) : null;
    }

    public static function fmt(?int $tenths): string
    {
        return $tenths === null ? '-' : intdiv($tenths, 10).'.'.($tenths % 10);
    }

    public function schemes(Request $r)
    {
        $units = Ops::units('results.manage');
        abort_if($units->isEmpty(), 403);
        $unit = Ops::home('results.manage', $r);
        if ($r->isMethod('post')) {
            return DB::transaction(function () use ($r, $unit) {
                if ($r->filled('id')) {
                    Ops::transition('assessment_scheme', 'results.manage', $r->integer('id'), $r->validate(['action' => 'required|in:publish,archive'])['action']);
                } else {
                    $m = $r->validate(['code' => 'required|regex:/^[a-z][a-z0-9-]{1,40}$/D', 'title' => 'required|string|max:120', 'effective' => 'required|date_format:Y-m-d']);
                    Ops::draft('assessment_scheme', 'results.manage', $unit, $m['code'], $m['title'], self::schemeBody($r), $m['effective']);
                }

                return redirect("/results/schemes?unit=$unit")->with('status', 'Assessment scheme saved.');
            });
        }
        $versions = DB::table('definitions')->where(['family' => 'assessment_scheme', 'unit_id' => $unit])->orderBy('code')->orderByDesc('version')->get();
        $inherited = Ops::definitions('assessment_scheme', $unit);
        $educations = DB::table('catalog')->where(['type' => 'education', 'active' => 1])->orderBy('position')->get();
        $copy = $r->filled('copy') ? DB::table('definitions')->where('family', 'assessment_scheme')->whereIn('unit_id', Scope::path($unit))->find($r->integer('copy')) : null;

        return view('operations.result-schemes', compact('units', 'unit', 'versions', 'inherited', 'educations', 'copy'));
    }

    /** Scheme for a class: closest published version effective at the term start that applies to the class's education level. */
    public static function schemeFor($class, $term)
    {
        $education = DB::table('catalog as l')->join('catalog as e', 'e.id', 'l.parent_id')->where('l.id', $class->level)->value('e.code');
        $date = $term->starts && $term->starts <= today()->toDateString() ? $term->starts : today()->toDateString();
        // The level's result format (App\ResultFormat) decides the CAs, the exam and what the report card shows.
        // Each session has its own format: a class of an earlier session never gets a later one.
        $format = $education ? ResultFormat::for($education, (string) DB::table('catalog')->where('id', $class->session)->value('name')) : null;
        if ($format) {
            return $format;
        }

        return Ops::definitions('assessment_scheme', $class->unit_id, $date)->reject(fn ($d) => str_starts_with($d->code, ResultFormat::PREFIX))->first(function ($d) use ($education) {
            $only = json_decode($d->body, true)['education'] ?? [];

            return ! $only || in_array($education, $only, true);
        });
    }

    /** Comment results (a choice HQ can make for a level, such as ECCE): the teacher writes a comment and picks a grade for each subject. No CA, exam or average. */
    public static function isComments(?array $scheme): bool
    {
        return ($scheme['type'] ?? 'marks') === 'comments';
    }

    /** Scheme body of a definition, with the grades of $grading when given. */
    public static function bodyWith(object $definition, ?object $grading): array
    {
        $body = json_decode($definition->body, true);
        $g = $grading ? Grading::body($grading) : null;

        return $g ? array_merge($body, ['bands' => $g['bands'], 'pass_mark' => $g['pass_mark']]) : $body;
    }

    /** Grading system in use now for a class and scheme. Schemes made by a school carry their own grades (null). */
    private static function gradingNow(object $definition, int $class): ?object
    {
        if (! isset(json_decode($definition->body, true)['grading'])) {
            return null;
        }
        $level = DB::table('class_groups as c')->join('catalog as l', 'l.id', 'c.level')->join('catalog as e', 'e.id', 'l.parent_id')->where('c.id', $class)->select('l.code as level', 'e.code as education')->first();

        if (! $level) {
            return null;
        }
        // Results entered late in an old session take the grades the rest of that session was locked with.
        $session = DB::table('class_groups')->where('id', $class)->value('session');
        $locked = in_array($session, self::oldSessions(), true) ? ResultFormat::sheets($level->education)->where('c.session', $session)->max('s.grading_id') : null;

        return $locked ? DB::table('definitions')->find($locked) : Standards::gradingFor($level->education, $level->level);
    }

    // ---- Old sessions never change ------------------------------------------------------------------------

    /** Sessions that are closed or come before the current one. */
    private static function oldSessions(): array
    {
        $current = AcademicCalendar::current('session')?->name;

        return DB::table('catalog')->where('type', 'session')->where(fn ($q) => $q->where('status', 'closed')->when($current, fn ($q) => $q->orWhere('name', '<', $current)))->pluck('id')->all();
    }

    /**
     * Locks the results of old sessions: the grades in use, the wording on the report card and the school's name are
     * kept with each sheet, so later changes by HQ never reach them. Called when a session closes or a newer one
     * becomes current, and before the grading changes. What is already locked stays as it is.
     */
    public static function lockOld(): void
    {
        $old = self::oldSessions();
        $sheets = fn () => DB::table('result_sheets as s')->join('class_groups as c', 'c.id', 's.class_id')->whereIn('c.session', $old);
        if (! $old || ! $sheets()->where(fn ($q) => $q->whereNull('s.labels_id')->orWhereNull('s.school')->orWhere(fn ($q) => $q->whereNull('s.grading_id')->whereIn('s.state', ['draft', 'submitted'])))->exists()) {
            return;
        }
        $sheets()->whereNull('s.labels_id')->update(['s.labels_id' => self::labels()]);
        $sheets()->join('units as u', 'u.id', 'c.unit_id')->whereNull('s.school')->update(['s.school' => DB::raw('u.name')]);
        foreach (DB::table('catalog')->where('type', 'education')->pluck('code') as $education) {
            if ($grading = Standards::gradingFor($education)) {
                // Schemes made by a school carry their own grades and need no lock.
                ResultFormat::sheets($education)->join('definitions as d', 'd.id', 's.scheme_id')->where('d.body', 'like', '%"grading":%')->whereIn('c.session', $old)
                    ->whereNull('s.grading_id')->whereIn('s.state', ['draft', 'submitted'])->update(['s.grading_id' => $grading->id]);
            }
        }
    }

    /** Id of the wording in use now: subjects, behaviour traits, rating key and the board's name. Stored once per wording. */
    private static function labels(): int
    {
        $board = Branding::current();
        $body = json_encode(['subjects' => DB::table('catalog')->where('type', 'subject')->orderBy('id')->pluck('name', 'id'),
            'traits' => self::behaviours()->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'domain' => $b->domain, 'active' => (int) $b->active])->values(),
            'key' => DB::table('catalog')->where(['type' => 'behaviour_rating', 'active' => 1])->orderByDesc('position')->get(['position', 'name']),
            'board' => ['state_name' => $board['state_name'], 'board_name' => $board['board_name']]], JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $body);
        DB::table('result_labels')->insertOrIgnore(['hash' => $hash, 'body' => $body, 'created_at' => now()]);

        return (int) DB::table('result_labels')->where('hash', $hash)->value('id');
    }

    /** The wording a sheet was locked with, or null while it still follows the portal. */
    private static function wording(object $sheet): ?object
    {
        return $sheet->labels_id ? json_decode(DB::table('result_labels')->where('id', $sheet->labels_id)->value('body')) : null;
    }

    /**
     * The scheme a sheet is computed with. In the current session an unapproved sheet follows the grading system in use
     * now. Approval, and the end of the session (lockOld), pin the version in result_sheets.grading_id for good.
     */
    public static function scheme(object $sheet): array
    {
        $definition = DB::table('definitions')->find($sheet->scheme_id);
        $pinned = $sheet->grading_id || in_array($sheet->state, ['approved', 'released'], true);
        $grading = $pinned ? ($sheet->grading_id ? DB::table('definitions')->find($sheet->grading_id) : null) : self::gradingNow($definition, $sheet->class_id);

        $body = self::bodyWith($definition, $grading);

        // With a format by level, teachers rate up to the highest value in the rating key.
        return isset($body['grading']) ? ['behaviour_scale' => Behaviour::scale()] + $body : $body;
    }

    /** What a class will be scored with while it has no sheet yet. */
    public static function nextScheme(object $class, object $term): ?array
    {
        $next = self::schemeFor($class, $term);

        return $next ? self::bodyWith($next, self::gradingNow($next, $class->id)) : null;
    }

    // ---- Sheets and access --------------------------------------------------------------------------------

    public function sheet(int $class, int $term, bool $create = false)
    {
        $c = DB::table('class_groups')->find($class);
        $t = DB::table('catalog')->where(['type' => 'term'])->find($term);
        abort_unless($c && $t, 404);
        $this->e->check($t->parent_id === $c->session, 'The term must belong to the class session.');
        $sheet = DB::table('result_sheets')->where(['class_id' => $class, 'term_id' => $term])->first();
        if (! $sheet && $create) {
            $scheme = self::schemeFor($c, $t);
            $this->e->check((bool) $scheme, 'No published assessment scheme applies to this class. Ask a results manager to publish one.');
            DB::table('result_sheets')->insertOrIgnore(['class_id' => $class, 'term_id' => $term, 'scheme_id' => $scheme->id, 'state' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
            $sheet = DB::table('result_sheets')->where(['class_id' => $class, 'term_id' => $term])->first();
            Ops::step('result-sheet', $sheet->id, null, 'draft', null, ['scheme' => $scheme->id, 'version' => $scheme->version]);
        }

        return $sheet;
    }

    public static function subjects(int $class)
    {
        // A class inherits its level's subjects (ClassSubjects, not tied to a session). Deactivated ones are left
        // out; their scores stay recorded.
        $off = collect(ClassSubjects::ofClass($class, false));
        $ids = collect(ClassSubjects::ofClass($class))
            ->merge(DB::table('teaching')->where('class_id', $class)->whereNull('ended')->whereNotNull('subject')->pluck('subject'))->unique()->diff($off);

        return DB::table('catalog')->whereIn('id', $ids)->orderBy('position')->orderBy('name')->get();
    }

    /**
     * Subjects the current user may enter for: all with classes.all, otherwise the subjects they teach in the class.
     * The class teacher also has the subjects that no subject teacher is assigned to (all of them in most primary classes).
     */
    public static function mySubjects($class)
    {
        $all = self::subjects($class->id);
        if (Ops::can('classes.all', $class->unit_id)) {
            return $all;
        }
        $me = Ops::me();
        $taught = DB::table('teaching')->where(['class_id' => $class->id, 'person_id' => $me?->id ?? 0])->whereNull('ended')->pluck('subject');

        if ($taught->contains(null)) {
            $others = DB::table('teaching')->where('class_id', $class->id)->whereNull('ended')->whereNotNull('subject')->where('person_id', '!=', $me->id)->pluck('subject');

            return $all->whereNotIn('id', $others->diff($taught)->all())->values();
        }

        return $all->whereIn('id', $taught->all())->values();
    }

    /** Learners on a sheet: placed in the class at any time in the term, plus anyone who already has scores. */
    public static function learners($sheet)
    {
        $class = DB::table('class_groups')->find($sheet->class_id);
        $term = DB::table('catalog')->find($sheet->term_id);
        $from = $term->starts ?? '1900-01-01';
        $to = $term->ends ?? '2999-12-31';
        $placed = DB::table('placements')->where('class_id', $class->id)->where('starts', '<=', $to)->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>', $from))->select('person_id');

        return DB::table('people')->where(fn ($q) => $q->whereIn('id', $placed)->orWhereIn('id', DB::table('scores')->where('sheet_id', $sheet->id)->select('person_id')))
            ->orderBy('surname')->orderBy('first_name')->select('id', 'identifier', 'first_name', 'surname', 'gender')->get();
    }

    // ---- The single calculator ----------------------------------------------------------------------------

    /**
     * Computes every figure from integer tenths. Recorded zeros count. Absent counts as zero but is flagged.
     * A missing component makes the subject incomplete: no total, grade or position. An exempt component is taken out of
     * the maximum for that learner, so the percentage, grade and position rest on the marks the learner could get.
     * Competition ranking (1, 1, 3) is used for ties. Rounding is half up to one decimal place.
     */
    public static function compute($sheet): array
    {
        $scheme = self::scheme($sheet);
        $subjects = self::subjects($sheet->class_id)->keyBy('id');
        $learners = self::learners($sheet);
        $raw = [];
        foreach (DB::table('scores')->where('sheet_id', $sheet->id)->get() as $s) {
            $raw[$s->person_id][$s->subject][$s->component] = ['t' => $s->score === null ? null : (int) round($s->score * 10), 'absent' => (bool) $s->absent, 'exempt' => (bool) $s->exempt, 'note' => $s->note];
            $subjects[$s->subject] ??= DB::table('catalog')->find($s->subject);
        }
        $names = self::wording($sheet)?->subjects;
        foreach ($subjects as $id => $s) {
            $s->name = $names->{$id} ?? $s->name;
        }

        return self::tabulate($scheme, $subjects, $learners, $raw);
    }

    /** The calculation itself, from scores already read: $raw[person][subject][component] = [t (tenths), absent, exempt]. */
    public static function tabulate(array $scheme, $subjects, $learners, array $raw): array
    {
        $comments = self::isComments($scheme);
        $components = $scheme['components'];
        $maxT = array_sum(array_map(fn ($c) => (int) round($c['max'] * 10), $components));
        $half = fn (int $num, int $den) => $den === 0 ? null : intdiv(2 * $num + $den, 2 * $den);
        $out = ['scheme' => $scheme, 'subjects' => $subjects, 'learners' => [], 'stats' => [], 'max_total' => $maxT];
        foreach ($learners as $p) {
            $row = ['person' => $p, 'subjects' => [], 'complete' => 0, 'sum_pct' => 0, 'grand' => 0, 'max' => 0];
            foreach ($subjects as $sid => $subject) {
                $entries = $raw[$p->id][$sid] ?? null;
                if (! $entries) {
                    continue;
                }
                if ($comments) {
                    // The teacher's own words first; without them, the comment that goes with the grade.
                    $chosen = collect($scheme['bands'])->firstWhere('key', intdiv($entries['comment']['t'] ?? 0, 10));
                    $remark = ($entries['comment']['note'] ?? null) ?: ($chosen['remark'] ?? null);
                    $row['subjects'][$sid] = ['cells' => [], 'total' => null, 'pct' => null, 'grade' => $chosen['grade'] ?? null, 'remark' => $remark, 'pass' => false, 'position' => null];
                    $row['complete'] += $chosen || $remark ? 1 : 0;

                    continue;
                }
                $total = 0;
                $complete = true;
                $cells = [];
                $max = $maxT;
                foreach ($components as $c) {
                    $v = $entries[$c['code']] ?? null;
                    if ($v && ($v['exempt'] ?? false)) {
                        $cells[$c['code']] = $v;
                        $max -= (int) round($c['max'] * 10);

                        continue;
                    }
                    if (! $v || ($v['t'] === null && ! $v['absent'])) {
                        $complete = false;
                        $cells[$c['code']] = null;

                        continue;
                    }
                    $cells[$c['code']] = $v;
                    $total += $v['absent'] ? 0 : $v['t'];
                }
                $complete = $complete && $max > 0; // exempt from everything: no result in the subject
                $pct = $complete ? $half($total * 1000, $max) : null;
                $band = $pct === null ? null : collect($scheme['bands'])->first(fn ($b) => $pct >= (int) round($b['min'] * 10));
                $row['subjects'][$sid] = ['cells' => $cells, 'total' => $complete ? $total : null, 'pct' => $pct, 'grade' => $band['grade'] ?? null, 'remark' => $band['remark'] ?? null,
                    'pass' => $pct !== null && $pct >= (int) round($scheme['pass_mark'] * 10), 'position' => null, 'max' => $max, 'rank' => $complete ? ($max === $maxT ? $total : $half($total * $maxT, $max)) : null,
                    'note' => $entries['note']['note'] ?? null];
                if ($complete) {
                    $row['complete']++;
                    $row['sum_pct'] += $pct;
                    $row['grand'] += $total;
                    $row['max'] += $max;
                }
            }
            $row['average'] = $row['complete'] && ! $comments ? $half($row['sum_pct'], $row['complete']) : null;
            $out['learners'][$p->id] = $row;
        }
        $rank = function (array $values) {
            arsort($values);
            $pos = [];
            $i = 0;
            $prev = null;
            $shown = 0;
            foreach ($values as $k => $v) {
                $i++;
                if ($v !== $prev) {
                    $shown = $i;
                    $prev = $v;
                }
                $pos[$k] = $shown;
            }

            return $pos;
        };
        foreach ($subjects as $sid => $subject) {
            $totals = [];
            foreach ($out['learners'] as $pid => $row) {
                if (($row['subjects'][$sid]['rank'] ?? null) !== null) {
                    $totals[$pid] = $row['subjects'][$sid]['rank'];
                }
            }
            if ($totals) {
                foreach ($rank($totals) as $pid => $position) {
                    $out['learners'][$pid]['subjects'][$sid]['position'] = $position;
                }
                $out['stats'][$sid] = ['count' => count($totals), 'mean' => $half(array_sum($totals), count($totals)), 'max' => max($totals), 'min' => min($totals),
                    'passed' => count(array_filter($out['learners'], fn ($row) => $row['subjects'][$sid]['pass'] ?? false))];
            }
        }
        $averages = array_filter(array_map(fn ($row) => $row['average'], $out['learners']), fn ($v) => $v !== null);
        foreach ($rank($averages) as $pid => $position) {
            $out['learners'][$pid]['position'] = $position;
        }
        $out['ranked'] = count($averages);
        $out['class'] = $averages ? ['mean' => $half(array_sum($averages), count($averages)), 'max' => max($averages), 'min' => min($averages)] : null;

        return $out;
    }

    // ---- Screens ------------------------------------------------------------------------------------------

    public function index(Request $r)
    {
        $units = Ops::units('results.view')->union(Ops::units('results.enter'));
        abort_if($units->isEmpty(), 403);
        $d = $r->validate(['unit' => 'nullable|integer', 'class' => 'nullable|integer', 'term' => 'nullable|integer', 'subject' => 'nullable|integer', 'export' => 'nullable|in:xlsx,pdf']);
        $unit = (int) ($d['unit'] ?? $units->first(fn ($u) => $u->kind === 'school')?->id ?? $units->keys()->first());
        abort_unless($units->has($unit), 403);
        $right = Ops::can('results.enter', $unit) ? 'results.enter' : 'results.view';
        $classes = $units[$unit]->kind === 'school' ? Ops::classes($right, $unit) : collect();
        $class = $sheet = $result = $terms = $subjects = null;
        if ($d['class'] ?? null) {
            $class = Ops::classAllowed($right, $d['class']);
            $terms = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $class->session])->orderBy('starts')->get();
            $termId = $d['term'] ?? $terms->first(fn ($t) => $t->starts <= today()->toDateString() && $t->ends >= today()->toDateString())?->id ?? $terms->first()?->id;
            if ($termId) {
                $sheet = $this->sheet($class->id, $termId);
                $d['term'] = $termId;
            }
            $subjects = self::mySubjects($class);
            if ($sheet) {
                $result = self::compute($sheet);
                if ($d['export'] ?? null) {
                    return $this->broadsheet($sheet, $result, $d['export']);
                }
            }
        }
        $subject = ($d['subject'] ?? null) && $subjects ? $subjects->firstWhere('id', $d['subject']) : null;
        $roster = $class && ($d['term'] ?? null) ? ($sheet ? self::learners($sheet) : Ops::roster($class->id)) : collect();
        $scheme = $sheet ? self::scheme($sheet) : ($class && ($d['term'] ?? null) ? self::nextScheme($class, DB::table('catalog')->find($d['term'])) : null);
        $scores = $sheet && $subject ? DB::table('scores')->where(['sheet_id' => $sheet->id, 'subject' => $subject->id])->get()->groupBy('person_id') : collect();
        $behaviours = DB::table('catalog as b')->join('catalog as dm', 'dm.id', 'b.parent_id')->where(['b.type' => 'behaviour', 'b.active' => 1])->orderBy('dm.position')->orderBy('b.position')->select('b.*', 'dm.name as domain')->get();
        $ratings = $sheet ? DB::table('behaviour_ratings')->where('sheet_id', $sheet->id)->get()->groupBy('person_id') : collect();
        $comments = $sheet ? DB::table('result_comments')->where('sheet_id', $sheet->id)->get()->groupBy('person_id') : collect();
        $steps = $sheet ? Ops::steps('result-sheet', $sheet->id) : collect();
        $revisions = $sheet ? DB::table('result_revisions')->where('sheet_id', $sheet->id)->orderByDesc('id')->limit(50)->get() : collect();

        return view('operations.results', compact('units', 'unit', 'classes', 'class', 'terms', 'sheet', 'result', 'subjects', 'subject', 'roster', 'scheme', 'scores', 'behaviours', 'ratings', 'comments', 'steps', 'revisions') + ['term' => $d['term'] ?? null, 'bank' => $sheet ? Behaviour::comments() : []]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['action' => 'required|in:scores,submit,approve,return,release,revise,behaviour', 'class' => 'required|integer', 'term' => 'required|integer']);

        return DB::transaction(function () use ($r, $d) {
            $class = Ops::classAllowed(in_array($d['action'], ['approve', 'return', 'release', 'revise']) ? 'results.view' : 'results.enter', $d['class']);
            $sheet = $this->sheet($class->id, $d['term'], in_array($d['action'], ['scores', 'behaviour']));
            abort_unless($sheet, 404);
            $sheet = DB::table('result_sheets')->lockForUpdate()->find($sheet->id);
            $back = $r->input('from') === 'marks' ? "/marks/remarks?class=$class->id&term={$d['term']}" : '/results?'.http_build_query(['unit' => $class->unit_id, 'class' => $class->id, 'term' => $d['term'], 'subject' => $r->input('subject')]);
            $message = $this->{'act'.ucfirst($d['action'])}($r, $class, $sheet);

            return redirect($back)->with('status', $message);
        });
    }

    private function actScores(Request $r, $class, $sheet): string
    {
        $d = $r->validate(['subject' => 'required|integer', 'score' => 'array', 'score.*' => 'array', 'score.*.*' => 'nullable|string|max:8', 'note' => 'array', 'note.*' => 'nullable|string|max:300'],
            ['note.*.max' => 'A comment can have at most 300 characters.']);
        $comments = self::isComments(self::scheme($sheet));
        $input = $d['score'] ?? [];
        foreach ($d['note'] ?? [] as $person => $note) {
            $input[$person]['note'] = $note;
        }

        return Marks::write($class, $sheet, $d['subject'], $input, 'manual')['saved'].($comments ? ' comment(s) saved.' : ' score(s) saved.');
    }

    private function actBehaviour(Request $r, $class, $sheet): string
    {
        AcademicCalendar::assertWritable($sheet->term_id, 'score_entry');
        $d = $r->validate(['rating' => 'array', 'rating.*' => 'array', 'rating.*.*' => 'nullable|integer|min:1|max:10', 'comment' => 'array', 'comment.*' => 'nullable|string|max:500', 'kind' => 'required|in:teacher,head']);
        if ($d['kind'] === 'head') {
            Ops::allow('results.approve', $class->unit_id);
            $this->e->check($sheet->state !== 'released', 'Released sheets need a revision.');
        } else {
            $this->e->check($sheet->state === 'draft', 'Ratings and teacher comments are entered while the sheet is a draft.');
            $this->e->check(Marks::mayRemark($class), 'Only the class teacher or an officer of the school writes these.');
        }
        $scale = self::scheme($sheet)['behaviour_scale'];
        $learners = self::learners($sheet)->keyBy('id');
        $active = DB::table('catalog')->where(['type' => 'behaviour', 'active' => 1])->pluck('id')->all();
        foreach ($d['rating'] ?? [] as $person => $values) {
            $this->e->check($learners->has((int) $person) && $d['kind'] === 'teacher', 'Invalid rating.');
            foreach ($values as $behaviour => $rating) {
                $this->e->check(in_array((int) $behaviour, $active) && ($rating === null || $rating <= $scale), "Ratings must be between 1 and $scale.");
                $key = ['sheet_id' => $sheet->id, 'person_id' => (int) $person, 'behaviour' => (int) $behaviour];
                $rating === null ? DB::table('behaviour_ratings')->where($key)->delete() : DB::table('behaviour_ratings')->updateOrInsert($key, ['rating' => $rating]);
            }
        }
        foreach ($d['comment'] ?? [] as $person => $body) {
            $this->e->check($learners->has((int) $person), 'Invalid comment.');
            $key = ['sheet_id' => $sheet->id, 'person_id' => (int) $person, 'kind' => $d['kind']];
            blank($body) ? DB::table('result_comments')->where($key)->delete() : DB::table('result_comments')->updateOrInsert($key, ['body' => $body, 'officer' => auth()->id(), 'updated_at' => now(), 'created_at' => now()]);
        }

        return 'Ratings and comments saved.';
    }

    private function actSubmit(Request $r, $class, $sheet): string
    {
        AcademicCalendar::assertWritable($sheet->term_id, 'result_approval');
        $this->e->check($sheet->state === 'draft', 'Only a draft can be submitted.');
        $this->e->check(DB::table('scores')->where('sheet_id', $sheet->id)->exists(), 'Enter scores before submitting.');
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'submitted', 'submitted_by' => auth()->id(), 'updated_at' => now()]);
        Ops::step('result-sheet', $sheet->id, 'draft', 'submitted', $r->input('comment'));

        return 'Sheet submitted for approval.';
    }

    private function approver($class, $sheet): void
    {
        Ops::allow('results.approve', $class->unit_id);
        abort_if($sheet->submitted_by === auth()->id(), 403, 'A different officer must approve.');
        $flow = Ops::workflow('result-sheet');
        abort_unless(Ops::holdsRole($flow?->approval_role, $class->unit_id), 403, 'The configured approval role is required.');
    }

    private function actApprove(Request $r, $class, $sheet): string
    {
        AcademicCalendar::assertWritable($sheet->term_id, 'result_approval');
        \App\Impersonation::guard('results.approve');
        $this->e->check($sheet->state === 'submitted', 'Only a submitted sheet can be approved.');
        $this->approver($class, $sheet);
        // Pins the grades and the wording: later changes do not alter this result.
        $grading = $sheet->grading_id ?? self::gradingNow(DB::table('definitions')->find($sheet->scheme_id), $class->id)?->id;
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'approved', 'approved_by' => auth()->id(), 'grading_id' => $grading, 'labels_id' => $sheet->labels_id ?? self::labels(),
            'school' => $sheet->school ?? DB::table('units')->where('id', $class->unit_id)->value('name'), 'updated_at' => now()]);
        Ops::step('result-sheet', $sheet->id, 'submitted', 'approved', $r->input('comment'), ['totals' => collect(self::compute($sheet)['learners'])->map(fn ($l) => $l['average'])]);

        return 'Sheet approved. Scores are now locked.';
    }

    private function actReturn(Request $r, $class, $sheet): string
    {
        AcademicCalendar::assertWritable($sheet->term_id, 'result_approval');
        \App\Impersonation::guard('results.return');
        $comment = $r->validate(['comment' => 'required|string|min:3|max:500'])['comment'];
        $this->e->check(in_array($sheet->state, ['submitted', 'approved']), 'Only submitted or approved sheets can be returned.');
        $this->approver($class, $sheet);
        // In the current session the sheet follows the portal again. In an old session it stays locked.
        $free = in_array(DB::table('class_groups')->where('id', $class->id)->value('session'), self::oldSessions(), true) ? [] : ['grading_id' => null, 'labels_id' => null, 'school' => null];
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'draft', 'approved_by' => null, 'updated_at' => now()] + $free);
        Ops::step('result-sheet', $sheet->id, $sheet->state, 'draft', $comment);

        return 'Sheet returned to the teachers with your comment.';
    }

    private function actRelease(Request $r, $class, $sheet): string
    {
        AcademicCalendar::assertWritable($sheet->term_id, 'result_publication');
        \App\Impersonation::guard('results.release');
        $this->e->check($sheet->state === 'approved', 'Only approved sheets can be released.');
        Ops::allow('results.release', $class->unit_id);
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'released', 'released_at' => now(), 'updated_at' => now()]);
        Ops::step('result-sheet', $sheet->id, 'approved', 'released', $r->input('comment'));
        Library::send('results.released', $class->unit_id, $sheet->id);

        return 'Results released to learners.';
    }

    /** Reasoned change by the approver, while moderating a submitted sheet or after approval. A released sheet returns to approved and must be released again. */
    private function actRevise(Request $r, $class, $sheet): string
    {
        AcademicCalendar::assertWritable($sheet->term_id, 'score_entry');
        \App\Impersonation::guard('results.revise');
        $d = $r->validate(['subject' => 'required|integer', 'person' => 'required|integer', 'component' => 'required|string|max:32', 'value' => 'nullable|string|max:8', 'grade' => 'nullable|integer', 'note' => 'nullable|string|max:300', 'reason' => 'required|string|min:5|max:240']);
        $this->e->check(in_array($sheet->state, ['submitted', 'approved', 'released']), 'Corrections apply after submission. Edit drafts directly.');
        Ops::allow('results.approve', $class->unit_id);
        if ($sheet->state === 'submitted') {
            $this->approver($class, $sheet);
        }
        $scheme = self::scheme($sheet);
        $comments = $d['component'] === 'comment' && self::isComments($scheme);
        $components = collect($scheme['components'])->keyBy('code')->when($comments, fn ($c) => $c->put('comment', null));
        $this->e->check($components->has($d['component']) && self::learners($sheet)->contains('id', $d['person']) && self::subjects($class->id)->contains('id', $d['subject']), 'Invalid score reference.');
        $key = ['sheet_id' => $sheet->id, 'person_id' => $d['person'], 'subject' => $d['subject'], 'component' => $d['component']];
        $old = DB::table('scores')->where($key)->lockForUpdate()->first();
        $value = strtoupper(trim((string) ($d['value'] ?? '')));
        $note = null;
        if ($comments) {
            // For comment results a blank box keeps what is there.
            $given = trim((string) ($d['grade'] ?? $d['value'] ?? ''));
            $note = trim((string) ($d['note'] ?? ''));
            $this->e->check($given !== '' || $note !== '', 'Write the new comment or choose the new grade.');
            $value = $given !== '' ? $given : ($old?->score === null ? '' : (string) (int) $old->score);
            $note = $note !== '' ? $note : $old?->note;
        }
        [$state, $t, $problem] = $comments ? ['comment', $value === '' ? null : (int) $value * 10, null] : Marks::parse($value, (float) $components[$d['component']]['max'], Marks::decimals($class->unit_id));
        $this->e->check(! $comments || $value === '' || collect($scheme['bands'])->contains(fn ($g) => (string) $g['key'] === $value), 'Choose one of the grades in the list.');
        $this->e->check(! $problem, "The mark $problem.");
        DB::table('result_revisions')->insert(['sheet_id' => $sheet->id, 'person_id' => $d['person'], 'subject' => $d['subject'], 'component' => $d['component'], 'old_score' => $old?->score,
            'new_score' => $t === null ? null : $t / 10, 'old_absent' => (bool) ($old?->absent), 'new_absent' => $state === 'absent', 'old_exempt' => (bool) ($old?->exempt), 'new_exempt' => $state === 'exempt', 'old_note' => $old?->note, 'new_note' => $note, 'reason' => $d['reason'], 'officer' => auth()->id(), 'created_at' => now()]);
        if ($comments) {
            $value === '' && ! $note ? DB::table('scores')->where($key)->delete() : DB::table('scores')->updateOrInsert($key, ['score' => $t === null ? null : $t / 10, 'note' => $note, 'absent' => false, 'exempt' => false, 'source' => 'revision', 'entered_by' => auth()->id(), 'updated_at' => now()]);
        } else {
            Marks::put($sheet->id, $d['person'], $d['subject'], $d['component'], $state, $t, 'revision');
        }
        if ($sheet->state === 'released') {
            DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'approved', 'released_at' => null, 'updated_at' => now()]);
            Ops::step('result-sheet', $sheet->id, 'released', 'approved', 'Revision: '.$d['reason']);
        }

        return 'Revision recorded with its reason.'.($sheet->state === 'released' ? ' Release the sheet again to publish it.' : '');
    }

    // ---- Outputs ------------------------------------------------------------------------------------------

    private function broadsheet($sheet, array $res, string $format)
    {
        $subjects = $res['subjects'];
        $class = DB::table('class_groups')->find($sheet->class_id);
        $term = DB::table('catalog')->find($sheet->term_id);
        $about = ['Class' => $class->name, 'Term' => $term->name, 'State' => $sheet->state];
        if (self::isComments($res['scheme'])) {
            $rows = collect($res['learners'])->map(fn ($l) => array_merge([$l['person']->identifier, $l['person']->surname.', '.$l['person']->first_name],
                $subjects->map(fn ($s) => implode(': ', array_filter([$l['subjects'][$s->id]['grade'] ?? null, $l['subjects'][$s->id]['remark'] ?? null])))->values()->all(), [$l['complete']]))->values();

            return Ops::export($format, 'Class comment results', array_merge(['Registry ID', 'Name'], $subjects->pluck('name')->all(), ['Subjects complete']), $rows, 'broadsheet-'.$sheet->id, $about);
        }
        $headers = array_merge(['Position', 'Registry ID', 'Name'], $subjects->pluck('name')->all(), ['Subjects complete', 'Grand total', 'Average %']);
        $rows = collect($res['learners'])->sortBy(fn ($l) => $l['position'] ?? PHP_INT_MAX)->map(fn ($l) => array_merge([$l['position'] ?? '-', $l['person']->identifier, $l['person']->surname.', '.$l['person']->first_name],
            $subjects->map(fn ($s) => isset($l['subjects'][$s->id]) ? self::fmt($l['subjects'][$s->id]['total']).' '.($l['subjects'][$s->id]['grade'] ?? '') : '')->all(), [$l['complete'], self::fmt($l['grand']), self::fmt($l['average'])]))->values();

        return Ops::export($format, 'Class broadsheet', $headers, $rows, 'broadsheet-'.$sheet->id, $about + ['Maximum per subject' => self::fmt($res['max_total'])]);
    }

    /** Can the current user see this learner's results on the sheet? Officers by class access; learners only when released. */
    public static function canSee($sheet, int $person): bool
    {
        $mine = DB::table('people')->where(['id' => $person, 'user_id' => auth()->id()])->exists();
        if ($mine) {
            // Also the cards of schools the learner was in before.
            return $sheet->state === 'released' && Ops::can('results.self');
        }
        try {
            Ops::classAllowed('results.view', $sheet->class_id);

            return true;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            return $sheet->state === 'released' && self::hasNow($person);
        }
    }

    /**
     * The learner is now in a school of this officer (for a teacher: in a class the teacher has). That school may open the
     * cards released by earlier schools, one learner at a time.
     */
    private static function hasNow(int $person): bool
    {
        $unit = (int) DB::table('enrolments')->where(['person_id' => $person, 'current' => 1])->value('unit_id');
        if (! $unit || ! Ops::can('results.view', $unit)) {
            return false;
        }
        $class = DB::table('placements')->where(['person_id' => $person, 'current' => 1])->value('class_id');
        $me = Ops::me();

        return Ops::can('classes.all', $unit) || ($me && $class && DB::table('teaching')->where(['class_id' => $class, 'person_id' => $me->id])->whereNull('ended')->exists());
    }

    public static function attendanceFor(int $person, $term): array
    {
        $rows = DB::table('attendance_marks as m')->join('attendance_registers as r', 'r.id', 'm.register_id')->join('catalog as c', 'c.id', 'm.status')
            ->where(['m.person_id' => $person, 'r.kind' => 'learner'])->whereBetween('r.day', [$term->starts ?? '1900-01-01', $term->ends ?? '2999-12-31'])->selectRaw('sum(c.eligible) as present, count(*) as marked')->first();

        return ['present' => (int) $rows->present, 'marked' => (int) $rows->marked];
    }

    public function card(Request $r)
    {
        $d = $r->validate(['sheet' => 'required|integer', 'person' => 'nullable|integer', 'format' => 'nullable|in:html,pdf']);
        $sheet = DB::table('result_sheets')->find($d['sheet']);
        abort_unless($sheet, 404);
        AcademicCalendar::assertWritable($sheet->term_id, 'report_printing');
        $res = self::compute($sheet);
        $people = isset($d['person']) ? [$d['person']] : array_keys($res['learners']);
        foreach ($people as $p) {
            abort_unless(isset($res['learners'][$p]) && self::canSee($sheet, $p), 403);
        }
        $class = DB::table('class_groups as c')->join('units as u', 'u.id', 'c.unit_id')->where('c.id', $sheet->class_id)->select('c.*', 'u.name as school')->first();
        $term = DB::table('catalog')->find($sheet->term_id);
        $behaviours = self::behaviours();
        // The class teacher is the person posted to the class without a subject; the latest one if the posting has ended.
        $class->teacher = DB::table('teaching as t')->join('people as p', 'p.id', 't.person_id')->where('t.class_id', $class->id)->whereNull('t.subject')->orderByRaw('t.ended is not null, t.ended desc, t.id desc')
            ->selectRaw("concat(p.surname, ', ', p.first_name) as name")->value('name');
        $opened = $term->days ?? AcademicCalendar::workingDays($term, $class->unit_id);
        $cards = collect($people)->map(fn ($p) => (object) ['row' => $res['learners'][$p], 'ratings' => DB::table('behaviour_ratings')->where(['sheet_id' => $sheet->id, 'person_id' => $p])->get(),
            'comments' => DB::table('result_comments')->where(['sheet_id' => $sheet->id, 'person_id' => $p])->pluck('body', 'kind'), 'attendance' => self::attendanceFor($p, $term)]);
        Registry::audit('results.card', ['sheet' => $sheet->id, 'people' => count($people)]);
        $data = compact('res', 'cards', 'class', 'term', 'sheet', 'behaviours', 'opened') + self::cardData($term);
        $class->school = $sheet->school ?? $class->school;
        if ($words = self::wording($sheet)) {
            $data['behaviours'] = collect($words->traits)->keyBy('id')->union($behaviours->each(fn ($b) => $b->active = 0)); // a later trait shows only if it was rated
            $data['ratingKey'] = collect($words->key)->pluck('name', 'position');
            $data['board'] = (array) $words->board + $data['board'];
        }
        if (($d['format'] ?? 'pdf') === 'html') {
            return view('operations.result-card-html', $data + ['html' => true]);
        }
        abort_if(count($people) > 200, 422);
        $pdf = \App\Branding::stamp(\Barryvdh\DomPDF\Facade\Pdf::loadHTML(view('operations.result-card-pdf', $data + ['html' => false])->render())->setPaper('a4'));

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="report-card.pdf"']);
    }

    /** Behaviour traits by id, in order, each with its domain (Affective, Psychomotor). Retired ones too, for old cards. */
    public static function behaviours()
    {
        return DB::table('catalog as b')->leftJoin('catalog as dm', 'dm.id', 'b.parent_id')->where('b.type', 'behaviour')->orderBy('dm.position')->orderBy('dm.name')->orderBy('b.position')->orderBy('b.id')
            ->select('b.*', 'dm.name as domain')->get()->keyBy('id');
    }

    /** What every report card needs besides the results: session name, rating key and the board's name and colour. */
    public static function cardData(object $term): array
    {
        return ['session' => DB::table('catalog')->where('id', $term->parent_id)->value('name'), 'ratingKey' => DB::table('catalog')->where(['type' => 'behaviour_rating', 'active' => 1])->orderByDesc('position')->pluck('name', 'position'),
            'genders' => DB::table('catalog')->where('type', 'gender')->pluck('name', 'id'), 'board' => Branding::current()];
    }

    public function mine()
    {
        $me = Ops::me();
        abort_unless($me && $me->kind === 'learner', 403);
        $sheets = DB::table('result_sheets as s')->join('class_groups as c', 'c.id', 's.class_id')->join('catalog as t', 't.id', 's.term_id')
            ->where('s.state', 'released')->whereIn('s.id', DB::table('scores')->where('person_id', $me->id)->select('sheet_id'))
            ->join('catalog as y', 'y.id', 't.parent_id')->orderByDesc('t.starts')->select('s.*', 'c.name as class_name', 't.name as term_name', 'y.name as session_name', 'c.unit_id')->get();
        abort_unless(Ops::can('results.self'), 403);

        return view('operations.results-mine', compact('sheets', 'me'));
    }

    /** Session report: per-term averages and the session average (mean of available term averages). */
    public function session(Request $r)
    {
        $d = $r->validate(['class' => 'required|integer', 'export' => 'nullable|in:xlsx,pdf']);
        $class = Ops::classAllowed('results.view', $d['class']);
        $terms = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $class->session])->orderBy('starts')->get();
        $rows = [];
        foreach ($terms as $t) {
            $sheet = DB::table('result_sheets')->where(['class_id' => $class->id, 'term_id' => $t->id])->first();
            if (! $sheet) {
                continue;
            }
            foreach (self::compute($sheet)['learners'] as $pid => $l) {
                $rows[$pid]['person'] = $l['person'];
                $rows[$pid]['terms'][$t->id] = $l['average'];
            }
        }
        $data = collect($rows)->map(function ($row) use ($terms) {
            $vals = array_filter($row['terms'] ?? [], fn ($v) => $v !== null);
            $avg = $vals ? intdiv(2 * array_sum($vals) + count($vals), 2 * count($vals)) : null;

            return array_merge([$row['person']->identifier, $row['person']->surname.', '.$row['person']->first_name], $terms->map(fn ($t) => self::fmt($row['terms'][$t->id] ?? null))->all(), [self::fmt($avg)]);
        })->values();

        return Ops::export($d['export'] ?? 'pdf', 'Session report', array_merge(['Registry ID', 'Name'], $terms->pluck('name')->all(), ['Session average %']), $data, 'session-'.$class->id, ['Class' => $class->name]);
    }
}
