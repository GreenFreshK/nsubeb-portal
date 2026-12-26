<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Phase 9 lesson notes (R12) and e-diary (R07). Notes are prefilled from the applicable scheme week, move through
 * draft, submitted, approved or returned, and keep every submitted version with its review outcome and dates.
 * Diary entries link a delivered period to the scheme week and lesson note. Coverage is derived from both.
 */
class Lessons
{
    const FIELDS = ['topic' => 'Topic', 'objectives' => 'Objectives', 'previous_knowledge' => 'Previous knowledge', 'materials' => 'Instructional materials', 'method' => 'Method',
        'presentation' => 'Presentation', 'activities' => 'Learner activities', 'evaluation' => 'Evaluation', 'conclusion' => 'Conclusion', 'assignment' => 'Assignment'];

    const FILES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

    public function __construct(private Education $e) {}

    /** Additional lesson-note fields from Configuration Centre (type lesson_field). */
    public static function extraFields()
    {
        return DB::table('catalog')->where(['type' => 'lesson_field', 'active' => 1])->orderBy('position')->get();
    }

    public function index(Request $r)
    {
        $units = Ops::units('lesson.write')->union(Ops::units('lesson.review'))->union(Ops::units('lesson.view'));
        abort_if($units->isEmpty(), 403);
        $d = $r->validate(['unit' => 'nullable|integer', 'class' => 'nullable|integer', 'subject' => 'nullable|integer', 'term' => 'nullable|integer', 'week' => 'nullable|integer|min:1|max:20', 'note' => 'nullable|integer', 'state' => 'nullable|string|max:12']);
        $unit = (int) ($d['unit'] ?? $units->first(fn ($u) => $u->kind === 'school')?->id ?? $units->keys()->first());
        abort_unless($units->has($unit), 403);
        $school = $units[$unit]->kind === 'school';
        $write = $school && Ops::can('lesson.write', $unit);
        $classes = $school && $write ? Ops::classes('lesson.write', $unit) : collect();
        $prefill = null;
        $note = null;
        if ($d['note'] ?? null) {
            $note = $this->visible()->where('n.id', $d['note'])->first();
            abort_unless($note, 403);
        } elseif ($write && ($d['class'] ?? null) && ($d['subject'] ?? null) && ($d['term'] ?? null)) {
            $class = Ops::classAllowed('lesson.write', $d['class']);
            $term = DB::table('catalog')->find($d['term']);
            $week = $d['week'] ?? Curriculum::weekOf($term, today()->toDateString());
            $scheme = Curriculum::effective($unit, $class->level, $d['subject'], $d['term']);
            $prefill = $scheme ? DB::table('scheme_weeks')->where(['scheme_id' => $scheme->id, 'week' => $week])->first() : null;
            $prefill = (object) ['week' => $week, 'scheme_week' => $prefill];
        }
        $notes = $this->visible()->whereIn('n.unit_id', Ops::below($unit))->when($d['state'] ?? null, fn ($q, $s) => $q->where('n.state', $s))->orderByDesc('n.id')->limit(100)->get();
        $versions = $note ? DB::table('lesson_versions')->where('lesson_note_id', $note->id)->orderBy('version')->get() : collect();
        $files = $note ? DB::table('lesson_files')->where('lesson_note_id', $note->id)->get() : collect();
        $diary = DB::table('diary_entries as d')->join('class_groups as c', 'c.id', 'd.class_id')->join('catalog as s', 's.id', 'd.subject')->join('catalog as st', 'st.id', 'd.delivery')
            ->whereIn('d.unit_id', Ops::below($unit))->when(! Ops::can('lesson.review', $unit) && ! Ops::can('lesson.view', $unit), fn ($q) => $q->where('d.author', auth()->id()))
            ->orderByDesc('d.day')->limit(60)->select('d.*', 'c.name as class_name', 's.name as subject_name', 'st.name as delivery_name')->get();
        $refs = fn ($type) => DB::table('catalog')->where(['type' => $type, 'active' => 1])->orderBy('position')->orderBy('name')->get();

        $share = $note && (int) $note->author === (int) auth()->id() && $note->state === 'approved' ? ['why' => SharedNotes::refusal($note), 'topics' => SharedNotes::topics($note), 'id' => DB::table('shared_notes')->where('lesson_note_id', $note->id)->value('id')] : null;
        $from = $note?->shared_id ? DB::table('shared_notes as n')->join('people as p', 'p.id', 'n.teacher')->join('units as u', 'u.id', 'n.unit_id')->where('n.id', $note->shared_id)->selectRaw("n.id, n.state, concat(p.first_name, ' ', p.surname) as writer, u.name as school")->first() : null;

        return view('operations.lessons', compact('share', 'from') + compact('units', 'unit', 'school', 'write', 'classes', 'prefill', 'note', 'notes', 'versions', 'files', 'diary') + ['subjects' => $refs('subject'), 'terms' => $refs('term'),
            'deliveries' => $refs('delivery_status'), 'extras' => self::extraFields(), 'filters' => $d]);
    }

