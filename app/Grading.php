<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Grading systems (/standards/grading), one per education level: Primary, Junior Secondary, ECCE and so on.
 * Each grade covers a range of marks (A, 70 to 100, Excellent). For comment results (App\ResultFormat) the teacher picks
 * one of the same grades without entering marks.
 * A change takes effect as soon as it is saved (owner decision, 19 December 2026): no draft, date or second officer.
 * A marks system must cover 0 to 100 to be used. While it has a gap, the change waits as a draft and the last complete
 * version stays in use. Every change is a version in `definitions`, so approved results keep the grades they were
 * approved with (result_sheets.grading_id).
 */
class Grading
{
    const FAMILY = 'grading_system';

    const RIGHT = 'grading.manage';

    public function __construct(private Education $e) {}

    // ---- Reading -------------------------------------------------------------------------------------------

    /** Body with every key filled, whatever version of the portal wrote it. Grades are in $body['bands']. */
    public static function body(object $definition): array
    {
        $b = json_decode($definition->body, true) + ['bands' => [], 'education' => [], 'levels' => [], 'sessions' => [], 'components' => [], 'behaviour_scale' => 5];
        foreach ($b['bands'] as $i => $g) {
            $b['bands'][$i] += ['key' => $i + 1, 'remark' => ''];
        }
        $b['next'] ??= count($b['bands']) + 1;
        $b['pass_mark'] ??= collect($b['bands'])->filter(fn ($g) => strtolower($g['remark']) !== 'fail')->min('min') ?? 40;

        return $b;
    }

    /** Every grading system by code: the version in use (live), unfinished changes (pending) and what the screen shows (work). */
    public static function systems()
    {
        $rows = DB::table('definitions as d')->leftJoin('users as u', 'u.id', 'd.officer')->where(['d.family' => self::FAMILY, 'd.unit_id' => Standards::hq()])
            ->whereIn('d.state', ['published', 'draft'])->orderByDesc('d.version')->select('d.*', 'u.name as officer_name')->get()->groupBy('code');
        $order = DB::table('catalog')->where('type', 'education')->orderBy('position')->pluck('name', 'code');

        return $rows->map(function ($versions, $code) use ($order) {
            $live = $versions->firstWhere('state', 'published');
            $pending = $versions->first(fn ($v) => $v->state === 'draft' && (! $live || $v->version > $live->version));
            $work = $pending ?? $live;
            if (! $work) {
                return null;
            }
            $body = self::body($work);

            return (object) ['code' => $code, 'title' => $work->title, 'live' => $live, 'pending' => $pending, 'work' => $work, 'body' => $body,
                'grades' => $body['bands'], 'problems' => self::problems($body), 'education' => $order->only($body['education']),
                'position' => $order->keys()->search($body['education'][0] ?? '')];
        })->filter()->sortBy('position');
    }

    /** What stops a system from being used: marks no grade covers, or no grades at all. */
    public static function problems(array $body): array
    {
        $bands = collect($body['bands']);
        if ($bands->count() < 2) {
            return ['Add at least two grades.'];
        }
        $out = [];
        $bands = $bands->sortBy('min')->values();
        $show = fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
        if ($bands[0]['min'] > 0) {
            $out[] = 'No grade covers marks from 0 to '.$show($bands[0]['min']).'.';
        }
        for ($i = 1; $i < $bands->count(); $i++) {
            // 69 and then 70 is complete: a mark between them, such as 69.5, takes the lower grade.
            if (round(($bands[$i]['min'] - $bands[$i - 1]['max']) * 100) > 100) {
                $out[] = 'No grade covers marks between '.$show($bands[$i - 1]['max']).' and '.$show($bands[$i]['min']).'.';
            }
        }
        if ($bands->last()['max'] < 100) {
            $out[] = 'No grade covers marks from '.$show($bands->last()['max']).' to 100.';
        }

        return $out;
    }

    // ---- Saving --------------------------------------------------------------------------------------------

    public function save(Request $r, string $action): string
    {
        Impersonation::guard('standards.grading');
        $message = match ($action) {
            'system' => $this->saveSystem($r),
            'system-delete' => $this->deleteSystem($r),
            'grades' => $this->addGrades($r),
            'grade' => $this->editGrade($r),
            'grades-delete' => $this->deleteGrades($r),
            default => abort(404),
        };

        return $message;
    }

    private function find(Request $r): object
    {
        $system = self::systems()->get((string) $r->validate(['system' => 'required|string|max:60'])['system']);
        abort_unless($system, 404);
        // The screen sends the version it showed, so two officers cannot overwrite each other unseen.
        $this->e->check(! $r->filled('base') || $r->integer('base') === (int) $system->work->id, 'Someone else has just changed this grading system. Check the grades below and try again.');

        return $system;
    }

