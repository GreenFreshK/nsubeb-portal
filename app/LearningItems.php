<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Central lessons and videos: written by subject developers, read and taught by school teachers. What a teacher adds is
 * kept beside the central lesson, never in it. "Taught" is an ordinary diary entry that names the topic and the lesson.
 */
class LearningItems
{
    const VIDEO = ['awaiting' => 'Awaiting upload', 'processing' => 'Being prepared', 'ready' => 'Ready', 'failed' => 'Failed. Upload again'];

    public function __construct(private Education $e) {}

    // ---- Developers -------------------------------------------------------------------------------------------

    public function form(Request $r, string $kind, ?int $id = null)
    {
        $x = $id ? Content::find($kind, $id) : null;
        $x && $this->e->check(Content::editable($x), 'Only a draft or returned item can be changed. Make a new version of a published item.');
        $pairs = Questions::pairs('central', 0);
        abort_unless($pairs, 403, 'You are not a subject developer now. SUBEB headquarters assigns developers.');
        $pair = old('pair', $r->input('pair', $x ? "$x->level-$x->subject" : null));
        isset($pairs[$pair]) || $pair = array_key_first($pairs);
        [$level, $subject] = array_map('intval', explode('-', $pair));
        $term = min(3, max(1, (int) old('term', $r->integer('term') ?: ($x->term ?? 1))));

        return view("content.$kind", compact('x', 'kind', 'pairs', 'pair', 'term') + ['items' => Content::items($level, $subject, $term), 'item' => (int) old('item_id', $r->integer('item') ?: ($x->item_id ?? 0))]);
    }

    public function save(Request $r, string $kind, ?int $id = null)
    {
        $d = $r->validate(['pair' => ['required', 'regex:/^\d+-\d+$/'], 'title' => 'required|string|max:200', 'objectives' => 'nullable|string|max:3000', 'body' => 'nullable|string|max:200000', 'minutes' => 'nullable|integer|between:1,240', 'transcript' => 'nullable|string|max:100000',
            'captions' => 'nullable|file|max:1024', 'files' => 'array|max:5', 'files.*' => 'file|max:8192', 'drop' => 'array|max:10', 'drop.*' => 'uuid']);
        [$level, $subject] = array_map('intval', explode('-', $d['pair']));
        $r->merge(['level' => $level, 'subject' => $subject]);
        Content::mustWrite($subject, $level);
        $place = Content::place($r, true);
        $id = DB::transaction(function () use ($r, $d, $kind, $id, $place) {
            $old = $id ? Content::find($kind, $id, true) : null;
            $set = ['title' => $d['title'], 'objectives' => $d['objectives'] ?? null] + $place;
            if ($kind === 'lesson') {
                $body = RichText::clean($d['body'] ?? '', true);
                if ($p = RichText::mathProblem($body)) {
                    $this->e->check(false, $p);
                }
                foreach (RichText::pictures($body) as $pic) {
                    $f = DB::table('private_files')->where(['id' => $pic, 'purpose' => 'lesson'])->first();
                    $this->e->check($f && mb_strlen((string) $f->alt) >= 3, 'A picture in the lesson is missing or has no description.');
                }
                $files = array_values(array_filter(json_decode($old->files ?? '[]', true) ?: [], fn ($f) => ! in_array($f['id'], $d['drop'] ?? [], true)));
                foreach ($r->file('files', []) as $f) {
                    $files[] = ['id' => PrivateFiles::pdf($f, 'lesson', Content::hq()), 'name' => mb_substr(pathinfo($f->getClientOriginalName(), PATHINFO_FILENAME), 0, 120)];
                }
                $this->e->check(count($files) <= 5, 'A lesson can have at most five PDF files.');
                $words = str_word_count(RichText::plain($body));
                $set += ['body' => $body, 'files' => json_encode($files), 'minutes' => $d['minutes'] ?? max(1, (int) ceil($words / 120))];
            } else {
                $set += ['body' => RichText::clean($d['body'] ?? ''), 'transcript' => trim($d['transcript'] ?? '') ?: null, 'video_state' => $old->video_state ?? 'awaiting'];
                if ($f = $r->file('captions')) {
                    $vtt = str_replace("\r\n", "\n", (string) file_get_contents($f->getRealPath()));
                    $this->e->check(preg_match('/^\x{FEFF}?WEBVTT\b/u', $vtt) && str_contains($vtt, '-->') && mb_check_encoding($vtt, 'UTF-8'), 'The captions must be a WebVTT file (.vtt).');
                    $set['captions'] = PrivateFiles::text($vtt, 'captions', Content::hq(), 'captions.vtt', 'text/vtt');
                    $old?->video_id && Bunny::ready() && Bunny::captions($old->video_id, $vtt);
                }
            }
            if ($old) {
                Content::change($kind, $id, $set);

                return $id;
            }

            return Content::start($kind, $set + ['kind' => $kind]);
        });

        return redirect("/content/$kind/$id")->with('status', 'Saved as a draft.');
    }

