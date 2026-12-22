<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 4A HQ academic standards. Everything reuses existing structures:
 *  - education levels, class levels, subjects, choice groups, behaviour traits and the rating key are catalog rows;
 *  - school types are classifications, mapped to education levels in classification_levels;
 *  - curriculum versions, grading systems (App\Grading), result formats (App\ResultFormat)
 *    and the comment bank are versioned definitions at the HQ unit.
 * Every page needs the page right at an HQ unit (Registry::root); LGEA and school users receive 403.
 */
class Standards
{
    // Sessions on one page of /standards/calendar, each with its three terms.
    const SESSIONS_PER_PAGE = 5;

    // page => [title, right needed at HQ]
    const PAGES = [
        'calendar' => ['Sessions & terms', 'calendar.manage'],
        'levels' => ['Education levels & classes', 'references.manage'],
        'school-types' => ['School types', 'references.manage'],
        'subjects' => ['Subjects', 'subjects.manage'],
        'class-subjects' => ['Class subjects', 'subjects.manage'],
        'grading' => ['Grading systems', 'grading.manage'],
        'formats' => ['Result formats', 'formats.manage'],
        'behaviour' => ['Behaviour & comments', 'formats.manage'],
    ];

    const STATUSES = ['core' => 'Core', 'optional' => 'Optional', 'choice' => 'Choose one', 'provisional' => 'Provisional'];

    public function __construct(private Education $e) {}

    public static function hq(): int
    {
        return (int) DB::table('units')->where(['kind' => 'hq', 'active' => 1])->orderBy('id')->value('id');
    }

    public static function allowed(string $page): bool
    {
        return isset(self::PAGES[$page]) && auth()->check() && app(Registry::class)->root(auth()->user(), self::PAGES[$page][1]);
    }

    private static function refs(string $type)
    {
        return DB::table('catalog')->where('type', $type)->orderBy('position')->orderBy('name')->get();
    }

    // ---- School-type rule ---------------------------------------------------------------------------------

    /** Education level ids a school's type allows; null when its type has no mapping (legacy: what the school offers). */
    public static function typeEducations(int $unit): ?array
    {
        $type = DB::table('units')->where('id', $unit)->value('classification_id');
        $mapped = $type ? DB::table('classification_levels')->where('classification_id', $type)->pluck('education')->map(fn ($v) => (int) $v)->all() : [];

        return $mapped ?: null;
    }

    /** Class levels a school may use: active levels whose education level belongs to the school's type. */
    public static function classLevels(int $unit)
    {
        $educations = self::typeEducations($unit) ?? DB::table('school_levels')->where('unit_id', $unit)->pluck('education')->all();

        return DB::table('catalog as l')->join('catalog as e', 'e.id', 'l.parent_id')->where(['l.type' => 'level', 'l.active' => 1])
            ->whereIn('l.parent_id', $educations)->orderBy('e.position')->orderBy('l.position')->select('l.*', 'e.name as education_name')->get();
    }

    public static function levelAllowed(int $unit, int $level): bool
    {
        return self::typeEducations($unit) === null || self::classLevels($unit)->contains('id', $level);
    }

    // ---- Validators -----------------------------------------------------------------------------------------

