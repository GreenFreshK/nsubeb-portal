<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Phase 12 inspection and supervision (R11). Checklists are versioned definitions (family inspection_checklist).
 * Each inspection freezes its checklist version and a snapshot of the school's indicators from other modules.
 * Only the assigned inspector records it, a different officer reviews it, and findings are followed up by named
 * responsible officers. Nothing is ever published outside the authenticated portal.
 */
class Inspection
{
    const TYPES = ['score', 'yesno', 'text'];

    const FILES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];

    public function __construct(private Education $e) {}

    /** Lines "section | code | question | type | maximum". Type is score, yesno or text. */
    public static function checklistBody(Request $r): array
    {
        $text = $r->validate(['items' => 'required|string|max:30000'])['items'];
        $e = app(Education::class);
        $items = [];
        foreach (array_filter(array_map('trim', preg_split('/\R/', $text))) as $line) {
            $p = array_pad(array_map('trim', explode('|', $line)), 5, '');
            $max = $p[3] === 'score' ? Results::tenths($p[4]) : null;
            $e->check(strlen($p[0]) && strlen($p[0]) <= 80 && preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $p[1]) && strlen($p[2]) >= 3 && strlen($p[2]) <= 300 && in_array($p[3], self::TYPES, true) && ($p[3] !== 'score' || ($max && $max <= 1000)),
                "Checklist line \"$line\" must be: section | code | question | score, yesno or text | maximum for scores.");
            $e->check(! isset($items[$p[1]]), "Item code {$p[1]} is repeated.");
            $items[$p[1]] = ['section' => $p[0], 'code' => $p[1], 'question' => $p[2], 'type' => $p[3], 'max' => $max ? $max / 10 : null];
        }
        $e->check(count($items) >= 1 && count($items) <= 120, 'Use between 1 and 120 checklist items.');

        return ['items' => array_values($items)];
    }

    public function checklists(Request $r)
    {
        $units = Ops::units('inspection.manage');
        abort_if($units->isEmpty(), 403);
        $unit = Ops::home('inspection.manage', $r);
        if ($r->isMethod('post')) {
            return DB::transaction(function () use ($r, $unit) {
                if ($r->filled('id')) {
                    Ops::transition('inspection_checklist', 'inspection.manage', $r->integer('id'), $r->validate(['action' => 'required|in:publish,archive'])['action']);
                } else {
                    $m = $r->validate(['code' => 'required|regex:/^[a-z][a-z0-9-]{1,40}$/D', 'title' => 'required|string|max:120', 'effective' => 'required|date_format:Y-m-d']);
                    Ops::draft('inspection_checklist', 'inspection.manage', $unit, $m['code'], $m['title'], self::checklistBody($r), $m['effective']);
                }

                return redirect("/inspections/checklists?unit=$unit")->with('status', 'Checklist saved.');
            });
        }
        $versions = DB::table('definitions')->where(['family' => 'inspection_checklist', 'unit_id' => $unit])->orderBy('code')->orderByDesc('version')->get();
        $copy = $r->filled('copy') ? DB::table('definitions')->where('family', 'inspection_checklist')->whereIn('unit_id', Scope::path($unit))->find($r->integer('copy')) : null;

        return view('operations.inspection-checklists', compact('units', 'unit', 'versions', 'copy') + ['inherited' => Ops::definitions('inspection_checklist', $unit)]);
    }

    /** Indicators recorded with the inspection so later reviews see what the inspector saw. */
    public static function context(int $school): array
    {
        $from = today()->subDays(30)->toDateString();
        $att = DB::table('attendance_marks as m')->join('attendance_registers as r', 'r.id', 'm.register_id')->join('catalog as c', 'c.id', 'm.status')
            ->where(['r.unit_id' => $school, 'r.kind' => 'learner'])->where('r.day', '>=', $from)->selectRaw('sum(c.eligible) p, count(*) n')->first();
        $staff = DB::table('attendance_marks as m')->join('attendance_registers as r', 'r.id', 'm.register_id')->join('catalog as c', 'c.id', 'm.status')
            ->where(['r.unit_id' => $school, 'r.kind' => 'staff'])->where('r.day', '>=', $from)->selectRaw('sum(c.eligible) p, count(*) n')->first();
        $notes = DB::table('lesson_notes')->where('unit_id', $school)->where('created_at', '>=', $from)->selectRaw("count(*) n, sum(state='approved') a")->first();
        $diary = DB::table('diary_entries as d')->join('catalog as c', 'c.id', 'd.delivery')->where('d.unit_id', $school)->where('d.day', '>=', $from)->selectRaw('count(*) n, sum(c.eligible) delivered')->first();

        return ['period_from' => $from, 'learner_attendance' => $att->n ? round($att->p * 100 / $att->n, 1) : null, 'staff_attendance' => $staff->n ? round($staff->p * 100 / $staff->n, 1) : null,
            'lesson_notes' => (int) $notes->n, 'lesson_notes_approved' => (int) $notes->a, 'diary_entries' => (int) $diary->n, 'diary_delivered' => (int) $diary->delivered,
            'open_findings' => DB::table('findings')->where('unit_id', $school)->whereIn('state', ['open', 'in_progress'])->count()];
    }

    public function index(Request $r)
    {
        $units = Ops::units('inspection.view')->union(Ops::units('inspection.conduct'))->union(Ops::units('inspection.manage'))->union(Ops::units('inspection.action'));
        abort_if($units->isEmpty(), 403);
        $unit = (int) ($r->integer('unit') ?: $units->keys()->first());
        abort_unless($units->has($unit), 403);
        $below = Ops::below($unit);
        $canSee = Ops::can('inspection.view', $unit) || Ops::can('inspection.manage', $unit);
        $inspections = DB::table('inspections as i')->join('units as u', 'u.id', 'i.unit_id')->join('catalog as t', 't.id', 'i.type')->join('users as x', 'x.id', 'i.inspector')
            ->whereIn('i.unit_id', $below)->when(! $canSee, fn ($q) => $q->where('i.inspector', auth()->id()))->orderByDesc('i.planned_on')->limit(100)
            ->select('i.*', 'u.name as school', 't.name as type_name', 'x.name as inspector_name')->get();
        $findings = DB::table('findings as f')->join('units as u', 'u.id', 'f.unit_id')->join('catalog as s', 's.id', 'f.severity')->join('users as x', 'x.id', 'f.responsible')
            ->whereIn('f.unit_id', $below)->when(! $canSee, fn ($q) => $q->where(fn ($b) => $b->where('f.responsible', auth()->id())->orWhereIn('f.inspection_id', $inspections->pluck('id'))))
            ->orderByRaw("f.state in ('verified','resolved')")->orderBy('f.due')->limit(100)->select('f.*', 'u.name as school', 's.name as severity_name', 'x.name as responsible_name')->get();
        $schools = DB::table('units')->whereIn('id', $below)->where(['kind' => 'school', 'active' => 1])->orderBy('name')->get();
        $types = DB::table('catalog')->where(['type' => 'inspection_type', 'active' => 1])->orderBy('position')->get();
        $inspectors = DB::table('users as u')->join('assignments as a', 'a.user_id', 'u.id')->join('permission_role as pr', 'pr.role_id', 'a.role_id')->join('permissions as p', 'p.id', 'pr.permission_id')
            ->where('p.code', 'inspection.conduct')->whereNull('a.revoked_at')->where('u.active', 1)->distinct()->orderBy('u.name')->get(['u.id', 'u.name']);
        $checklists = Ops::definitions('inspection_checklist', $unit);

        return view('operations.inspections', compact('units', 'unit', 'inspections', 'findings', 'schools', 'types', 'inspectors', 'checklists'));
    }

    private function inspection(int $id)
    {
        $i = DB::table('inspections')->lockForUpdate()->find($id);
        abort_unless($i, 404);
        $see = Ops::can('inspection.view', $i->unit_id) || Ops::can('inspection.manage', $i->unit_id) || $i->inspector === auth()->id();
        abort_unless($see, 403);

        return $i;
    }

    public function show(int $id)
    {
        $i = DB::transaction(fn () => $this->inspection($id));
        $checklist = DB::table('definitions')->find($i->checklist_id);
        $items = collect(json_decode($checklist->body, true)['items'])->groupBy('section');
        $responses = DB::table('inspection_responses')->where('inspection_id', $id)->get()->keyBy('item');
        $evidence = DB::table('inspection_evidence')->where('inspection_id', $id)->get();
        $findings = DB::table('findings as f')->join('catalog as s', 's.id', 'f.severity')->join('users as x', 'x.id', 'f.responsible')->where('f.inspection_id', $id)->select('f.*', 's.name as severity_name', 'x.name as responsible_name')->get();
        $updates = DB::table('finding_updates as u')->join('users as x', 'x.id', 'u.officer')->whereIn('u.finding_id', $findings->pluck('id'))->orderBy('u.id')->select('u.*', 'x.name as officer_name')->get()->groupBy('finding_id');
        $school = DB::table('units')->find($i->unit_id);
        $severities = DB::table('catalog')->where(['type' => 'finding_severity', 'active' => 1])->orderBy('position')->get();
        $officers = DB::table('users as u')->join('assignments as a', 'a.user_id', 'u.id')->join('permission_role as pr', 'pr.role_id', 'a.role_id')->join('permissions as p', 'p.id', 'pr.permission_id')
            ->where('p.code', 'inspection.action')->whereIn('a.unit_id', Scope::path($i->unit_id))->whereNull('a.revoked_at')->distinct()->get(['u.id', 'u.name']);
        $steps = Ops::steps('inspection', $id);

        return view('operations.inspection', compact('i', 'checklist', 'items', 'responses', 'evidence', 'findings', 'updates', 'school', 'severities', 'officers', 'steps') + ['context' => json_decode($i->context ?? '{}', true)]);
    }

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:schedule,record,evidence,finding,submit,review,cancel,update'])['action'];

        return DB::transaction(fn () => $this->{'act'.Str::studly($action)}($r));
    }

    private function actSchedule(Request $r)
    {
        $d = $r->validate(['school' => 'required|integer', 'type' => 'required|string', 'checklist' => 'required|string|max:64', 'inspector' => 'required|integer', 'planned_on' => 'required|date_format:Y-m-d']);
        $school = DB::table('units')->where(['id' => $d['school'], 'kind' => 'school', 'active' => 1])->first();
        $this->e->check((bool) $school, 'Choose an active school.');
        Ops::allow('inspection.manage', $school->id);
        $type = $this->e->ref('inspection_type', $d['type']);
        $checklist = Ops::definition('inspection_checklist', $school->id, $d['checklist']);
        $this->e->check((bool) $checklist, 'No published checklist with this code applies to the school.');
        $inspector = \App\Models\User::where('active', 1)->find($d['inspector']);
        $this->e->check($inspector && app(Registry::class)->units($inspector, 'inspection.conduct')->where('units.id', $school->id)->exists(), 'The inspector must hold inspection rights over this school.');
        $id = DB::table('inspections')->insertGetId(['unit_id' => $school->id, 'type' => $type->id, 'checklist_id' => $checklist->id, 'inspector' => $inspector->id, 'scheduled_by' => auth()->id(),
            'planned_on' => $d['planned_on'], 'state' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);
        Ops::step('inspection', $id, null, 'scheduled', null, ['checklist' => $checklist->code, 'version' => $checklist->version]);
        Library::send('inspection.scheduled', $school->id, $id);

        return back()->with('status', 'Inspection scheduled.');
    }

    private function conducting(Request $r)
    {
        $i = $this->inspection($r->integer('inspection'));
        abort_unless($i->inspector === auth()->id() && Ops::can('inspection.conduct', $i->unit_id), 403, 'Only the assigned inspector can record this inspection.');
        $this->e->check(in_array($i->state, ['scheduled', 'in_progress']), 'This inspection is no longer open for recording.');
        if ($i->state === 'scheduled') {
            DB::table('inspections')->where('id', $i->id)->update(['state' => 'in_progress', 'context' => json_encode(self::context($i->unit_id)), 'updated_at' => now()]);
            Ops::step('inspection', $i->id, 'scheduled', 'in_progress');
        }

        return $i;
    }

    private function actRecord(Request $r)
    {
        $i = $this->conducting($r);
        $d = $r->validate(['value' => 'array', 'value.*' => 'nullable|string|max:1000', 'comment' => 'array', 'comment.*' => 'nullable|string|max:1000', 'summary' => 'nullable|string|max:5000']);
        $items = collect(json_decode(DB::table('definitions')->where('id', $i->checklist_id)->value('body'), true)['items'])->keyBy('code');
        foreach ($d['value'] ?? [] as $code => $value) {
            $this->e->check($items->has($code), 'Unknown checklist item.');
            $item = $items[$code];
            if ($value !== null && $value !== '') {
                if ($item['type'] === 'score') {
                    $t = Results::tenths($value);
                    $this->e->check($t !== null && $t <= (int) round($item['max'] * 10), "{$item['question']}: score between 0 and {$item['max']}.");
                } elseif ($item['type'] === 'yesno') {
                    $this->e->check(in_array($value, ['yes', 'no'], true), "{$item['question']}: answer yes or no.");
                }
            }
            DB::table('inspection_responses')->updateOrInsert(['inspection_id' => $i->id, 'item' => $code], ['value' => $value, 'comment' => $d['comment'][$code] ?? null]);
        }
        DB::table('inspections')->where('id', $i->id)->update(['summary' => $d['summary'] ?? null, 'updated_at' => now()]);

        return back()->with('status', 'Responses saved.');
    }

    private function actEvidence(Request $r)
    {
        $i = $this->conducting($r);
        $file = $r->validate(['file' => 'required|file|max:'.min(8192, (int) Scope::resolve($i->unit_id, 'upload_kb')->amount).'|mimes:pdf,jpg,png'])['file'];
        $ext = strtolower($file->getClientOriginalExtension());
        $this->e->check(($ext === 'jpeg' ? 'image/jpeg' : (self::FILES[$ext] ?? null)) === $file->getMimeType(), 'The file content does not match its type.');
        $id = (string) Str::uuid();
        abort_unless(Images::put("inspections/$id", (string) file_get_contents($file->getRealPath())), 500);
        DB::table('inspection_evidence')->insert(['id' => $id, 'inspection_id' => $i->id, 'name' => Str::limit(preg_replace('/[^\w .-]/', '', $file->getClientOriginalName()), 150, ''), 'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        Registry::audit('inspection.evidence', ['inspection' => $i->id, 'file' => $id]);

        return back()->with('status', 'Evidence attached.');
    }

    public function evidence(string $id)
    {
        $f = DB::table('inspection_evidence')->find($id);
        abort_unless($f, 404);
        DB::transaction(fn () => $this->inspection($f->inspection_id));
        Registry::audit('inspection.evidence_read', ['file' => $id]);

        return response((string) Images::get("inspections/$id"), 200, ['Content-Type' => $f->mime, 'Content-Disposition' => 'attachment; filename="'.$f->name.'"']);
    }

    private function actFinding(Request $r)
    {
        $i = $this->conducting($r);
        $d = $r->validate(['severity' => 'required|string', 'finding' => 'required|string|max:3000', 'recommendation' => 'required|string|max:3000', 'responsible' => 'required|integer', 'due' => 'nullable|date_format:Y-m-d|after_or_equal:today']);
        $severity = $this->e->ref('finding_severity', $d['severity']);
        $officer = \App\Models\User::where('active', 1)->find($d['responsible']);
        $this->e->check($officer && app(Registry::class)->units($officer, 'inspection.action')->where('units.id', $i->unit_id)->exists(), 'The responsible officer must hold inspection.action for this school.');
        $due = $d['due'] ?? today()->addDays(Ops::policy($i->unit_id, 'inspection_followup_days'))->toDateString();
        $id = DB::table('findings')->insertGetId(['inspection_id' => $i->id, 'unit_id' => $i->unit_id, 'severity' => $severity->id, 'finding' => $d['finding'], 'recommendation' => $d['recommendation'],
            'responsible' => $officer->id, 'due' => $due, 'state' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('finding_updates')->insert(['finding_id' => $id, 'state' => 'open', 'note' => 'Recorded by inspector', 'officer' => auth()->id(), 'created_at' => now()]);

        return back()->with('status', "Finding recorded. Action due $due.");
    }

    private function actSubmit(Request $r)
    {
        $i = $this->conducting($r);
        $items = collect(json_decode(DB::table('definitions')->where('id', $i->checklist_id)->value('body'), true)['items']);
        $responses = DB::table('inspection_responses')->where('inspection_id', $i->id)->pluck('value', 'item');
        $missing = $items->filter(fn ($it) => $it['type'] !== 'text' && blank($responses[$it['code']] ?? null));
        $this->e->check($missing->isEmpty(), 'Answer every scored and yes or no item before submitting. Missing: '.$missing->pluck('question')->take(3)->implode('; '));
        $score = $items->where('type', 'score')->sum(fn ($it) => Results::tenths($responses[$it['code']]));
        $max = $items->where('type', 'score')->sum(fn ($it) => (int) round($it['max'] * 10));
        DB::table('inspections')->where('id', $i->id)->update(['state' => 'submitted', 'score' => $score / 10, 'maximum' => $max / 10, 'submitted_at' => now(), 'updated_at' => now()]);
        Ops::step('inspection', $i->id, $i->state, 'submitted');

        return back()->with('status', 'Inspection submitted for review.');
    }

    private function actReview(Request $r)
    {
        \App\Impersonation::guard('inspection.review');
        $i = $this->inspection($r->integer('inspection'));
        $d = $r->validate(['decision' => 'required|in:reviewed,in_progress', 'comment' => 'nullable|string|max:1000|required_if:decision,in_progress']);
        Ops::allow('inspection.review', $i->unit_id);
        abort_if($i->inspector === auth()->id(), 403, 'A different officer must review the inspection.');
        abort_unless(Ops::holdsRole(Ops::workflow('inspection')?->approval_role, $i->unit_id), 403);
        $this->e->check($i->state === 'submitted', 'Only submitted inspections can be reviewed.');
        DB::table('inspections')->where('id', $i->id)->update(['state' => $d['decision'], 'reviewer' => auth()->id(), 'reviewed_at' => $d['decision'] === 'reviewed' ? now() : null, 'updated_at' => now()]);
        Ops::step('inspection', $i->id, 'submitted', $d['decision'], $d['comment'] ?? null);

        return back()->with('status', $d['decision'] === 'reviewed' ? 'Inspection review recorded.' : 'Returned to the inspector.');
    }

    private function actCancel(Request $r)
    {
        $i = $this->inspection($r->integer('inspection'));
        Ops::allow('inspection.manage', $i->unit_id);
        $this->e->check(in_array($i->state, ['scheduled', 'in_progress']), 'Only open inspections can be cancelled.');
        $comment = $r->validate(['comment' => 'required|string|max:500'])['comment'];
        DB::table('inspections')->where('id', $i->id)->update(['state' => 'cancelled', 'updated_at' => now()]);
        Ops::step('inspection', $i->id, $i->state, 'cancelled', $comment);

        return back()->with('status', 'Inspection cancelled.');
    }

    /** Follow-up: the responsible officer moves a finding to in progress or resolved; a reviewer or inspector verifies it. */
    private function actUpdate(Request $r)
    {
        $d = $r->validate(['finding' => 'required|integer', 'state' => 'required|in:in_progress,resolved,verified,open', 'note' => 'required|string|max:1000']);
        $f = DB::table('findings')->lockForUpdate()->find($d['finding']);
        abort_unless($f, 404);
        $i = DB::table('inspections')->find($f->inspection_id);
        if (in_array($d['state'], ['in_progress', 'resolved'])) {
            abort_unless($f->responsible === auth()->id() && Ops::can('inspection.action', $f->unit_id), 403);
            $this->e->check(in_array($f->state, ['open', 'in_progress']), 'This finding is already resolved.');
        } else {
            \App\Impersonation::guard('finding.verify');
            abort_unless(($i->inspector === auth()->id() || Ops::can('inspection.review', $f->unit_id)) && $f->responsible !== auth()->id(), 403);
            $this->e->check($f->state === 'resolved', 'Only resolved findings can be verified or reopened.');
        }
        DB::table('findings')->where('id', $f->id)->update(['state' => $d['state'], 'updated_at' => now()]);
        DB::table('finding_updates')->insert(['finding_id' => $f->id, 'state' => $d['state'], 'note' => $d['note'], 'officer' => auth()->id(), 'created_at' => now()]);
        Registry::audit('finding.'.$d['state'], ['finding' => $f->id]);

        return back()->with('status', 'Finding updated.');
    }

    /** Inspection activity and open actions per school or child unit, with average percentage scores. */
    public function report(Request $r)
    {
        $units = Ops::units('inspection.view');
        abort_if($units->isEmpty(), 403);
        $d = $r->validate(['unit' => 'nullable|integer', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'export' => 'nullable|in:xlsx,pdf']);
        $unit = (int) ($d['unit'] ?? $units->keys()->first());
        abort_unless($units->has($unit), 403);
        $from = $d['from'] ?? today()->subYear()->toDateString();
        $to = $d['to'] ?? today()->toDateString();
        $rows = self::activity($unit, $from, $to);
        if ($d['export'] ?? null) {
            return Ops::export($d['export'], 'Inspection activity', ['Unit', 'Scheduled', 'Completed', 'Average score %', 'Open actions', 'Overdue actions', 'Resolved or verified'], array_map('array_values', $rows), 'inspections', ['Period' => "$from to $to"]);
        }

        return view('operations.inspection-report', compact('units', 'unit', 'rows', 'from', 'to'));
    }

    public static function activity(int $unit, string $from, string $to): array
    {
        $u = DB::table('units')->find($unit);
        $groups = $u->kind === 'school' ? [$unit => [$unit]] : DB::table('units')->where(['parent_id' => $unit, 'active' => 1])->orderBy('name')->pluck('id')->mapWithKeys(fn ($c) => [$c => Ops::below($c)])->all();
        $rows = [];
        foreach ($groups as $gid => $ids) {
            $ins = DB::table('inspections')->whereIn('unit_id', $ids)->whereBetween('planned_on', [$from, $to])->where('state', '!=', 'cancelled')
                ->selectRaw("count(*) n, sum(state='reviewed') done, sum(case when state in ('submitted','reviewed') and maximum > 0 then score*1000/maximum end) pct_sum, sum(state in ('submitted','reviewed') and maximum > 0) scored")->first();
            $f = DB::table('findings')->whereIn('unit_id', $ids)->selectRaw("sum(state in ('open','in_progress')) open, sum(state in ('open','in_progress') and due < ?) overdue, sum(state in ('resolved','verified')) closed", [today()->toDateString()])->first();
            $rows[] = ['label' => DB::table('units')->where('id', $gid)->value('name'), 'scheduled' => (int) $ins->n, 'completed' => (int) $ins->done,
                'average' => $ins->scored ? round($ins->pct_sum / $ins->scored / 10, 1) : null, 'open' => (int) $f->open, 'overdue' => (int) $f->overdue, 'closed' => (int) $f->closed];
        }

        return $rows;
    }
}