    /** A picture for the lesson editor. Answers with its address. */
    public function picture(Request $r)
    {
        abort_unless(Content::assignments()->isNotEmpty(), 403);
        $d = $r->validate(['image' => 'required|file|max:5120', 'alt' => 'required|string|min:3|max:200'], ['alt.*' => 'Describe the picture in words.']);

        return response()->json(['url' => '/learn/file/'.PrivateFiles::image($d['image'], 'lesson', Content::hq(), $d['image']->getClientOriginalName(), $d['alt'], 1400)]);
    }

    /** Starts the upload of a video file straight from the browser to the video storage. */
    public function upload(int $id)
    {
        $this->e->check(Bunny::ready(), 'Video storage is not configured.');
        $x = Content::find('video', $id);
        Content::mustWrite((int) $x->subject, (int) $x->level);
        $this->e->check(Content::editable($x), 'Only a draft or returned video can be uploaded.');
        // A new version starts with the old file; a fresh upload must not replace what learners are watching.
        $shared = $x->video_id && DB::table('learning_items')->where('video_id', $x->video_id)->where('id', '!=', $id)->exists();
        $video = $x->video_id && ! $shared && in_array($x->video_state, ['awaiting', 'failed'], true) ? $x->video_id : Bunny::create("$x->title ($id)");
        DB::table('learning_items')->where('id', $id)->update(['video_id' => $video, 'video_state' => 'awaiting', 'updated_at' => now()]);
        Registry::audit('video.upload', ['item' => $id]);

        return response()->json(Bunny::upload($video));
    }

    public function refresh(int $id)
    {
        $this->e->check(Bunny::ready(), 'Video storage is not configured.');
        $x = Content::find('video', $id);
        $this->e->check((bool) $x->video_id, 'No file has been uploaded yet.');
        [$state, $seconds] = Bunny::look($x->video_id);
        $this->state($x->video_id, $state, $seconds);

        return back()->with('status', self::VIDEO[$state].'.');
    }

    private function state(string $video, string $state, int $seconds = 0): void
    {
        foreach (DB::table('learning_items')->where('video_id', $video)->get() as $x) {
            DB::table('learning_items')->where('id', $x->id)->update(['video_state' => $state] + ($seconds ? ['seconds' => $seconds] : []));
            if ($state === 'ready' && $x->video_state !== 'ready' && $x->captions && Content::editable($x)) {
                try {
                    Bunny::captions($video, PrivateFiles::bytes($x->captions));
                } catch (\Throwable) {
                    // The video itself is ready. The developer can save the captions again.
                }
            }
        }
    }

