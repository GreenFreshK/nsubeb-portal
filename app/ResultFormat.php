<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Result formats (/standards/formats), one per education level (owner decision, 19 December 2026): how many CAs the
 * level does (1 to 16) and their marks, the exam mark, and what the report card shows. HQ may instead choose comment
 * results for a level (meant for ECCE): teachers write a comment and pick a grade (A to F, from the
 * level's grading system), with no CA or exam. The body's "type" says which.
 * A format belongs to sessions. Every save is a version in `definitions`; its body says after which session it starts
 * ("after"). A session that is closed, or where the level already has results, keeps its format, so a change made then
 * starts by itself with the next session. Every new session takes the newest format without HQ doing anything.
 */
class ResultFormat
{
    const FAMILY = 'assessment_scheme';

    const PREFIX = 'result-format.';

    const RIGHT = 'formats.manage';

    const MAX_CAS = 16;

    const TYPES = ['marks', 'comments'];

    // What a report card can show. group => [key => [label, shown by default]]
    const SHOW = [
        'Subject table' => [
            'ca_breakdown' => ['Each CA in its own column (untick for one C.A. total)', 0],
            'grade' => ['Grade', 1],
            'remark' => ['Remark', 1],
            'subject_position' => ['Subject position', 0],
            'subject_average' => ['Subject average (class average in the subject)', 1],
            'subject_highest' => ['Highest mark in the subject', 1],
            'subject_lowest' => ['Lowest mark in the subject', 1],
        ],
        'Summary' => [
            'total' => ['Total marks', 1],
            'average' => ["Learner's average and grade", 1],
            'class_position' => ['Class position', 0],
            'class_average' => ['Class average', 1],
            'class_range' => ['Highest and lowest average in the class', 1],
            'grading_scale' => ['Grading scale', 1],
            'grade_distribution' => ['Grade distribution', 1],
            'best_subject' => ['Best subject and focus area', 1],
        ],
        'Learner details' => [
            'attendance' => ['Times present and times school opened', 1],
            'vacation_resumption' => ['Vacation and resumption dates', 1],
        ],
        'Behaviour, comments and signatures' => [
            'subject_comment' => ["Subject teacher's comment for each subject", 0],
            'behaviour' => ['Behaviour ratings', 1],
            'rating_key' => ['Rating key', 1],
            'teacher_comment' => ["Class teacher's comment", 1],
            'head_comment' => ["Head teacher's comment", 1],
            'stamp' => ['Space for the school stamp', 1],
        ],
    ];

    // The choices that make sense for comment results, and whether each is ticked at first.
    const SHOW_COMMENTS = ['grade' => 1, 'grading_scale' => 1, 'grade_distribution' => 0, 'attendance' => 1, 'vacation_resumption' => 1, 'behaviour' => 0, 'rating_key' => 0, 'teacher_comment' => 1, 'head_comment' => 1, 'stamp' => 1];

    public function __construct(private Education $e) {}

    /** "marks" or "comments". */
    public static function type(object $format): string
    {
        $body = json_decode($format->body, true);

        return $body['type'] ?? ($body['components'] ? 'marks' : 'comments');
    }

    public static function options(): array
    {
        return array_merge(...array_values(self::SHOW));
    }

    /** Every saved version for an education level, newest first. */
    public static function versions(string $education)
    {
        return DB::table('definitions')->where(['family' => self::FAMILY, 'code' => self::PREFIX.$education, 'unit_id' => Standards::hq()])->whereIn('state', ['published', 'superseded'])->orderByDesc('version')->get()
            ->each(fn ($d) => $d->after = json_decode($d->body, true)['after'] ?? null);
    }

    /** Format of an education level for a session ("2026/2027"); without a session, the newest one saved. */
    public static function for(string $education, ?string $session = null): ?object
    {
        return self::versions($education)->first(fn ($d) => $session === null || $d->after === null || strcmp($session, $d->after) > 0);
    }

    /** The session the page is about: the current one, or the latest when none is current. */
    private static function session(): ?string
    {
        return AcademicCalendar::current('session')?->name ?? DB::table('catalog')->where(['type' => 'session', 'active' => 1])->max('name');
    }

    /** Result sheets (s) of an education level, with their class (c) and session (y). */
    public static function sheets(string $education)
    {
        return DB::table('result_sheets as s')->join('class_groups as c', 'c.id', 's.class_id')->join('catalog as l', 'l.id', 'c.level')->join('catalog as e', 'e.id', 'l.parent_id')
            ->join('catalog as y', 'y.id', 'c.session')->where('e.code', $education);
    }

    /** The last session that keeps its present format: closed, with results of the level, or before the current one. */
    private static function kept(string $education): ?string
    {
        $current = AcademicCalendar::current('session')?->name;
        $withResults = self::sheets($education)->whereExists(fn ($q) => $q->from('scores')->whereColumn('scores.sheet_id', 's.id'))->max('y.name');
        $past = DB::table('catalog')->where(['type' => 'session', 'active' => 1])->where(fn ($q) => $q->where('status', 'closed')->when($current, fn ($q) => $q->orWhere('name', '<', $current)))->max('name');

        return max($withResults, $past);
    }

    /**
     * Education levels for the page: the newest format (cas, exam, options), the one in use (live), the one that waits
     * for the next session (next), and the session that a change made now would leave alone (waits), if any.
     */
    public static function levels()
    {
        $session = self::session();

        return DB::table('catalog')->where(['type' => 'education', 'active' => 1])->orderBy('position')->orderBy('name')->get()->map(function ($e) use ($session) {
            $format = self::for($e->code);
            $live = self::for($e->code, $session);
            $kept = self::kept($e->code);

            return (object) (['code' => $e->code, 'name' => $e->name, 'format' => $format, 'grading' => Standards::gradingFor($e->code), 'live' => $live ? self::describe($live) : null,
                'next' => $live && $format->id !== $live->id ? self::describe($format) : null, 'waits' => $format && $kept !== null && $kept >= $session ? $kept : null] + (array) self::describe($format));
        })->keyBy('code');
    }

    /** The format of every session, newest first: [name, state, formats by level code]. The archive HQ looks through. */
    public static function archive($levels)
    {
        $now = self::session();
        $sessions = DB::table('catalog')->where(['type' => 'session', 'active' => 1])->orderByDesc('name')->get(['name', 'status', 'eligible']);

        return $sessions->map(fn ($s) => (object) ['name' => $s->name, 'state' => $s->eligible ? 'Current' : ($s->status === 'closed' || $s->name < $now ? 'Archived' : 'Coming'),
            'formats' => $levels->map(fn ($l) => ($v = self::for($l->code, $s->name)) ? self::describe($v) : null)]);
    }

    /** What the screens show of a version: marks or comments, CA marks, exam mark and ticked choices. */
    private static function describe(?object $format): object
    {
        $body = $format ? json_decode($format->body, true) : [];
        $type = $format ? self::type($format) : 'marks';
        $comments = $type === 'comments';
        $marks = collect($body['components'] ?? []);

        return (object) ['id' => $format->id ?? null, 'type' => $type, 'comments' => $comments, 'after' => $format->after ?? null,
            'cas' => $marks->where('type', 'ca')->pluck('max')->values()->all(), 'exam' => $marks->firstWhere('type', 'exam')['max'] ?? null,
            'options' => self::fitting($body['options'] ?? self::defaults($comments), $comments)];
    }

    /** Only the choices that apply to the kind of result. */
    private static function fitting(array $options, bool $comments): array
    {
        return array_values($comments ? array_intersect($options, array_keys(self::SHOW_COMMENTS)) : $options);
    }

    public static function defaults(bool $comments = false): array
    {
        return array_keys(array_filter($comments ? self::SHOW_COMMENTS : array_map(fn ($o) => $o[1], self::options())));
    }

    /** Definition body. $cas holds the CA marks; with none (comment results) there is no exam either. */
    public static function body(string $education, array $cas, $exam, array $options): array
    {
        $components = [];
        foreach (array_values($cas) as $i => $max) {
            $n = $i + 1;
            $components[] = ['code' => "ca$n", 'name' => "CA $n", 'short' => "CA$n", 'max' => $max, 'type' => 'ca'];
        }
        if ($components) {
            $components[] = ['code' => 'exam', 'name' => 'Exam', 'short' => 'Exam', 'max' => $exam, 'type' => 'exam'];
        }

        // "grading" says the grades come from the level's grading system (Results::scheme), not from this body.
        return ['type' => $components ? 'marks' : 'comments', 'components' => $components, 'bands' => [], 'pass_mark' => 40, 'behaviour_scale' => 5, 'education' => [$education], 'grading' => 'level', 'cas' => count($cas),
            'options' => array_values(array_intersect(array_keys(self::options()), $options))];
    }

    public function save(Request $r): string
    {
        Impersonation::guard('standards.formats');
        $d = $r->validate(['education' => 'required|string|exists:catalog,code,type,education', 'type' => 'required|in:'.implode(',', self::TYPES), 'cas' => 'required_if:type,marks|nullable|integer|min:1|max:'.self::MAX_CAS, 'ca' => 'array|max:'.self::MAX_CAS, 'ca.*' => 'nullable|string|max:6',
            'exam' => 'nullable|string|max:6', 'show' => 'nullable|array', 'show.*' => 'string|in:'.implode(',', array_keys(self::options()))],
            ['cas.max' => 'A level can have at most '.self::MAX_CAS.' CAs.', 'cas.min' => 'Choose at least 1 CA.']);
        $level = self::levels()->get($d['education']);
        abort_unless($level, 404);
        $comments = $d['type'] === 'comments';
        $this->e->check((bool) $level->grading, "No grading system covers $level->name yet. Open Grading systems and tick $level->name on one first.");
        $n = $comments ? 0 : (int) $d['cas'];
        $cas = [];
        $exam = null;
        if ($n) {
            $given = array_values($d['ca'] ?? []);
            for ($i = 0; $i < $n; $i++) {
                $cas[] = $this->mark($given[$i] ?? '', 'CA '.($i + 1));
            }
            $exam = $this->mark($d['exam'] ?? '', 'the exam');
            $total = array_sum($cas) + $exam;
            $this->e->check((int) round($total * 10) === 1000, "The CA and exam marks must total 100. They total $total now.");
        }
        $waits = $this->store($level, self::body($d['education'], $cas, $exam, self::fitting($d['show'] ?? [], $comments)));
        $r->merge(['back' => '/standards/formats']);

        return "$level->name result format saved. ".($waits ? "$waits keeps its present format, because it is closed or already has results. The new format starts by itself with the next session." : 'It is in use now.');
    }

    private function mark($value, string $name): float|int
    {
        $t = Results::tenths($value);
        $this->e->check($t !== null && $t > 0 && $t <= 1000, "Enter the marks for $name, from 0.1 to 100 with at most one decimal.");

        return $t % 10 ? $t / 10 : intdiv($t, 10);
    }

    /**
     * Saves the new version and returns the session that keeps its present format, when the change has to wait for the
     * next one. Open sheets without any entry take the format of their session; a sheet with entries always keeps the
     * one it started with.
     */
    private function store(object $level, array $body): ?string
    {
        $body['after'] = $level->format ? self::kept($level->code) : null;
        $id = Ops::draft(self::FAMILY, self::RIGHT, Standards::hq(), self::PREFIX.$level->code, "$level->name result format", $body, today()->toDateString());
        Ops::transition(self::FAMILY, self::RIGHT, $id, 'publish');
        $open = self::sheets($level->code)->join('definitions as d', 'd.id', 's.scheme_id')->whereIn('s.state', ['draft', 'submitted'])->whereNotExists(fn ($q) => $q->from('scores')->whereColumn('scores.sheet_id', 's.id'))
            ->where('d.code', 'like', self::PREFIX.'%')->lockForUpdate()->select('s.id', 'y.name as session')->get();
        foreach ($open->groupBy('session') as $name => $rows) {
            DB::table('result_sheets')->whereIn('id', $rows->pluck('id'))->update(['scheme_id' => self::for($level->code, (string) $name)->id, 'updated_at' => now()]);
        }

        return $level->waits;
    }

    /** Everything operations.result-card needs to show a version ($id) of a level's format with a made-up learner. */
    public static function card(object $level, int $id): array
    {
        $format = self::versions($level->code)->firstWhere('id', $id);
        $res = self::sample($level, $format);
        $behaviours = Results::behaviours()->where('active', 1);
        $cards = collect([(object) ['row' => $res['learners'][1], 'ratings' => $behaviours->keys()->map(fn ($id, $i) => (object) ['behaviour' => $id, 'rating' => 5 - $i % 3]), 'attendance' => ['present' => 58, 'marked' => 60],
            'comments' => collect(['teacher' => 'A good term. Keep working hard.', 'head' => 'Good effort. Aim higher next term.'])]]);
        $term = AcademicCalendar::current('term') ?? (object) ['name' => 'First Term', 'parent_id' => null, 'vacation' => null, 'resumption' => null];

        return ['res' => $res, 'cards' => $cards, 'behaviours' => $behaviours, 'term' => $term, 'opened' => 60, 'html' => false,
            'class' => (object) ['name' => $level->name, 'school' => 'Sample School', 'teacher' => 'Sample, Teacher'], 'sheet' => (object) ['state' => 'released']] + Results::cardData($term);
    }

    /** A worked example for the preview: three made-up learners, so HQ sees the card before any school enters scores. */
    private static function sample(object $level, object $format): array
    {
        $scheme = Results::bodyWith($format, $level->grading);
        $offered = DB::table('level_subjects as x')->join('catalog as l', 'l.id', 'x.level')->join('catalog as e', 'e.id', 'l.parent_id')->where('e.code', $level->code)->distinct()->pluck('x.subject');
        $subjects = DB::table('catalog')->where(['type' => 'subject', 'active' => 1])->when($offered->isNotEmpty(), fn ($q) => $q->whereIn('id', $offered))->orderBy('position')->orderBy('name')->limit(8)->get()->keyBy('id');
        $learners = collect([1 => 'One', 2 => 'Two', 3 => 'Three'])->map(fn ($name, $id) => (object) ['id' => $id, 'identifier' => "SAMPLE-$id", 'first_name' => 'Learner', 'surname' => "Sample $name", 'gender' => null]);
        $raw = [];
        foreach ($learners as $p) {
            foreach ($subjects->keys() as $i => $sid) {
                $share = [1 => [82, 64, 91, 55, 73, 47, 68, 77], 2 => [58, 71, 66, 80, 49, 62, 53, 70], 3 => [45, 52, 60, 63, 85, 57, 74, 39]][$p->id][$i];
                foreach ($scheme['components'] as $c) {
                    $raw[$p->id][$sid][$c['code']] = ['t' => intdiv((int) round($c['max'] * 10) * $share, 100), 'absent' => false];
                }
                if (Results::isComments($scheme) && $scheme['bands']) {
                    $at = min(count($scheme['bands']) - 1, intdiv(95 - $share, 10));
                    $raw[$p->id][$sid]['comment'] = ['t' => $scheme['bands'][$at]['key'] * 10, 'absent' => false, 'note' => ['Works with confidence and needs no help.', 'Does this well and is ready for more.', 'Is making steady progress.',
                        'Is beginning to do this with some help.', 'Needs more practice at home and in school.'][min($at, 4)]];
                }
            }
        }

        return Results::tabulate($scheme, $subjects, $learners, $raw);
    }
}