    /** Hundredths, at most two decimals, 0..100. */
    public static function hundredths($v): ?int
    {
        $v = trim((string) $v);

        return preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $v) && (float) $v <= 100 ? (int) round(((float) $v) * 100) : null;
    }

    /**
     * Lines "min - max, grade, remark". Bands must cover 0 to 100 with no gap and no overlap (next min = previous max + 0.01).
     * Returns bands sorted from highest, each with min, max, grade, remark.
     */
    public static function bands(string $text, int $labelMax = 8): array
    {
        $e = app(Education::class);
        $bands = [];
        foreach (array_filter(array_map('trim', preg_split('/\R/', $text))) as $line) {
            $p = array_map('trim', explode(',', $line, 3));
            $range = array_map('trim', explode('-', $p[0] ?? '', 2));
            $min = self::hundredths($range[0] ?? '');
            $max = self::hundredths($range[1] ?? '');
            $e->check(count($p) >= 2 && $min !== null && $max !== null && $min <= $max && strlen($p[1]) && strlen($p[1]) <= $labelMax && strlen($p[2] ?? '') <= 60,
                "Band line \"$line\" must be: minimum - maximum, label, remark (up to two decimals).");
            $bands[] = ['min' => $min / 100, 'max' => $max / 100, 'grade' => $p[1], 'remark' => $p[2] ?? '', 'lo' => $min, 'hi' => $max];
        }
        $e->check(count($bands) >= 2 && count($bands) <= 15, 'Use between 2 and 15 bands.');
        usort($bands, fn ($a, $b) => $a['lo'] <=> $b['lo']);
        $e->check($bands[0]['lo'] === 0, 'The lowest band must start at 0.');
        $e->check(end($bands)['hi'] === 10000, 'The highest band must end at 100.');
        $e->check(count(array_unique(array_column($bands, 'grade'))) === count($bands), 'Each band needs its own label.');
        for ($i = 1; $i < count($bands); $i++) {
            $gap = $bands[$i]['lo'] - $bands[$i - 1]['hi'];
            $e->check($gap > 0, "Bands {$bands[$i - 1]['grade']} and {$bands[$i]['grade']} overlap.");
            $e->check($gap === 1, "There is a gap between {$bands[$i - 1]['grade']} and {$bands[$i]['grade']}.");
        }

        return array_reverse(array_map(fn ($b) => collect($b)->except('lo', 'hi')->all(), $bands));
    }

    // ---- Lookups used by later phases -------------------------------------------------------------------------

    public static function published(string $family, ?string $code = null)
    {
        $hq = self::hq();
        $all = $hq ? Ops::definitions($family, $hq, '9999-12-31') : collect();

        return $code ? $all->firstWhere('code', $code) : $all;
    }

    /** Grading system for an education level code (and optional class level code) in a session code. */
    public static function gradingFor(string $education, ?string $level = null, ?string $session = null)
    {
        $match = fn ($d) =>  in_array($education, ($b = json_decode($d->body, true))['education'] ?? [], true)
            && (! ($b['levels'] ?? []) || ($level && in_array($level, $b['levels'], true)))
            && (! $session || ! ($b['sessions'] ?? []) || in_array($session, $b['sessions'], true));

        return self::published('grading_system')->sortByDesc(fn ($d) => count(json_decode($d->body, true)['levels'] ?? []))->first($match);
    }

    // ---- Pages ----------------------------------------------------------------------------------------------

    public function show(Request $r, string $page)
    {
        abort_unless(isset(self::PAGES[$page]), 404);
        abort_unless(self::allowed($page), 403);
        // Pre-close checklist: one ReportResult for the screen and the PDF, Excel and CSV downloads (reporting toolkit).
        if ($page === 'calendar' && $r->filled('check')) {
            $r->validate(['export' => 'nullable|in:'.implode(',', \App\Reports\Reports::FORMATS)]);
            $checklist = (new \App\Reports\ChecklistReport)->result($r);
            if ($r->filled('export')) {
                return \App\Reports\Reports::export($checklist, $r->input('export'));
            }
        }
        $hq = self::hq();
        $data = ['page' => $page, 'pages' => self::PAGES, 'title' => self::PAGES[$page][0], 'hq' => $hq,
            'educations' => self::refs('education'), 'levels' => DB::table('catalog as l')->leftJoin('catalog as e', 'e.id', 'l.parent_id')->where('l.type', 'level')
                ->orderBy('e.position')->orderBy('l.position')->select('l.*', 'e.name as education_name', 'e.code as education_code')->get(),
            // Retired sessions (inactive, for example QA fixtures from earlier phases) are not listed or offered.
            'sessions' => DB::table('catalog')->where(['type' => 'session', 'active' => 1])->orderByDesc('starts')->orderByDesc('id')->get()];
        $versions = fn ($family) => DB::table('definitions as d')->leftJoin('users as o', 'o.id', 'd.officer')->leftJoin('users as p', 'p.id', 'd.publisher')
            ->where(['d.family' => $family, 'd.unit_id' => $hq])->orderBy('d.code')->orderByDesc('d.version')->select('d.*', 'o.name as officer_name', 'p.name as publisher_name')->get();
        if ($page === 'calendar') {
            // Newest first by name (2027-2028 sorts before 2026-2027), so a new session without terms is in its right place.
            $query = DB::table('catalog')->where(['type' => 'session', 'active' => 1]);
            $last = max(1, (int) ceil((clone $query)->count() / self::SESSIONS_PER_PAGE));
            $data['sessions'] = $query->orderByDesc('code')->paginate(self::SESSIONS_PER_PAGE, ['*'], 'page', min($last, max(1, $r->integer('page', 1))));
        }
        $data += match ($page) {
            'calendar' => ['terms' => DB::table('catalog')->where(['type' => 'term', 'active' => 1])->orderBy('position')->get()->groupBy('parent_id'), 'matrix' => AcademicCalendar::matrix(),
                'checklist' => $checklist ?? null, 'checking' => $r->integer('check'), 'canExport' => \App\Reports\Reports::canExport(),
                'reopen' => app(Registry::class)->root(auth()->user(), 'calendar.reopen')],
            'levels' => ['progressions' => DB::table('catalog')->where('type', 'progression')->pluck('target_id', 'parent_id')],
            'school-types' => ['types' => DB::table('classifications')->orderBy('position')->orderBy('name')->get(),
                'mapping' => DB::table('classification_levels')->get()->groupBy('classification_id')->map(fn ($g) => $g->pluck('education')->all()),
                'counts' => DB::table('units')->where(['kind' => 'school', 'active' => 1])->groupBy('classification_id')->selectRaw('classification_id, count(*) n')->pluck('n', 'classification_id')],
            'subjects' => ['subjects' => self::refs('subject'), 'groups' => self::refs('subject_choice'), 'categories' => self::refs('subject_category')],
            'class-subjects' => $this->curriculumData($r, $versions('curriculum')),
            'grading' => ['systems' => Grading::systems()],
            'formats' => ['formats' => ResultFormat::levels()],
            'behaviour' => ['domains' => self::refs('behaviour_domain'), 'traits' => self::refs('behaviour'), 'ratings' => self::refs('behaviour_rating')->sortByDesc('position'), 'bank' => Behaviour::bank(), 'comments' => Behaviour::comments()],
        };

        if ($page === 'grading' && $r->filled('system')) {
            $data['system'] = $data['systems']->get((string) $r->input('system'));
            abort_unless($data['system'], 404);

            return view($r->input('add') === 'many' ? 'standards.grading-add' : 'standards.grading-system', $data);
        }

        return view('standards.'.$page, $data);
    }

    private function curriculumData(Request $r, $versions): array
    {
        $open = $r->filled('version') ? $versions->firstWhere('id', $r->integer('version')) : ($versions->firstWhere('state', 'published') ?? $versions->first());

        $session = AcademicCalendar::current('session');
        $assigned = $session ? DB::table('class_groups as c')->join('units as u', fn ($j) => $j->on('u.id', 'c.unit_id')->where('u.active', 1))->where('c.session', $session->id)
            ->selectRaw('count(*) classes, sum(exists(select 1 from level_subjects cs where cs.unit_id = c.unit_id and cs.level = c.level and cs.active = 1)) with_subjects')->first() : null;
        return ['versions' => $versions, 'open' => $open, 'body' => $open ? json_decode($open->body, true) : null, 'lgeas' => DB::table('units')->where(['kind' => 'lgea', 'active' => 1])->orderBy('name')->get(['id', 'name']), 'session' => $session, 'assigned' => $assigned,
            'subjects' => self::refs('subject')->where('active', 1)->keyBy('code'), 'groups' => self::refs('subject_choice')->keyBy('code')];
    }

    public function save(Request $r, string $page)
    {
        abort_unless(isset(self::PAGES[$page]), 404);
        $action = (string) $r->input('action');
        if ($page === 'calendar' && $action === 'status') {
            // Close and reopen are refused (and audited) while impersonating, whoever the target is.
            Impersonation::guard($r->input('to') === 'closed' ? 'calendar.close' : 'calendar.reopen');
        }
        if ($page === 'calendar' && $action === 'delete') {
            Impersonation::guard('calendar.delete');
        }
        abort_unless(self::allowed($page), 403);
        if (! in_array($action, ['delete', 'delete-version', 'bulk'], true)) {
            $this->autofill($r, $page, $action);
        }

        return DB::transaction(function () use ($r, $page, $action) {
            $message = $action === 'delete' && $page !== 'calendar' ? $this->deleteItem($r, $page) : ($action === 'delete-version' ? $this->deleteVersion($r, $page) : match ($page) {
                'calendar' => $this->saveCalendar($r, $action),
                'levels' => $this->saveLevels($r, $action),
                'school-types' => $this->saveType($r),
                'subjects' => $this->saveSubjects($r, $action),
                'class-subjects' => $this->saveCurriculum($r, $action),
                'grading' => app(Grading::class)->save($r, $action),
                'formats' => app(ResultFormat::class)->save($r),
                'behaviour' => app(Behaviour::class)->save($r, $action),
            });

            if ($page === 'calendar' && in_array($action, ['session', 'term', 'status', 'current', 'delete'], true)) {
                return redirect($this->calendarUrl($r, $action))->with('status', $message);
            }

            return redirect($r->input('back') && str_starts_with($r->input('back'), '/standards/') ? $r->input('back') : "/standards/$page")->with('status', $message);
        });
    }

    /** Stay on the page of sessions the user was on; a new session opens on the page that lists it. */
    private function calendarUrl(Request $r, string $action): string
    {
        $page = (int) $r->query('page', 1);
        if ($action === 'session') {
            $newer = DB::table('catalog')->where(['type' => 'session', 'active' => 1])->where('code', '>', str_replace('/', '-', (string) $r->input('name')))->count();
            $page = intdiv($newer, self::SESSIONS_PER_PAGE) + 1;
        }

        return '/standards/calendar'.($page > 1 ? "?page=$page" : '');
    }

    private function transitionFamily(Request $r, string $family, string $right): string
    {
        $act = $r->validate(['id' => 'required|integer', 'do' => 'required|in:publish,archive'])['do'];
        Ops::transition($family, $right, $r->integer('id'), $act);

        return $act === 'publish' ? 'Version published.' : 'Version archived.';
    }

    // Generated codes, short names and order ---------------------------------------------------------------------

    /** Code prefix for each page and action that creates a catalog row; null means the classifications table. */
    const CODE_PREFIX = ['levels.education' => 'education-', 'levels.level' => 'level-', 'subjects.subject' => 'subject-', 'subjects.group' => 'choice-',
        'subjects.category' => 'subject-category-', 'school-types.' => ''];

    /** A stable code from a name, unique in its table: "English Studies" -> subject-english-studies (then -2, -3). */
    public static function makeCode(string $prefix, string $name, string $table = 'catalog'): string
    {
        $base = substr($prefix.(\Illuminate\Support\Str::slug($name) ?: 'item'), 0, 56);
        for ($code = $base, $i = 2; DB::table($table)->where('code', $code)->exists(); $i++) {
            $code = "$base-$i";
        }

        return $code;
    }

    /**
     * A short name from a name, unique within its type: initials of the main words ("Basic Science and Technology" ->
     * BST, "Christian Religious Studies" -> CRS), the first three letters of a single word ("Mathematics" -> MAT),
     * capitalised words kept whole when short ("JSS 1" -> JSS1). Numbers are kept.
     */
    public static function makeShort(string $name, string $type): string
    {
        $words = array_values(array_filter(preg_split('/[^A-Za-z0-9]+/', $name), fn ($w) => $w !== '' && ! in_array(strtolower($w), ['and', 'of', 'the', 'for', 'in', 'a', 'an'], true)));
        $num = implode('', array_filter($words, 'ctype_digit'));
        $letters = array_values(array_filter($words, fn ($w) => ! ctype_digit($w)));
        $short = match (true) {
            ! $letters => $num ?: 'X',
            count($letters) === 1 => (ctype_upper($letters[0]) && strlen($letters[0]) <= 5 ? $letters[0] : strtoupper(substr($letters[0], 0, 3))).$num,
            default => strtoupper(implode('', array_map(fn ($w) => $w[0], array_slice($letters, 0, 4)))).$num,
        };
        for ($try = $short, $i = 2; DB::table('catalog')->where(['type' => $type, 'short_name' => $try])->exists(); $i++) {
            $try = $short.$i;
        }

        return $try;
    }

    /**
     * Fills what HQ no longer types: a new item gets a generated code, the next order number and a short name; an
     * edited item keeps its code and order. Runs before every standards save.
     */
    private function autofill(Request $r, string $page, string $action): void
    {
        $key = $page === 'school-types' ? 'school-types.' : "$page.$action";
        if (! array_key_exists($key, self::CODE_PREFIX) || ! $r->filled('name')) {
            return;
        }
        $table = $page === 'school-types' ? 'classifications' : 'catalog';
        $type = ['levels.education' => 'education', 'levels.level' => 'level', 'subjects.subject' => 'subject', 'subjects.group' => 'subject_choice',
            'subjects.category' => 'subject_category'][$key] ?? null;
        $old = $r->filled('id') ? DB::table($table)->find($r->integer('id')) : null;
        $fill = [];
        if (! $r->filled('code')) {
            $fill['code'] = $old->code ?? self::makeCode(self::CODE_PREFIX[$key], (string) $r->input('name'), $table);
        }
        if (! $r->filled('position')) {
            $max = $type ? DB::table($table)->where('type', $type)->max('position') : DB::table($table)->max('position');
            $fill['position'] = $old->position ?? ((int) $max + 1);
        }
        if (! $r->has('active')) {
            $fill['active'] = $old->active ?? 1;
        }
        if (in_array($type, ['education', 'level', 'subject'], true) && ! $r->filled('short_name')) {
            $fill['short_name'] = ($old->short_name ?? null) ?: self::makeShort((string) $r->input('name'), $type);
        }
        $r->merge($fill);
    }

    // Deleting items added by mistake ---------------------------------------------------------------------------

    /** Catalog types each page may delete. School types (table classifications) are deleted on their own page. */
    const DELETABLE = ['levels' => ['education', 'level'], 'subjects' => ['subject', 'subject_choice', 'subject_category'], 'behaviour' => ['behaviour', 'behaviour_domain', 'behaviour_rating']];

    /** Definition families whose draft versions each page may delete. */
    const VERSION_PAGES = ['class-subjects' => ['curriculum']];

    /** Plain names for the tables that can refer to a standards item. */
    const USED_BY = ['units' => 'school(s) or office(s)', 'school_changes' => 'school history record(s)', 'class_groups' => 'class(es)', 'level_subjects' => 'class subject(s)',
        'teaching' => 'teaching assignment(s)', 'scores' => 'score(s)', 'cbt_tests' => 'CBT test(s)', 'questions' => 'question(s)', 'subject_developers' => 'subject developer(s)', 'scheme_items' => 'scheme topic(s)', 'learning_items' => 'lesson(s) or video(s)', 'question_imports' => 'question import(s)', 'learner_options' => 'learner subject choice(s)', 'courses' => 'course(s)', 'lesson_notes' => 'lesson note(s)',
        'schemes' => 'scheme(s) of work', 'diary_entries' => 'diary entr(ies)', 'library_items' => 'library item(s)', 'result_revisions' => 'result revision(s)', 'school_levels' => 'school(s) offering it',
        'classification_levels' => 'school type(s) offering it', 'behaviour_ratings' => 'behaviour rating(s) on report cards', 'catalog' => 'other item(s) under or linked to it'];

    /**
     * What uses a standards item. Every foreign key that points at the item's table is checked (so new modules are
     * covered without changes here), plus standards and choice groups that name the item by its code. Rows that
     * belong to the item itself are not counted: a school type's own level mapping and a class level's progression.
     */
    public static function usage(string $table, object $row): array
    {
        $why = [];
        $fks = DB::table('information_schema.key_column_usage')->where('table_schema', DB::getDatabaseName())->where('referenced_table_name', $table)
            ->selectRaw('table_name as t, column_name as c')->get();
        foreach ($fks as $fk) {
            if ($table === 'classifications' && $fk->t === 'classification_levels') {
                continue;
            }
            $q = DB::table($fk->t)->where($fk->c, $row->id);
            if ($table === 'catalog' && $fk->t === 'catalog' && $fk->c === 'parent_id') {
                $q->where('type', '!=', 'progression');
            }
            if ($n = $q->count()) {
                $why[] = "$n ".(self::USED_BY[$fk->t] ?? str_replace('_', ' ', $fk->t).' row(s)');
            }
        }
        if ($table === 'catalog' && $row->type === 'behaviour_rating' && ($n = DB::table('behaviour_ratings')->where('rating', $row->position)->count())) {
            $why[] = "$n behaviour rating(s) on report cards";
        }
        if (isset($row->code) && $table !== 'definitions') {
            $named = DB::table('definitions')->where(fn ($q) => $q->where('body', 'like', '%"'.$row->code.'"%')->orWhere('code', 'like', '%'.$row->code.'.%')->orWhere('code', 'like', '%.'.$row->code))
                ->distinct()->pluck('title');
            $named->isNotEmpty() && $why[] = 'standards that name it: '.$named->implode(', ');
            $groups = DB::table('catalog')->where('type', 'subject_choice')->where('id', '!=', $row->id)->where('choices', 'like', '%"'.$row->code.'"%')->pluck('name');
            $groups->isNotEmpty() && $why[] = 'choice group(s): '.$groups->implode(', ');
        }

        return $why;
    }

    private function deleteItem(Request $r, string $page): string
    {
        Impersonation::guard("standards.$page.delete");
        $id = $r->validate(['id' => 'required|integer'])['id'];
        $table = $page === 'school-types' ? 'classifications' : 'catalog';
        $row = DB::table($table)->lockForUpdate()->find($id);
        abort_unless($row && ($table === 'classifications' || in_array($row->type, self::DELETABLE[$page] ?? [], true)), 404);
        $why = self::usage($table, $row);
        $this->e->check(! $why, "$row->name cannot be deleted because it is in use: ".implode('; ', $why).'. Set it inactive instead.');
        $owned = $table === 'classifications' ? DB::table('classification_levels')->where('classification_id', $id)->get()
            : DB::table('catalog')->where(['type' => 'progression', 'parent_id' => $id])->get();
        $table === 'classifications' ? DB::table('classification_levels')->where('classification_id', $id)->delete() : DB::table('catalog')->whereIn('id', $owned->pluck('id'))->delete();
        DB::table($table)->where('id', $id)->delete();
        Registry::audit('standards.deleted', ['page' => $page, 'table' => $table, 'row' => $row, 'owned' => $owned]);

        return "$row->name deleted.";
    }

    /** A draft version that was never published can be deleted. Published and archived versions are the record of what applied. */
    private function deleteVersion(Request $r, string $page): string
    {
        Impersonation::guard("standards.$page.delete");
        $id = $r->validate(['id' => 'required|integer'])['id'];
        $v = DB::table('definitions')->lockForUpdate()->find($id);
        abort_unless($v && in_array($v->family, self::VERSION_PAGES[$page] ?? [], true) && (int) $v->unit_id === self::hq(), 404);
        $this->e->check($v->state === 'draft', 'Only a draft that was never published can be deleted. Archive a published version instead.');
        $why = self::usage('definitions', $v);
        $this->e->check(! $why, "$v->title v$v->version cannot be deleted because it is in use: ".implode('; ', $why).'.');
        DB::table('definitions')->where('id', $id)->delete();
        Registry::audit('standards.version.deleted', ['page' => $page, 'row' => $v]);

        return "Draft $v->title v$v->version deleted.";
    }

    // Calendar --------------------------------------------------------------------------------------------------

    private function saveCalendar(Request $r, string $action): string
    {
        if ($action === 'status') {
            $d = $r->validate(['id' => 'required|integer', 'to' => 'required|in:planned,open,closed', 'reason' => 'nullable|string|max:240', 'confirm' => 'nullable|boolean']);
            if ($d['to'] === 'closed') {
                $this->e->check($r->boolean('confirm'), 'Confirm that you reviewed the pre-close checklist.');
            }
            AcademicCalendar::setStatus($d['id'], $d['to'], $d['reason'] ?? null);

            return 'Status changed to '.$d['to'].'.';
        }
        if ($action === 'delete') {
            $d = $r->validate(['id' => 'required|integer']);

            return 'Session '.AcademicCalendar::deleteSession($d['id']).' deleted.';
        }
        if ($action === 'current') {
            AcademicCalendar::makeCurrent($r->integer('id'));

            return 'Current period changed.';
        }
        if ($action === 'matrix') {
            Impersonation::guard('calendar.policy');
            $body = [];
            foreach (array_keys(AcademicCalendar::DEFAULTS) as $k) {
                $body[$k] = ['session' => $r->boolean("block.$k.session"), 'term' => $r->boolean("block.$k.term")];
            }
            $id = Ops::draft('calendar_policy', 'calendar.manage', self::hq(), 'matrix', 'Calendar lock policy', $body, today()->toDateString());
            Ops::transition('calendar_policy', 'calendar.manage', $id, 'publish');

            return 'Calendar lock policy published.';
        }
        Impersonation::guard('calendar.edit');
        if ($action === 'term') {
            return $this->saveTerm($r);
        }
        // A session has only a name such as 2027/2028; its code (2027-2028) is derived. Its date span is not entered:
        // it is kept equal to the first term start and the last term end (AcademicCalendar::spanFromTerms).
        $d = $r->validate(['id' => 'nullable|integer', 'name' => ['required', 'regex:/^(\d{4})\/(\d{4})$/D'], 'position' => 'nullable|integer|min:0|max:99']);
        [$first, $second] = array_map('intval', explode('/', $d['name']));
        $this->e->check($second === $first + 1, 'A session name is two consecutive years, for example 2027/2028.');
        $code = "$first-$second";
        $old = $r->filled('id') ? DB::table('catalog')->where('type', 'session')->lockForUpdate()->find($d['id']) : null;
        $this->e->check(! $r->filled('id') || $old, 'Unknown session.');
        $this->e->check(! $old || AcademicCalendar::status($old) !== 'closed', 'Reopen the session before changing it.');
        $this->e->check(! $old || $old->code === $code, 'Stable codes cannot change. Create a new session instead.');
        $this->e->check(! DB::table('catalog')->where('code', $code)->where('id', '!=', $old->id ?? 0)->exists(), "Session $d[name] already exists.");
        $row = ['type' => 'session', 'code' => $code, 'name' => $d['name'], 'active' => 1, 'position' => $d['position'] ?? 0];
        if ($old) {
            DB::table('catalog')->where('id', $old->id)->update($row);
        } else {
            $row['status'] = 'planned';
            $row['id'] = DB::table('catalog')->insertGetId($row);
        }
        Registry::audit('calendar.session.saved', ['id' => $old->id ?? $row['id'], 'before' => $old, 'after' => $row]);

        return "Session $d[name] saved. Add its terms: vacation date, resumption date and times school opened.";
    }

    /**
     * HQ records a term by its number, its vacation date, the date the next term resumes and (optionally) the times
     * school opened. Its start and end are derived (AcademicCalendar::deriveTermDates): it ends on vacation and
     * begins on the previous term's resumption date.
     */
    private function saveTerm(Request $r): string
    {
        $d = $r->validate(['id' => 'nullable|integer', 'parent_id' => 'required|integer', 'position' => 'required|integer|in:1,2,3',
            'vacation' => 'required|date_format:Y-m-d', 'resumption' => 'nullable|date_format:Y-m-d|after:vacation', 'days' => 'nullable|integer|min:0|max:200'],
            ['resumption.after' => 'The next term must resume after the vacation date.']);
        $s = DB::table('catalog')->where('type', 'session')->lockForUpdate()->find($d['parent_id']);
        $this->e->check($s && AcademicCalendar::status($s) !== 'closed', 'Choose a session that is not closed.');
        $old = $r->filled('id') ? DB::table('catalog')->where(['type' => 'term', 'parent_id' => $s->id])->lockForUpdate()->find($d['id']) : null;
        $this->e->check(! $r->filled('id') || $old, 'Unknown term.');
        $this->e->check(! $old || AcademicCalendar::status($old) !== 'closed', 'Reopen the term before changing it.');
        $name = AcademicCalendar::TERM_NAMES[$d['position']];
        $code = $old->code ?? $s->code.'-t'.$d['position'];
        $this->e->check(! DB::table('catalog')->where('code', $code)->where('id', '!=', $old->id ?? 0)->exists(), "$s->name already has a $name.");
        // Calendar order: the term must sit between the term before it and the term after it.
        $key = $s->code.'#'.$d['position'];
        $others = AcademicCalendar::recordedTerms($old->id ?? null);
        $prev = $others->filter(fn ($t) => $t->session_code.'#'.$t->position < $key)->last();
        $next = $others->first(fn ($t) => $t->session_code.'#'.$t->position > $key);
        $label = fn ($t) => DB::table('catalog')->where('id', $t->parent_id)->value('name').' '.$t->name;
        $this->e->check(! $prev || $d['vacation'] > ($prev->resumption ?? $prev->vacation), $prev ? 'Vacation must come after '.$label($prev).' (it resumes '.($prev->resumption ?? $prev->vacation).').' : '');
        $this->e->check(! $next || $d['vacation'] < $next->vacation, $next ? 'Vacation must come before the vacation of '.$label($next).' ('.$next->vacation.').' : '');
        $this->e->check(! $next || empty($d['resumption']) || $d['resumption'] < $next->vacation, $next ? 'The next term must resume before the vacation of '.$label($next).'.' : '');
        $starts = $prev ? ($prev->resumption ?? \Carbon\Carbon::parse($prev->vacation)->addDay()->toDateString()) : ($old->starts ?? null);
        if ($starts && ($d['days'] ?? null) !== null) {
            $working = AcademicCalendar::workingDays((object) ['starts' => $starts, 'ends' => $d['vacation']], self::hq());
            $this->e->check((int) $d['days'] <= $working, "Times school opened cannot exceed the $working working days from $starts to vacation.");
        }
        $row = ['parent_id' => $s->id, 'type' => 'term', 'code' => $code, 'name' => $name, 'position' => $d['position'], 'vacation' => $d['vacation'],
            'resumption' => $d['resumption'] ?? null, 'days' => $d['days'] ?? null, 'starts' => $starts, 'ends' => $d['vacation'], 'active' => 1];
        if ($old) {
            DB::table('catalog')->where('id', $old->id)->update($row);
        } else {
            $row['status'] = 'planned';
            $row['id'] = DB::table('catalog')->insertGetId($row);
        }
        AcademicCalendar::deriveTermDates();
        AcademicCalendar::spanFromTerms($s->id);
        Registry::audit('calendar.term.saved', ['id' => $old->id ?? $row['id'], 'before' => $old, 'after' => $row]);

        return "$name of $s->name saved.";
    }

    // Levels and school types --------------------------------------------------------------------------------

    private function saveLevels(Request $r, string $action): string
    {
        Impersonation::guard('standards.levels');
        $type = $action === 'education' ? 'education' : 'level';
        $d = $r->validate(['id' => 'nullable|integer', 'code' => 'required|regex:/^[a-z][a-z0-9_-]{1,60}$/D', 'name' => 'required|string|max:120', 'short_name' => 'nullable|string|max:40',
            'position' => 'required|integer|min:0|max:999', 'active' => 'required|boolean', 'parent_id' => $type === 'level' ? 'required|integer|exists:catalog,id,type,education' : 'prohibited',
            'next' => 'nullable|integer|exists:catalog,id,type,level']);
        $old = $r->filled('id') ? DB::table('catalog')->where('type', $type)->lockForUpdate()->find($d['id']) : null;
        $this->e->check(! $r->filled('id') || ($old && $old->code === $d['code']), 'Stable codes cannot change.');
        $this->e->check(! DB::table('catalog')->where('code', $d['code'])->where('id', '!=', $old->id ?? 0)->exists(), 'Code already registered.');
        $row = collect($d)->except('id', 'next')->all() + ['type' => $type];
        $id = $old ? $old->id : DB::table('catalog')->insertGetId($row);
        if ($old) {
            DB::table('catalog')->where('id', $id)->update($row);
        }
        if ($type === 'level') {
            $this->e->check(($d['next'] ?? null) != $id, 'A class cannot progress to itself.');
            DB::table('catalog')->where(['type' => 'progression', 'parent_id' => $id])->delete();
            if ($d['next'] ?? null) {
                DB::table('catalog')->insert(['type' => 'progression', 'code' => 'progression-'.$d['code'], 'name' => $d['name'].' progression', 'parent_id' => $id, 'target_id' => $d['next'], 'active' => 1]);
            }
        }
        Registry::audit("standards.$type", ['id' => $id, 'before' => $old, 'after' => $d]);

        return ($type === 'level' ? 'Class level' : 'Education level').' saved.';
    }

    private function saveType(Request $r): string
    {
        Impersonation::guard('standards.school-types');
        $d = $r->validate(['id' => 'nullable|integer', 'code' => 'required|regex:/^[a-z][a-z0-9_-]{1,60}$/D', 'name' => 'required|string|max:120', 'position' => 'required|integer|min:0|max:999',
            'active' => 'required|boolean', 'educations' => 'array', 'educations.*' => 'integer|distinct|exists:catalog,id,type,education']);
        $old = $r->filled('id') ? DB::table('classifications')->lockForUpdate()->find($d['id']) : null;
        $this->e->check(! $r->filled('id') || ($old && $old->code === $d['code']), 'Stable codes cannot change.');
        $this->e->check(! DB::table('classifications')->where('code', $d['code'])->where('id', '!=', $old->id ?? 0)->exists(), 'Code already registered.');
        $using = $old && ! $d['active'] ? DB::table('units')->where(['classification_id' => $old->id, 'active' => 1])->count() : 0;
        $this->e->check(! $using, "$using active school(s) use this type. Change their type before retiring it.");
        $row = collect($d)->only('code', 'name', 'position', 'active')->all() + ['updated_at' => now()];
        $id = $old ? $old->id : DB::table('classifications')->insertGetId($row + ['created_at' => now()]);
        if ($old) {
            DB::table('classifications')->where('id', $id)->update($row);
        }
        $before = DB::table('classification_levels')->where('classification_id', $id)->pluck('education')->all();
        DB::table('classification_levels')->where('classification_id', $id)->delete();
        foreach ($d['educations'] ?? [] as $edu) {
            DB::table('classification_levels')->insert(['classification_id' => $id, 'education' => $edu]);
        }
        Registry::audit('standards.school-type', ['id' => $id, 'before' => $old, 'levels_before' => $before, 'after' => $d]);

        return 'School type saved.';
    }

    // Subjects and curriculum ----------------------------------------------------------------------------------

    private function saveSubjects(Request $r, string $action): string
    {
        Impersonation::guard('standards.subjects');
        if ($action === 'bulk') {
            return $this->bulkSubjects($r);
        }
        $type = ['group' => 'subject_choice', 'category' => 'subject_category'][$action] ?? 'subject';
        $d = $r->validate(['id' => 'nullable|integer', 'code' => 'required|regex:/^[a-z][a-z0-9_-]{1,60}$/D', 'name' => 'required|string|max:120', 'short_name' => 'nullable|string|max:40',
            'help' => 'nullable|string|max:255', 'position' => 'required|integer|min:0|max:999', 'active' => 'required|boolean',
            'parent_id' => $type === 'subject' ? 'nullable|integer|exists:catalog,id,type,subject_category' : 'prohibited',
            'choose' => $type === 'subject_choice' ? 'required|integer|min:1|max:5' : 'prohibited', 'members' => $type === 'subject_choice' ? 'required|array|min:2' : 'prohibited',
            'members.*' => 'string|distinct|exists:catalog,code,type,subject']);
        $old = $r->filled('id') ? DB::table('catalog')->where('type', $type)->lockForUpdate()->find($d['id']) : null;
        $this->e->check(! $r->filled('id') || ($old && $old->code === $d['code']), 'Stable codes cannot change.');
        $this->e->check(! DB::table('catalog')->where('code', $d['code'])->where('id', '!=', $old->id ?? 0)->exists(), 'Code already registered.');
        $row = collect($d)->only('code', 'name', 'short_name', 'help', 'position', 'active')->all() + ['type' => $type];
        if ($type === 'subject') {
            $row['parent_id'] = $d['parent_id'] ?? null;
            $row['help'] = $r->filled('help') ? $d['help'] : ($row['parent_id'] ? DB::table('catalog')->where('id', $row['parent_id'])->value('name').' subject' : null);
        }
        if ($type === 'subject_choice') {
            $this->e->check($d['choose'] < count($d['members']), 'A choice group needs more subjects than the number to choose.');
            $row['choices'] = json_encode(['choose' => (int) $d['choose'], 'subjects' => array_values($d['members'])]);
        }
        $id = $old ? $old->id : DB::table('catalog')->insertGetId($row);
        if ($old) {
            DB::table('catalog')->where('id', $id)->update($row);
        }
        Registry::audit("standards.$type", ['id' => $id, 'before' => $old, 'after' => $row]);

        return ['subject' => 'Subject saved.', 'subject_choice' => 'Choice group saved.', 'subject_category' => 'Subject classification saved.'][$type];
    }

    /**
     * Adds many subjects at once from pasted lines: "Name" or "Name, Classification" (for example "Agricultural
     * Science, Optional"). Lines without a classification take the one chosen in the form. Codes and short names
     * are generated; a name that already exists is skipped and reported, never duplicated.
     */
    private function bulkSubjects(Request $r): string
    {
        $d = $r->validate(['lines' => 'required|string|max:20000', 'parent_id' => 'required|integer|exists:catalog,id,type,subject_category'],
            ['lines.required' => 'Paste at least one subject, one per line.']);
        $categories = DB::table('catalog')->where(['type' => 'subject_category', 'active' => 1])->get();
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $d['lines'])), fn ($l) => $l !== ''));
        $this->e->check(count($lines) <= 200, 'Add at most 200 subjects at a time.');
        $existing = DB::table('catalog')->where('type', 'subject')->pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();
        $added = $skipped = $bad = [];
        $position = (int) DB::table('catalog')->where('type', 'subject')->max('position');
        foreach ($lines as $i => $line) {
            [$name, $label] = array_map('trim', array_pad(preg_split('/\s*[,|\t]\s*/', $line, 2), 2, ''));
            $name = preg_replace('/\s+/', ' ', $name);
            $category = $label === '' ? $categories->firstWhere('id', $d['parent_id'])
                : $categories->first(fn ($c) => in_array(mb_strtolower($label), [mb_strtolower($c->name), mb_strtolower($c->name).' subject', mb_strtolower((string) $c->short_name)], true));
            if ($name === '' || mb_strlen($name) > 120 || ! $category) {
                $bad[] = 'line '.($i + 1).($category ? '' : " (unknown classification \"$label\")");

                continue;
            }
            if (isset($existing[mb_strtolower($name)])) {
                $skipped[] = $name;

                continue;
            }
            $row = ['type' => 'subject', 'code' => self::makeCode('subject-', $name), 'name' => $name, 'short_name' => self::makeShort($name, 'subject'),
                'parent_id' => $category->id, 'help' => $category->name.' subject', 'position' => ++$position, 'active' => 1];
            $row['id'] = DB::table('catalog')->insertGetId($row);
            $existing[mb_strtolower($name)] = true;
            $added[] = $row;
        }
        $this->e->check(! $bad, 'Nothing was added. Fix '.implode(', ', $bad).'.');
        Registry::audit('standards.subject.bulk', ['added' => $added, 'skipped' => $skipped]);

        return count($added).' subject(s) added.'.($skipped ? ' Already in the list, skipped: '.implode(', ', $skipped).'.' : '');
    }

    /** Validates a curriculum body: every item names a known subject or choice group; min <= max. */
    public static function curriculumBody(array $levels): array
    {
        $e = app(Education::class);
        $known = DB::table('catalog')->whereIn('type', ['subject', 'subject_choice'])->where('active', 1)->pluck('type', 'code');
        $levelCodes = DB::table('catalog')->where('type', 'level')->pluck('code')->flip();
        foreach ($levels as $code => $l) {
            $e->check(isset($levelCodes[$code]), "Unknown class level $code.");
            $e->check((int) $l['min'] >= 0 && (int) $l['max'] >= (int) $l['min'] && (int) $l['max'] <= 30, "Minimum and maximum subjects for $code are invalid.");
            foreach ($l['items'] as $item) {
                $e->check(isset($known[$item['code']]) && isset(self::STATUSES[$item['status']]), "Unknown subject {$item['code']} for $code.");
            }
            $core = collect($l['items'])->whereIn('status', ['core', 'choice', 'provisional'])->count();
            $e->check($core <= (int) $l['max'], "$code has more compulsory subjects than its maximum.");
        }

        return $levels;
    }

    private function saveCurriculum(Request $r, string $action): string
    {
        if ($action === 'transition') {
            return $this->transitionFamily($r, 'curriculum', 'subjects.manage');
        }
        Impersonation::guard('standards.curriculum');
        $d = $r->validate(['version' => 'required|integer', 'levels' => 'required|array|min:1', 'levels.*' => 'string|exists:catalog,code,type,level',
            'min' => 'nullable|integer|min:0|max:30', 'max' => 'nullable|integer|min:0|max:30', 'status' => 'array', 'status.*' => 'nullable|in:'.implode(',', array_keys(self::STATUSES)),
            'order' => 'array', 'order.*' => 'nullable|integer|min:0|max:99']);
        $base = DB::table('definitions')->where(['family' => 'curriculum', 'unit_id' => self::hq()])->find($d['version']);
        abort_unless($base, 404);
        $body = json_decode($base->body, true);
        foreach ($d['levels'] as $level) {
            $l = $body['levels'][$level] ?? ['min' => 0, 'max' => 0, 'items' => []];
            $items = collect($l['items'])->keyBy('code');
            foreach ($d['status'] ?? [] as $code => $status) {
                if ($status === null || $status === '') {
                    continue;
                }
                $items[$code] = ['code' => $code, 'status' => $status, 'order' => (int) ($d['order'][$code] ?? ($items[$code]['order'] ?? 99))];
            }
            foreach ($r->input('remove', []) as $code) {
                $items->forget($code);
            }
            $l['items'] = $items->sortBy('order')->values()->all();
            $l['min'] = $d['min'] ?? $l['min'];
            $l['max'] = $d['max'] ?? $l['max'];
            $body['levels'][$level] = $l;
        }
        $body['levels'] = self::curriculumBody($body['levels']);
        $id = Ops::draft('curriculum', 'subjects.manage', self::hq(), $base->code, $base->title, $body, $base->effective);

        return "Draft version saved (definition $id). Publish it to apply.";
    }

    // Behaviour and comments -------------------------------------------------------------------------------------

}