    /** News from the video storage. Only a message with a true signature is believed, and each one counts once. */
    public function webhook(Request $r)
    {
        abort_unless(Bunny::genuine($r->getContent(), $r->header('X-BunnyStream-Signature'), $r->header('X-BunnyStream-Signature-Version'), $r->header('X-BunnyStream-Signature-Algorithm')), 403);
        $d = json_decode($r->getContent(), true) ?: [];
        abort_unless((string) ($d['VideoLibraryId'] ?? '') === Bunny::set('library') && is_string($d['VideoGuid'] ?? null), 422);
        $x = DB::table('learning_items')->where('video_id', $d['VideoGuid'])->orderByDesc('id')->first();
        $status = (int) ($d['Status'] ?? -1);
        $event = substr((string) ($d['EventId'] ?? hash('sha256', $r->getContent())), 0, 80);
        if (! $x || $status < 0 || ! DB::table('video_events')->insertOrIgnore(['event_id' => $event, 'item_id' => $x->id, 'status' => $status, 'created_at' => now()])) {
            return response()->json(['ok' => true]);
        }
        if ($status === 3) {
            $seconds = 0;
            try {
                [, $seconds] = Bunny::look($d['VideoGuid']);
            } catch (\Throwable) {
                // The length comes with "Check again" if the storage does not answer now.
            }
            $this->state($d['VideoGuid'], 'ready', $seconds);
        } elseif ($status === 5) {
            $this->state($d['VideoGuid'], 'failed');
        } elseif (in_array($status, [0, 1, 2, 4], true) && $x->video_state !== 'ready') {
            $this->state($d['VideoGuid'], 'processing');
        }

        return response()->json(['ok' => true]);
    }

    // ---- Teachers ---------------------------------------------------------------------------------------------

    /** Classes and subjects the signed-in teacher has now: ["class-subject" => [class, subject]]. */
    /** The term a teacher works in: the current term, when it belongs to the class's session. */
    public static function currentTerm(object $class): ?object
    {
        $t = AcademicCalendar::current('term');

        return $t && (int) $t->parent_id === (int) $class->session ? DB::table('catalog as t')->join('catalog as s', 's.id', 't.parent_id')->where('t.id', $t->id)->first(['t.*', 's.name as session_name']) : null;
    }

    public static function taught(): array
    {
        $out = [];
        foreach (Ops::units('lesson.write')->where('kind', 'school') as $u) {
            foreach (Ops::classes('lesson.write', $u->id)->where('current_session', 1) as $c) {
                foreach (Results::mySubjects($c) as $s) {
                    $out["$c->id-$s->id"] = [$c, $s];
                }
            }
        }

        return $out;
    }

    /**
     * For each day of the scheme: the SUBEB lesson it hangs on (or null) and the notes this class has for it. A week is
     * completed only when every day with a SUBEB lesson has a note for the class (owner decision, 26 December 2026).
     */
    public static function dayNotes(object $class, int $subject, $items): array
    {
        $roots = self::published($class, $subject)->where('kind', 'lesson')->whereIn('item_id', collect($items)->pluck('id'))->pluck('root_id', 'item_id');
        $notes = DB::table('item_supplements')->where('class_id', $class->id)->whereNull('removed_at')->whereIn('root_id', $roots->values())->orderBy('id')->get()->groupBy('root_id');
        $out = [];
        foreach ($items as $i) {
            $root = $roots[$i->id] ?? null;
            $out[$i->id] = ['root' => $root, 'notes' => $root ? ($notes[$root] ?? collect()) : collect()];
        }

        return $out;
    }

    private static function published(object $class, int $subject)
    {
        return DB::table('learning_items')->where(['state' => 'published', 'level' => $class->level, 'subject' => $subject, 'curriculum' => Content::curriculum()]);
    }