    private function saveSystem(Request $r): string
    {
        $old = $r->filled('system') ? $this->find($r) : null;
        $d = $r->validate(['title' => 'required|string|max:120', 'education' => 'required|array|min:1',
            'education.*' => 'string|distinct|exists:catalog,code,type,education', 'pass_mark' => 'nullable|numeric|min:0|max:100', 'copy' => 'nullable|string|max:60'],
            ['education.required' => 'Tick at least one education level.']);
        $systems = self::systems();
        foreach ($systems as $s) {
            if ($s->code === ($old->code ?? null)) {
                continue;
            }
            $this->e->check(strcasecmp($s->title, $d['title']) !== 0, "A grading system named $s->title already exists.");
            $taken = $s->education->only($d['education']);
            $this->e->check($taken->isEmpty(), $taken->implode(', ')." already uses $s->title. Untick it there first: each education level has one grading system.");
        }
        $body = $old ? $old->body : ['bands' => [], 'next' => 1, 'levels' => [], 'sessions' => [], 'components' => [], 'behaviour_scale' => 5, 'pass_mark' => 40];
        if (! $old && ($d['copy'] ?? null)) {
            $from = $systems->get($d['copy']);
            $this->e->check((bool) $from, 'The grading system to copy no longer exists.');
            $body = array_merge($body, ['bands' => $from->body['bands'], 'next' => $from->body['next'], 'pass_mark' => $from->body['pass_mark']]);
        }
        $body['education'] = array_values($d['education']);
        if (isset($d['pass_mark'])) {
            $body['pass_mark'] = (float) $d['pass_mark'];
        }
        $code = $old->code ?? $this->code($d['title']);
        $r->merge(['back' => "/standards/grading?system=$code"]);

        return "$d[title] saved. ".$this->store($code, $d['title'], $body);
    }

    private function code(string $title): string
    {
        $base = substr('grading-'.(\Illuminate\Support\Str::slug($title) ?: 'system'), 0, 36);
        for ($code = $base, $i = 2; DB::table('definitions')->where(['family' => self::FAMILY, 'code' => $code])->exists(); $i++) {
            $code = "$base-$i";
        }

        return $code;
    }

    private function deleteSystem(Request $r): string
    {
        $system = $this->find($r);
        Results::lockOld();
        $versions = DB::table('definitions')->where(['family' => self::FAMILY, 'code' => $system->code, 'unit_id' => Standards::hq()])->lockForUpdate()->get();
        $why = $versions->flatMap(fn ($v) => Standards::usage('definitions', $v));
        $this->e->check($why->isEmpty() && ! $this->openComments($system)->exists(), "$system->title cannot be deleted because class results already use it.");
        DB::table('definitions')->whereIn('id', $versions->pluck('id'))->delete();
        Registry::audit('standards.grading.deleted', ['code' => $system->code, 'rows' => $versions]);
        $r->merge(['back' => '/standards/grading']);

        return "$system->title deleted.";
    }

    /** Grades teachers have picked from this system for comment results that are not approved yet. */
    private function openComments(object $system)
    {
        return DB::table('scores as s')->join('result_sheets as t', 't.id', 's.sheet_id')->join('class_groups as c', 'c.id', 't.class_id')->join('catalog as l', 'l.id', 'c.level')->join('catalog as e', 'e.id', 'l.parent_id')
            ->whereIn('e.code', $system->body['education'])->where('s.component', 'comment')->whereIn('t.state', ['draft', 'submitted']);
    }