    /** Notes the user may see: their own, or any in units where they hold lesson.review or lesson.view. */
    private function visible()
    {
        $units = $this->e->units('lesson.review')->select('units.id')->union($this->e->units('lesson.view')->select('units.id'));

        return DB::table('lesson_notes as n')->join('class_groups as c', 'c.id', 'n.class_id')->join('catalog as s', 's.id', 'n.subject')->join('people as p', 'p.id', 'n.teacher')
            ->where(fn ($q) => $q->where('n.author', auth()->id())->orWhereIn('n.unit_id', $units))->select('n.*', 'c.name as class_name', 's.name as subject_name', 'p.surname as teacher_name');
    }

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:note,submit,review,file,diary,diary_review'])['action'];

        return DB::transaction(fn () => $this->{'act'.Str::studly($action)}($r));
    }

    private function content(Request $r): array
    {
        $rules = array_fill_keys(array_keys(self::FIELDS), 'nullable|string|max:5000');
        $rules['topic'] = 'required|string|max:300';
        foreach (self::extraFields() as $f) {
            $rules['x_'.$f->code] = ($f->mandatory ? 'required' : 'nullable').'|'.match ($f->format) {
                'number' => 'numeric', 'date' => 'date_format:Y-m-d', default => 'string|max:'.($f->max_length ?: 3000)
            };
        }
        $d = $r->validate($rules);
        $extra = collect($d)->filter(fn ($v, $k) => str_starts_with($k, 'x_'))->all();

        return [collect($d)->only(array_keys(self::FIELDS))->all(), $extra];
    }

    private function actNote(Request $r)
    {
        $id = $r->integer('id');
        if ($id) {
            $note = DB::table('lesson_notes')->lockForUpdate()->find($id);
            abort_unless($note && $note->author === auth()->id(), 403);
            $this->e->check(in_array($note->state, ['draft', 'returned']), 'Submitted and approved notes cannot be edited.');
            AcademicCalendar::assertWritable($note->term_id, 'lesson_notes');
            [$fields, $extra] = $this->content($r);
            DB::table('lesson_notes')->where('id', $id)->update($fields + ['extra' => json_encode($extra), 'state' => 'draft', 'updated_at' => now()]);
            Registry::audit('lesson.edited', ['id' => $id]);

            return redirect("/lessons?unit=$note->unit_id&note=$id")->with('status', 'Lesson note saved.');
        }
        $d = $r->validate(['class' => 'required|integer', 'subject' => 'required|integer|exists:catalog,id,type,subject', 'term' => 'required|integer|exists:catalog,id,type,term', 'week' => 'required|integer|min:1|max:20']);
        $class = Ops::classAllowed('lesson.write', $d['class']);
        $me = Ops::me();
        $this->e->check($me && $me->kind === 'staff', 'Only staff records can author lesson notes.');
        $this->e->check(DB::table('catalog')->where(['id' => $d['term'], 'parent_id' => $class->session])->exists(), 'Choose a term of the class session.');
        AcademicCalendar::assertWritable($d['term'], 'lesson_notes');
        $scheme = Curriculum::effective($class->unit_id, $class->level, $d['subject'], $d['term']);
        $sw = $scheme ? DB::table('scheme_weeks')->where(['scheme_id' => $scheme->id, 'week' => $d['week']])->value('id') : null;
        [$fields, $extra] = $this->content($r);
        $id = DB::table('lesson_notes')->insertGetId($fields + ['unit_id' => $class->unit_id, 'class_id' => $class->id, 'subject' => $d['subject'], 'term_id' => $d['term'], 'week' => $d['week'],
            'scheme_week_id' => $sw, 'teacher' => $me->id, 'author' => auth()->id(), 'extra' => json_encode($extra), 'state' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        Ops::step('lesson-note', $id, null, 'draft');

        return redirect("/lessons?unit=$class->unit_id&note=$id")->with('status', 'Lesson note saved as a draft.');
    }

    private function actSubmit(Request $r)
    {
        $note = DB::table('lesson_notes')->lockForUpdate()->find($r->integer('id'));
        abort_unless($note && $note->author === auth()->id(), 403);
        $this->e->check(in_array($note->state, ['draft', 'returned']), 'This note is already submitted or approved.');
        AcademicCalendar::assertWritable($note->term_id, 'lesson_notes');
        $version = (int) DB::table('lesson_versions')->where('lesson_note_id', $note->id)->max('version') + 1;
        DB::table('lesson_versions')->insert(['lesson_note_id' => $note->id, 'version' => $version, 'content' => json_encode(collect($note)->only(array_merge(array_keys(self::FIELDS), ['extra']))), 'submitted_at' => now()]);
        DB::table('lesson_notes')->where('id', $note->id)->update(['state' => 'submitted', 'version' => $version, 'submitted_at' => now(), 'updated_at' => now()]);
        Ops::step('lesson-note', $note->id, $note->state, 'submitted');

        return back()->with('status', 'Lesson note submitted for review.');
    }

    private function actReview(Request $r)
    {
        \App\Impersonation::guard('lesson.review');
        $d = $r->validate(['id' => 'required|integer', 'decision' => 'required|in:approved,returned', 'comment' => 'nullable|string|max:500|required_if:decision,returned']);
        $note = DB::table('lesson_notes')->lockForUpdate()->find($d['id']);
        abort_unless($note, 404);
        Ops::allow('lesson.review', $note->unit_id);
        abort_if($note->author === auth()->id(), 403, 'A different officer must review the note.');
        abort_unless(Ops::holdsRole(Ops::workflow('lesson-note')?->approval_role, $note->unit_id), 403, 'The configured review role is required.');
        $this->e->check($note->state === 'submitted', 'Only submitted notes can be reviewed.');
        DB::table('lesson_versions')->where(['lesson_note_id' => $note->id, 'version' => $note->version])->update(['outcome' => $d['decision'], 'comment' => $d['comment'] ?? null, 'reviewer' => auth()->id(), 'reviewed_at' => now()]);
        DB::table('lesson_notes')->where('id', $note->id)->update(['state' => $d['decision'], 'reviewer' => auth()->id(), 'reviewed_at' => now(), 'updated_at' => now()]);
        Ops::step('lesson-note', $note->id, 'submitted', $d['decision'], $d['comment'] ?? null);
        Library::send($d['decision'] === 'approved' ? 'lesson.approved' : 'lesson.returned', $note->unit_id, $note->id);

        return back()->with('status', 'Lesson note '.$d['decision'].'.');
    }

    private function actFile(Request $r)
    {
        $note = DB::table('lesson_notes')->lockForUpdate()->find($r->integer('id'));
        abort_unless($note && $note->author === auth()->id() && in_array($note->state, ['draft', 'returned']), 403);
        AcademicCalendar::assertWritable($note->term_id, 'lesson_notes');
        $kb = (int) Scope::resolve($note->unit_id, 'upload_kb')->amount;
        $file = $r->validate(['file' => 'required|file|max:'.min($kb, 8192).'|mimes:'.implode(',', array_keys(self::FILES))])['file'];
        $this->e->check(DB::table('lesson_files')->where('lesson_note_id', $note->id)->count() < 5, 'A note can have at most five attachments.');
        $ext = strtolower($file->getClientOriginalExtension());
        $mime = $file->getMimeType();
        $this->e->check(isset(self::FILES[$ext]) && ($mime === self::FILES[$ext] || ($ext === 'docx' && $mime === 'application/zip')), 'The file content does not match its type.');
        $id = (string) Str::uuid();
        abort_unless(Images::put("lessons/$id", (string) file_get_contents($file->getRealPath())), 500);
        DB::table('lesson_files')->insert(['id' => $id, 'lesson_note_id' => $note->id, 'name' => Str::limit(preg_replace('/[^\w .-]/', '', $file->getClientOriginalName()), 150, ''), 'mime' => self::FILES[$ext],
            'size' => $file->getSize(), 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        Registry::audit('lesson.file', ['note' => $note->id, 'file' => $id]);

        return back()->with('status', 'Attachment added.');
    }

    public function file(string $id)
    {
        $f = DB::table('lesson_files')->find($id);
        abort_unless($f && $this->visible()->where('n.id', $f->lesson_note_id)->exists(), 403);
        Registry::audit('lesson.download', ['file' => $id]);

        return response((string) Images::get("lessons/$id"), 200, ['Content-Type' => $f->mime, 'Content-Disposition' => 'attachment; filename="'.$f->name.'"', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function actDiary(Request $r)
    {
        $d = $r->validate(['class' => 'required|integer', 'subject' => 'required|integer|exists:catalog,id,type,subject', 'day' => 'required|date_format:Y-m-d|before_or_equal:today', 'period' => 'required|string|max:30',
            'delivery' => 'required|string', 'note' => 'nullable|integer', 'progress' => 'nullable|string|max:3000', 'unfinished' => 'nullable|string|max:3000', 'remarks' => 'nullable|string|max:3000']);
        $class = Ops::classAllowed('lesson.write', $d['class']);
        AcademicCalendar::assertDayWritable($d['day'], 'lesson_notes', (int) $class->session);
        $delivery = $this->e->ref('delivery_status', $d['delivery']);
        $note = null;
        if ($d['note'] ?? null) {
            $note = DB::table('lesson_notes')->where(['id' => $d['note'], 'class_id' => $class->id, 'subject' => $d['subject']])->first();
            $this->e->check((bool) $note, 'The lesson note belongs to another class or subject.');
        }
        $term = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $class->session])->where('starts', '<=', $d['day'])->where('ends', '>=', $d['day'])->first();
        $scheme = $term ? Curriculum::effective($class->unit_id, $class->level, $d['subject'], $term->id) : null;
        $week = $note->week ?? ($term ? Curriculum::weekOf($term, $d['day']) : null);
        $sw = $note->scheme_week_id ?? ($scheme && $week ? DB::table('scheme_weeks')->where(['scheme_id' => $scheme->id, 'week' => $week])->value('id') : null);
        $key = ['class_id' => $class->id, 'subject' => $d['subject'], 'day' => $d['day'], 'period' => $d['period']];
        $existing = DB::table('diary_entries')->where($key)->lockForUpdate()->first();
        $this->e->check(! $existing || ($existing->author === auth()->id() && ! $existing->reviewed_at), 'This period is already recorded or has been reviewed.');
        DB::table('diary_entries')->updateOrInsert($key, ['unit_id' => $class->unit_id, 'scheme_week_id' => $sw, 'lesson_note_id' => $note?->id, 'delivery' => $delivery->id, 'progress' => $d['progress'] ?? null,
            'unfinished' => $d['unfinished'] ?? null, 'remarks' => $d['remarks'] ?? null, 'author' => auth()->id(), 'updated_at' => now(), 'created_at' => $existing->created_at ?? now()]);
        Registry::audit('diary.recorded', $key);

        return back()->with('status', 'Diary entry saved.');
    }

    private function actDiaryReview(Request $r)
    {
        \App\Impersonation::guard('diary.review');
        $d = $r->validate(['entry' => 'required|integer', 'comment' => 'required|string|max:1000']);
        $entry = DB::table('diary_entries')->lockForUpdate()->find($d['entry']);
        abort_unless($entry, 404);
        Ops::allow('lesson.review', $entry->unit_id);
        abort_if($entry->author === auth()->id(), 403);
        DB::table('diary_entries')->where('id', $entry->id)->update(['supervisor_comment' => $d['comment'], 'reviewer' => auth()->id(), 'reviewed_at' => now(), 'updated_at' => now()]);
        Ops::step('diary-entry', $entry->id, null, 'reviewed', $d['comment']);

        return back()->with('status', 'Supervisory comment recorded.');
    }

    /**
     * Coverage by school or child unit for a term: planned scheme weeks to date, distinct weeks covered in the diary
     * (delivery statuses that count as covered), and lesson-note submission and approval counts.
     */
    public static function coverage(int $unit, $term): array
    {
        $u = DB::table('units')->find($unit);
        $week = Curriculum::weekOf($term, min($term->ends ?? today()->toDateString(), today()->toDateString()));
        $groups = $u->kind === 'school' ? [$unit => [$unit]] : DB::table('units')->where(['parent_id' => $unit, 'active' => 1])->orderBy('name')->pluck('id')->mapWithKeys(fn ($c) => [$c => Ops::below($c)])->all();
        $rows = [];
        foreach ($groups as $gid => $ids) {
            $schools = DB::table('units')->whereIn('id', $ids)->where('kind', 'school')->pluck('id')->all();
            $planned = 0;
            $pairs = DB::table('class_groups as c')->join('level_subjects as cs', fn ($j) => $j->on('cs.unit_id', 'c.unit_id')->on('cs.level', 'c.level')->where('cs.active', 1))->whereIn('c.unit_id', $schools)->where('c.session', $term->parent_id)->select('c.id', 'c.unit_id', 'c.level', 'cs.subject')->get();
            foreach ($pairs as $p) {
                $scheme = Curriculum::effective($p->unit_id, $p->level, $p->subject, $term->id);
                $planned += $scheme ? DB::table('scheme_weeks')->where('scheme_id', $scheme->id)->where('week', '<=', $week)->count() : 0;
            }
            $covered = DB::table('diary_entries as d')->join('catalog as st', 'st.id', 'd.delivery')->whereIn('d.unit_id', $schools)->where('st.eligible', 1)->whereNotNull('d.scheme_week_id')
                ->whereBetween('d.day', [$term->starts ?? '1900-01-01', $term->ends ?? '2999-12-31'])->distinct()->count(DB::raw('concat(d.class_id,"-",d.scheme_week_id)'));
            $notes = DB::table('lesson_notes')->whereIn('unit_id', $schools)->where('term_id', $term->id)->selectRaw("sum(state in ('submitted','approved','returned')) as submitted, sum(state='approved') as approved, sum(state='submitted') as pending")->first();
            $rows[] = ['label' => DB::table('units')->where('id', $gid)->value('name'), 'planned' => $planned, 'covered' => $covered, 'coverage' => $planned ? round($covered * 100 / $planned, 1) : null,
                'submitted' => (int) $notes->submitted, 'approved' => (int) $notes->approved, 'pending' => (int) $notes->pending];
        }

        return [$rows, $week];
    }

    public function report(Request $r)
    {
        $units = Ops::units('lesson.view')->union(Ops::units('lesson.review'));
        abort_if($units->isEmpty(), 403);
        $d = $r->validate(['unit' => 'nullable|integer', 'term' => 'nullable|integer', 'export' => 'nullable|in:xlsx,pdf']);
        $unit = (int) ($d['unit'] ?? $units->keys()->first());
        abort_unless($units->has($unit), 403);
        $terms = DB::table('catalog')->where(['type' => 'term', 'active' => 1])->whereNotNull('starts')->orderByDesc('starts')->get();
        $term = $terms->firstWhere('id', $d['term'] ?? 0) ?? $terms->first(fn ($t) => $t->starts <= today()->toDateString() && $t->ends >= today()->toDateString()) ?? $terms->first();
        $this->e->check((bool) $term, 'No dated term exists yet.');
        [$rows, $week] = self::coverage($unit, $term);
        if ($d['export'] ?? null) {
            return Ops::export($d['export'], 'Curriculum coverage', ['Unit', 'Planned weeks to date', 'Weeks covered', 'Coverage %', 'Notes submitted', 'Notes approved', 'Awaiting review'], array_map('array_values', $rows),
                'coverage-'.$term->id, ['Term' => $term->name, 'Current week' => $week, 'Unit' => $units[$unit]->name]);
        }

        return view('operations.coverage', compact('units', 'unit', 'terms', 'term', 'rows', 'week'));
    }
}