    public function teach(Request $r)
    {
        $taught = self::taught();
        abort_if(! $taught && ! Ops::can('lesson.write'), 403);
        $pick = $r->input('for');
        abort_if($pick && ! isset($taught[$pick]), 403);
        $pick = $pick ?: array_key_first($taught);
        [$class, $subject] = $pick ? $taught[$pick] : [null, null];
        // Teachers teach only the current term of the current session (owner decision, 26 December 2026).
        $now = $class ? self::currentTerm($class) : null;
        $term = (int) ($now->position ?? 1);
        $topics = $class ? Content::items((int) $class->level, (int) $subject->id, $term) : collect();
        $items = $class ? self::published($class, (int) $subject->id)->where('term', $term)->get(['id', 'root_id', 'kind', 'title', 'item_id'])->groupBy('item_id') : collect();
        $diary = $class ? DB::table('diary_entries as d')->join('catalog as s', 's.id', 'd.delivery')->where('d.class_id', $class->id)->whereIn('d.scheme_item_id', $topics->pluck('id'))->orderBy('d.day')->get(['d.scheme_item_id', 'd.day', 's.name', 's.eligible', 'd.evidence'])->groupBy('scheme_item_id') : collect();

        // The planner (owner request, 26 December 2026): for each day, the teacher's notes and the practice of the class.
        $roots = $items->map(fn ($g) => $g->firstWhere('kind', 'lesson')?->root_id)->filter();
        $notes = $class ? DB::table('item_supplements')->where('class_id', $class->id)->whereNull('removed_at')->whereIn('root_id', $roots->values())->orderBy('id')->get()->groupBy('root_id') : collect();
        $tests = $class ? DB::table('cbt_tests as t')->where(['t.level' => $class->level, 't.subject' => $subject->id, 't.session' => $class->session, 't.term' => $term])->whereNotIn('t.state', ['archived', 'superseded'])
            ->where(fn ($q) => $q->where('t.scope', 'central')->where('t.state', 'published')->orWhere(fn ($w) => $w->where('t.scope', 'school')->whereIn('t.id', DB::table('cbt_targets')->where('class_id', $class->id)->select('test_id'))))
            ->orderBy('t.id')->get(['t.id', 't.title', 't.kind', 't.scope', 't.state', 't.week', 't.day']) : collect();

        return view('learn.teach', compact('now', 'taught', 'pick', 'class', 'subject', 'term', 'topics', 'items', 'diary', 'roots', 'notes', 'tests'));
    }

    /** The teacher's class and the topic, checked. */
    private function topic(int $class, int $item): array
    {
        $i = DB::table('scheme_items')->find($item);
        abort_unless($i, 404);
        $c = Ops::classAllowed('lesson.write', $class);
        abort_unless((int) $c->level === (int) $i->level && Results::mySubjects($c)->contains('id', $i->subject), 403, 'You do not teach this subject in this class.');

        return [$c, $i, self::published($c, (int) $i->subject)->where(['item_id' => $i->id, 'kind' => 'lesson'])->first()];
    }

    public function topicPage(int $class, int $item)
    {
        [$c, $i, $lesson] = $this->topic($class, $item);
        $video = self::published($c, (int) $i->subject)->where(['item_id' => $i->id, 'kind' => 'video'])->first();

        return view('learn.topic', ['shared' => SharedNotes::forTopic($i), 'class' => $c, 'i' => $i, 'lesson' => $lesson, 'video' => $video, 'player' => $video && $video->video_state === 'ready' ? Bunny::embed($video->video_id) : null, 'subject' => DB::table('catalog')->where('id', $i->subject)->value('name'), 'supplements' => $lesson ? self::supplements((int) $lesson->root_id, $class) : collect(),
            'deliveries' => Ui::refs('delivery_status'), 'diary' => DB::table('diary_entries as d')->join('catalog as s', 's.id', 'd.delivery')->join('users as u', 'u.id', 'd.author')->where(['d.class_id' => $class, 'd.scheme_item_id' => $item])->orderByDesc('d.day')->get(['d.*', 's.name as delivery_name', 'u.name as by'])]);
    }

    public static function supplements(int $root, int $class)
    {
        return DB::table('item_supplements as x')->join('users as u', 'u.id', 'x.author')->leftJoin('private_files as f', 'f.id', 'x.file_id')->where(['x.root_id' => $root, 'x.class_id' => $class])->whereNull('x.removed_at')->orderBy('x.id')->get(['x.*', 'u.name as by', 'f.name as file_name']);
    }