    /** Adds one or many grades: name[], remark[] and, for marks, min[] and max[]. Rows left completely blank are skipped. */
    private function addGrades(Request $r): string
    {
        $system = $this->find($r);
        $d = $r->validate(['name' => 'required|array|max:20', 'name.*' => 'nullable|string|max:60', 'min' => 'array', 'min.*' => 'nullable|string|max:8', 'max' => 'array', 'max.*' => 'nullable|string|max:8', 'remark' => 'array', 'remark.*' => 'nullable|string|max:200']);
        $body = $system->body;
        $added = 0;
        foreach ($d['name'] as $i => $name) {
            $row = [$name, $d['min'][$i] ?? null, $d['max'][$i] ?? null, $d['remark'][$i] ?? null];
            if (! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $body['bands'][] = $this->grade($row, $i + 1) + ['key' => $body['next']++];
            $added++;
        }
        $this->e->check($added > 0, 'Enter at least one grade.');

        return $added.($added === 1 ? ' grade' : ' grades').' added. '.$this->store($system->code, $system->title, $body);
    }

    private function editGrade(Request $r): string
    {
        $system = $this->find($r);
        $d = $r->validate(['key' => 'required|integer', 'name' => 'nullable|string|max:60', 'min' => 'nullable|string|max:8', 'max' => 'nullable|string|max:8', 'remark' => 'nullable|string|max:200']);
        $body = $system->body;
        $at = array_search($d['key'], array_column($body['bands'], 'key'));
        $this->e->check($at !== false, 'That grade no longer exists.');
        $body['bands'][$at] = $this->grade([$d['name'] ?? '', $d['min'] ?? null, $d['max'] ?? null, $d['remark'] ?? null]) + ['key' => $d['key']];

        return "Grade {$body['bands'][$at]['grade']} saved. ".$this->store($system->code, $system->title, $body);
    }

    private function deleteGrades(Request $r): string
    {
        $system = $this->find($r);
        $keys = array_map('intval', $r->validate(['keys' => 'required|array', 'keys.*' => 'integer'], ['keys.required' => 'Select at least one grade.'])['keys']);
        $body = $system->body;
        $gone = array_filter($body['bands'], fn ($g) => in_array($g['key'], $keys, true));
        $this->e->check((bool) $gone, 'Those grades no longer exist.');
        // Comment results still being entered follow the grades in use, so a grade a teacher has already chosen stays.
        $used = $this->openComments($system)->whereIn('s.score', $keys)->distinct()->pluck('s.score')->map(fn ($v) => (int) $v)->all();
        $names = implode(', ', array_column(array_filter($gone, fn ($g) => in_array($g['key'], $used, true)), 'grade'));
        $this->e->check(! $used, "$names cannot be deleted: teachers have already given it in results that are not approved yet. You can rename it instead.");
        $body['bands'] = array_values(array_filter($body['bands'], fn ($g) => ! in_array($g['key'], $keys, true)));

        return count($gone).(count($gone) === 1 ? ' grade' : ' grades').' deleted. '.$this->store($system->code, $system->title, $body);
    }

    /** Validates one grade. $row is name, start mark, end mark, remark. */
    private function grade(array $row, ?int $number = null): array
    {
        [$name, $min, $max, $remark] = array_map(fn ($v) => trim((string) $v), $row);
        $at = $number ? "Grade #$number: " : '';
        $this->e->check($name !== '', $at.'enter the grade name.');
        $this->e->check((bool) preg_match('/^[A-Za-z0-9+\-\/ ]{1,20}$/D', $name), $at.'a grade name has up to 20 letters, numbers, +, - or /.');
        $lo = Standards::hundredths($min);
        $hi = Standards::hundredths($max);
        $this->e->check($lo !== null && $hi !== null, $at.'start and end marks are between 0 and 100, with at most two decimals.');
        $this->e->check($hi > $lo, $at.'the end mark must be greater than the start mark.');
        $this->e->check($remark !== '' && mb_strlen($remark) <= 60, $at.'enter a remark of up to 60 characters.');

        return ['min' => $lo / 100, 'max' => $hi / 100, 'grade' => $name, 'remark' => $remark];
    }

    /** Saves the change and puts it into use at once when the system is complete. Returns what happened, for the user. */
    private function store(string $code, string $title, array $body): string
    {
        $bands = collect($body['bands']);
        $this->e->check($bands->count() <= 20, 'A grading system has at most 20 grades.');
        $twice = $bands->groupBy(fn ($g) => mb_strtolower($g['grade']))->first(fn ($g) => $g->count() > 1);
        $this->e->check(! $twice, 'Grade '.($twice[0]['grade'] ?? '').' is already in this grading system.');
        $bands = $bands->sortByDesc('min')->values();
        for ($i = 1; $i < $bands->count(); $i++) {
            $this->e->check($bands[$i]['max'] < $bands[$i - 1]['min'], "The marks of {$bands[$i]['grade']} and {$bands[$i - 1]['grade']} overlap.");
        }
        $body['bands'] = $bands->values()->all();
        $hq = Standards::hq();
        // Only one unfinished change per system: the new one includes it.
        DB::table('definitions')->where(['family' => self::FAMILY, 'code' => $code, 'unit_id' => $hq, 'state' => 'draft'])->delete();
        $id = Ops::draft(self::FAMILY, self::RIGHT, $hq, $code, $title, $body, today()->toDateString());
        $problems = self::problems($body);
        if ($problems) {
            $live = DB::table('definitions')->where(['family' => self::FAMILY, 'code' => $code, 'unit_id' => $hq, 'state' => 'published'])->exists();

            return ($live ? 'Not in use yet, so the previous grades still apply. ' : 'Not in use yet. ').implode(' ', $problems);
        }
        Results::lockOld();
        Ops::transition(self::FAMILY, self::RIGHT, $id, 'publish');

        return 'It is in use now.';
    }
}