    public function act(Request $r, int $class, int $item)
    {
        $action = $r->validate(['action' => 'required|in:supplement,remove,taught,evidence,note'])['action'];
        [$c, $i, $lesson] = $this->topic($class, $item);

        return DB::transaction(fn () => $this->{'do'.ucfirst($action)}($r, $c, $i, $lesson));
    }

    private function doSupplement(Request $r, object $c, object $i, ?object $lesson)
    {
        $this->e->check((bool) $lesson, 'There is no central lesson for this topic yet.');
        AcademicCalendar::assertWritable((int) $c->session, 'lesson_notes');
        $d = $r->validate(['body' => 'nullable|string|max:10000|required_without:file', 'file' => 'nullable|file|max:8192', 'reason' => 'required|string|min:5|max:240'], ['reason.required' => 'Say why your class needs this.', 'body.required_without' => 'Write the note or add a file.']);
        $id = DB::table('item_supplements')->insertGetId(['root_id' => $lesson->root_id, 'unit_id' => $c->unit_id, 'class_id' => $c->id, 'body' => RichText::clean($d['body'] ?? '') ?: null, 'file_id' => $r->file('file') ? PrivateFiles::pdf($r->file('file'), 'supplement', (int) $c->unit_id) : null, 'reason' => $d['reason'], 'author' => auth()->id(), 'created_at' => now()]);
        Registry::audit('lesson.supplement', ['id' => $id, 'lesson' => $lesson->root_id, 'class' => $c->id]);

        return back()->with('status', 'Your note was added for this class. The central lesson is unchanged.');
    }

    private function doRemove(Request $r, object $c, object $i, ?object $lesson)
    {
        $x = DB::table('item_supplements')->where(['class_id' => $c->id, 'author' => auth()->id()])->whereNull('removed_at')->find($r->integer('id'));
        abort_unless($x, 404);
        DB::table('item_supplements')->where('id', $x->id)->update(['removed_at' => now()]);
        Registry::audit('lesson.supplement.removed', ['id' => $x->id]);

        return back()->with('status', 'Your note was taken away.');
    }

    private function doTaught(Request $r, object $c, object $i, ?object $lesson)
    {
        $d = $r->validate(['day' => 'required|date_format:Y-m-d|before_or_equal:today', 'period' => 'required|string|max:30', 'delivery' => 'required|string', 'unfinished' => 'nullable|string|max:3000', 'reason' => 'nullable|string|max:500', 'evidence' => 'nullable|file|max:8192'], ['day.before_or_equal' => 'The day cannot be in the future.']);
        AcademicCalendar::assertDayWritable($d['day'], 'lesson_notes', (int) $c->session);
        $delivery = $this->e->ref('delivery_status', $d['delivery']);
        $this->e->check($delivery->eligible || trim($d['reason'] ?? '') !== '', 'Give the reason the topic was not finished.');
        $key = ['class_id' => $c->id, 'subject' => $i->subject, 'day' => $d['day'], 'period' => $d['period']];
        $old = DB::table('diary_entries')->where($key)->lockForUpdate()->first();
        $this->e->check(! $old || ((int) $old->author === (int) auth()->id() && ! $old->reviewed_at && (! $old->scheme_item_id || (int) $old->scheme_item_id === (int) $i->id)), 'This period already has another diary entry. Choose another period.');
        $evidence = $r->file('evidence') ? PrivateFiles::pdf($r->file('evidence'), 'evidence', (int) $c->unit_id) : ($old->evidence ?? null);
        DB::table('diary_entries')->updateOrInsert($key, ['unit_id' => $c->unit_id, 'scheme_item_id' => $i->id, 'lesson_root' => $lesson?->root_id, 'delivery' => $delivery->id, 'progress' => $old->progress ?? $i->topic.($i->subtopic ? ": $i->subtopic" : ''), 'unfinished' => $d['unfinished'] ?? null, 'remarks' => $d['reason'] ?? null, 'evidence' => $evidence,
            'author' => auth()->id(), 'updated_at' => now(), 'created_at' => $old->created_at ?? now()]);
        Registry::audit('diary.recorded', $key + ['topic' => $i->id, 'evidence' => (bool) $evidence]);

        return back()->with('status', 'Recorded in the diary.');
    }

    private function doEvidence(Request $r, object $c, object $i, ?object $lesson)
    {
        $d = $r->validate(['entry' => 'required|integer', 'evidence' => 'required|file|max:8192']);
        $x = DB::table('diary_entries')->where(['class_id' => $c->id, 'scheme_item_id' => $i->id, 'author' => auth()->id()])->find($d['entry']);
        abort_unless($x, 404);
        AcademicCalendar::assertDayWritable($x->day, 'lesson_notes', (int) $c->session);
        DB::table('diary_entries')->where('id', $x->id)->update(['evidence' => PrivateFiles::pdf($r->file('evidence'), 'evidence', (int) $c->unit_id), 'updated_at' => now()]);
        Registry::audit('diary.evidence', ['entry' => $x->id]);

        return back()->with('status', 'Evidence added.');
    }

    private function doNote(Request $r, object $c, object $i, ?object $lesson)
    {
        $me = Ops::me();
        $this->e->check($me && $me->kind === 'staff', 'Only staff records can author lesson notes.');
        $term = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $c->session, 'position' => $i->term])->first();
        $this->e->check((bool) $term, 'This session does not have that term.');
        AcademicCalendar::assertWritable($term->id, 'lesson_notes');
        $text = fn (?string $h) => trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags(preg_replace('~</(p|li|h\d|tr)>|<br[^>]*>~i', "\n", (string) $h)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $id = DB::table('lesson_notes')->insertGetId(['unit_id' => $c->unit_id, 'class_id' => $c->id, 'subject' => $i->subject, 'term_id' => $term->id, 'week' => $i->week, 'teacher' => $me->id, 'author' => auth()->id(), 'topic' => mb_substr($i->topic.($i->subtopic ? ": $i->subtopic" : ''), 0, 300), 'objectives' => $lesson->objectives ?? $i->objectives,
            'presentation' => mb_substr($text($lesson->body ?? ''), 0, 5000) ?: null, 'lesson_root' => $lesson?->root_id, 'extra' => '{}', 'state' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        Ops::step('lesson-note', $id, null, 'draft');

        return redirect("/lessons?unit=$c->unit_id&note=$id")->with('status', 'A lesson note was started from the central lesson. Change it for your class.');
    }

    // ---- Files ------------------------------------------------------------------------------------------------

    public static function mayFile(object $f): bool
    {
        $mine = LearnerOptions::mine();
        if ($f->purpose === 'supplement') {
            $x = DB::table('item_supplements')->where('file_id', $f->id)->first();

            return $x && ($mine ? ! $x->removed_at && (int) $x->class_id === (int) $mine->class->id : ((int) $x->author === (int) auth()->id() || Ops::can('lesson.write', (int) $x->unit_id) || Ops::can('lesson.view', (int) $x->unit_id)));
        }
        if ($f->purpose === 'evidence') {
            $x = DB::table('diary_entries')->where('evidence', $f->id)->first();

            return ! $mine && $x && ((int) $x->author === (int) auth()->id() || Ops::can('lesson.review', (int) $x->unit_id) || Ops::can('lesson.view', (int) $x->unit_id));
        }
        if ((int) $f->officer === (int) auth()->id()) {
            return true;
        }
        foreach (DB::table('learning_items')->where(fn ($q) => $q->where('body', 'like', "%$f->id%")->orWhere('files', 'like', "%$f->id%")->orWhere('captions', $f->id))->get() as $x) {
            if ($mine ? $x->state === 'published' && (int) $x->level === (int) $mine->class->level && in_array((int) $x->subject, $mine->subjects, true)
                : (Content::reviews() || Content::mayWrite((int) $x->subject, (int) $x->level) || (in_array($x->state, ['published', 'superseded'], true) && (Ops::can('lesson.write') || Ops::can('lesson.view'))))) {
                return true;
            }
        }

        return false;
    }
}
