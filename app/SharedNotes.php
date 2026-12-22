<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Lesson notes that teachers share with the whole state. The writer shares a note the school has approved, the school
 * recommends it, and SUBEB checks and publishes it: three different people. Every teacher can then rate it once and
 * start a note of their own from it. The published note of a topic with the highest score becomes the official one.
 *
 * Score, 0 to 100: the average of the stars, and the use compared with the most used note of the same topic, weighed by
 * the policy shared_note_weight. Ratings and use from the writer's own school are shown, but never counted here.
 */
class SharedNotes
{
    const STATES = ['shared' => ['Waiting for the school', 'info'], 'recommended' => ['Waiting for SUBEB', 'info'], 'published' => ['Published', 'success'], 'returned' => ['Returned to the writer', 'warning'],
        'withdrawn' => ['Taken back by the writer', 'neutral'], 'removed' => ['Removed by SUBEB', 'danger']];

    const SORTS = ['best' => 'Best first', 'used' => 'Most used first', 'new' => 'Newest first', 'plan' => 'By week'];

    public function __construct(private Education $e) {}

    // ---- Who --------------------------------------------------------------------------------------------------

    /** Teachers, school heads, supervisors and the content team. Learners never see teachers' notes. */
    public static function reads(): bool
    {
        return Ops::can('lesson.write') || Ops::can('lesson.review') || Ops::can('lesson.view') || Content::reviews() || Ops::root('content.assign');
    }

    private static function list()
    {
        return DB::table('shared_notes as n')->join('people as p', 'p.id', 'n.teacher')->join('units as u', 'u.id', 'n.unit_id')->leftJoin('units as g', 'g.id', 'u.parent_id')->join('catalog as s', 's.id', 'n.subject')->join('catalog as l', 'l.id', 'n.level')
            ->leftJoinSub(DB::table('shared_note_ratings')->groupBy('shared_id')->selectRaw('shared_id, count(*) ratings, avg(stars) stars'), 'r', 'r.shared_id', 'n.id')
            ->leftJoinSub(DB::table('shared_note_uses')->groupBy('shared_id')->selectRaw('shared_id, count(*) uses'), 'x', 'x.shared_id', 'n.id')
            ->selectRaw("n.*, concat(p.first_name, ' ', p.surname) as writer, u.name as school, g.name as lgea, s.name as subject_name, l.name as level_name, coalesce(r.ratings, 0) ratings, r.stars, coalesce(x.uses, 0) uses");
    }

    /** What waits for this user: notes of their schools to recommend, and for SUBEB the notes to publish. */
    private static function waiting(string $for)
    {
        $q = self::list()->where('n.author', '!=', auth()->id());
        if ($for === 'school') {
            return $q->where('n.state', 'shared')->whereIn('n.unit_id', Ops::units('lesson.review')->keys());
        }

        return Content::reviews() ? $q->where('n.state', 'recommended')->where('n.school_officer', '!=', auth()->id()) : $q->whereRaw('0 = 1');
    }

    /** A published note for every reader; before that, only for the writer and the officers who decide on it. */
    private static function find(int $id): object
    {
        abort_unless(self::reads(), 403);
        $n = self::list()->where('n.id', $id)->first();
        abort_unless($n && ($n->state === 'published' || (int) $n->author === (int) auth()->id() || Content::reviews() || Ops::can('lesson.review', (int) $n->unit_id)), 404);

        return $n;
    }

    // ---- The score and the official note -----------------------------------------------------------------------

    public static function rules(): array
    {
        return collect(['weight', 'ratings', 'uses', 'lead', 'auto'])->mapWithKeys(fn ($k) => [$k => Ops::policy(Content::hq(), "shared_note_$k")])->all();
    }

    /** Published notes of one topic: [id => points, ratings, stars, uses, ready]. Only other schools count. */
    public static function scores(string $spot): array
    {
        $rules = self::rules();
        $ids = DB::table('shared_notes')->where(['spot' => $spot, 'state' => 'published'])->orderBy('id')->pluck('id');
        $rated = DB::table('shared_note_ratings as r')->join('shared_notes as n', 'n.id', 'r.shared_id')->whereIn('n.id', $ids)->whereColumn('r.unit_id', '!=', 'n.unit_id')
            ->groupBy('n.id')->selectRaw('n.id, count(*) n, avg(r.stars) stars')->get()->keyBy('id');
        $used = DB::table('shared_note_uses as x')->join('shared_notes as n', 'n.id', 'x.shared_id')->whereIn('n.id', $ids)->whereColumn('x.unit_id', '!=', 'n.unit_id')
            ->groupBy('n.id')->selectRaw('n.id, count(*) n')->pluck('n', 'id');
        $most = max(1, (int) $used->max());
        $out = [];
        foreach ($ids as $id) {
            $x = ['ratings' => (int) ($rated[$id]->n ?? 0), 'stars' => (float) ($rated[$id]->stars ?? 0), 'uses' => (int) ($used[$id] ?? 0)];
            $out[$id] = $x + ['points' => round($x['stars'] * 20 * $rules['weight'] / 100 + $x['uses'] * (100 - $rules['weight']) / $most, 1), 'ready' => $x['ratings'] >= $rules['ratings'] && $x['uses'] >= $rules['uses']];
        }

        return $out;
    }

    /** The note that leads its topic now, or null when none has enough ratings and use yet. */
    private static function leader(array $scores): ?int
    {
        $ready = array_filter($scores, fn ($x) => $x['ready']);
        uksort($ready, fn ($a, $b) => [$ready[$b]['points'], $ready[$b]['ratings'], $a] <=> [$ready[$a]['points'], $ready[$a]['ratings'], $b]);

        return array_key_first($ready);
    }

    /**
     * Makes the leading note official. An official note keeps its place until another leads it by shared_note_lead
     * points, so the note of a topic does not change with every vote. Called after every rating, use and decision.
     */
    public static function choose(string $spot, ?int $by = null): void
    {
        $now = DB::table('shared_notes')->where('spot', $spot)->lockForUpdate()->get(['id', 'state', 'official'])->firstWhere('official', 1);
        $rules = self::rules();
        $scores = self::scores($spot);
        $held = $now && $now->state === 'published' ? (int) $now->id : null;
        $best = $by ?? ($rules['auto'] ? self::leader($scores) : null);
        if (! $by && $held && ($best === null || $scores[$best]['points'] < $scores[$held]['points'] + $rules['lead'])) {
            $best = $held;
        }
        if ($now && (int) $now->id !== $best) {
            DB::table('shared_notes')->where('id', $now->id)->update(['official' => 0, 'official_at' => null, 'updated_at' => now()]);
            Ops::step('shared-note', $now->id, 'official', $now->state, $best ? 'Another note of this topic is the official one now.' : null);
        }
        if ($best && $best !== $held) {
            $x = $scores[$best];
            DB::table('shared_notes')->where('id', $best)->update(['official' => 1, 'official_at' => now(), 'updated_at' => now()]);
            Ops::step('shared-note', $best, 'published', 'official', "$x[points] points: ".number_format($x['stars'], 1)." stars from $x[ratings] and use by $x[uses] teachers of other schools.");
        }
    }

    /** Official note and number of published notes for one topic of the scheme. Shown to the teacher on the topic page. */
    public static function forTopic(object $item): array
    {
        $q = fn () => self::list()->where(['n.state' => 'published', 'n.level' => $item->level, 'n.subject' => $item->subject, 'n.term' => $item->term, 'n.week' => $item->week])->where(fn ($w) => $w->where('n.item_id', $item->id)->orWhereNull('n.item_id'));

        return [$q()->where('n.official', 1)->orderByRaw('n.item_id is null')->first(), $q()->count()];
    }

    // ---- Pages -------------------------------------------------------------------------------------------------

    public function index(Request $r)
    {
        abort_unless(self::reads(), 403);
        $f = $r->validate(['view' => 'nullable|in:all,official,mine,school,subeb', 'level' => 'nullable|integer', 'subject' => 'nullable|integer', 'term' => 'nullable|integer|between:1,3', 'sort' => 'nullable|in:'.implode(',', array_keys(self::SORTS)), 'q' => 'nullable|string|max:100']);
        $view = $f['view'] ?? 'all';
        $tabs = ['all' => 'All notes', 'official' => 'Official notes'] + (Ops::can('lesson.write') ? ['mine' => 'Shared by me'] : [])
            + (Ops::can('lesson.review') ? ['school' => 'To recommend ('.self::waiting('school')->count().')'] : []) + (Content::reviews() ? ['subeb' => 'To publish ('.self::waiting('subeb')->count().')'] : []);
        abort_unless(isset($tabs[$view]), 403);
        $q = match ($view) {
            'mine' => self::list()->where('n.author', auth()->id()), 'school', 'subeb' => self::waiting($view),
            default => self::list()->where('n.state', 'published')->when($view === 'official', fn ($q) => $q->where('n.official', 1)),
        };
        $have = (clone $q)->get();
        foreach (['level', 'subject', 'term'] as $k) {
            ($f[$k] ?? null) && $q->where("n.$k", $f[$k]);
        }
        if (filled($f['q'] ?? null)) {
            $like = '%'.addcslashes($f['q'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('n.topic', 'like', $like)->orWhere('u.name', 'like', $like)->orWhereRaw("concat(p.first_name, ' ', p.surname) like ?", [$like]));
        }
        $sort = $f['sort'] ?? 'best';
        $q->when($sort === 'best', fn ($q) => $q->orderByDesc('n.official')->orderByRaw('r.stars is null, r.stars desc')->orderByDesc('uses'))->when($sort === 'used', fn ($q) => $q->orderByDesc('uses'))
            ->when($sort === 'plan', fn ($q) => $q->orderBy('l.position')->orderBy('s.name')->orderBy('n.term')->orderBy('n.week'))->orderByDesc('n.id');
        $names = fn ($type, $ids) => DB::table('catalog')->where('type', $type)->whereIn('id', $ids)->orderBy('position')->orderBy('name')->pluck('name', 'id')->all();

        return view('shared.index', ['rows' => $q->simplePaginate(24)->withQueryString(), 'tabs' => $tabs, 'view' => $view, 'f' => $f, 'sort' => $sort, 'levels' => $names('level', $have->pluck('level')->unique()), 'subjects' => $names('subject', $have->pluck('subject')->unique()),
            'mayShare' => Ops::can('lesson.write'), 'rules' => self::rules()]);
    }

    public function show(int $id)
    {
        $n = self::find($id);
        $me = (int) auth()->id();
        $mine = (int) $n->author === $me;
        $rules = self::rules();
        $scores = $n->state === 'published' ? self::scores($n->spot) : [];
        $school = Ops::can('lesson.review', (int) $n->unit_id);
        $classes = [];
        if ($n->state === 'published') {
            foreach (Ops::units('lesson.write')->where('kind', 'school') as $u) {
                foreach (Ops::classes('lesson.write', $u->id)->where('current_session', 1)->where('level', $n->level) as $c) {
                    if (Results::mySubjects($c)->contains('id', $n->subject)) {
                        $classes[$c->id] = "$c->name, $u->name";
                    }
                }
            }
        }
        $may = ['recommend' => $n->state === 'shared' && ! $mine && $school, 'publish' => $n->state === 'recommended' && ! $mine && Content::reviews() && (int) $n->school_officer !== $me, 'remove' => $n->state === 'published' && Content::reviews(),
            'official' => $n->state === 'published' && ! $n->official && ! $mine && Content::reviews() && ! $rules['auto'], 'edit' => $mine && $n->state === 'returned', 'withdraw' => $mine && in_array($n->state, ['shared', 'recommended', 'returned', 'published'], true)];

        return view('shared.show', ['n' => $n, 'mine' => $mine, 'may' => $may, 'rules' => $rules, 'classes' => $classes, 'content' => json_decode($n->content, true), 'files' => json_decode($n->files, true), 'extras' => Lessons::extraFields()->pluck('name', 'code'),
            'score' => $scores[$n->id] ?? null, 'leads' => self::leader($scores) === (int) $n->id, 'others' => max(0, count($scores) - 1), 'mayRate' => ! $mine && Ops::can('lesson.write'),
            'ratings' => DB::table('shared_note_ratings as r')->join('users as u', 'u.id', 'r.user_id')->leftJoin('units as s', 's.id', 'r.unit_id')->where('r.shared_id', $id)->orderByDesc('r.updated_at')->limit(30)->get(['r.*', 'u.name as by', 's.name as school']),
            'own' => DB::table('shared_note_ratings')->where(['shared_id' => $id, 'user_id' => $me])->first(), 'steps' => $mine || $school || Content::reviews() ? Ops::steps('shared-note', $id) : collect()]);
    }

    public function edit(int $id)
    {
        $n = self::find($id);
        abort_unless((int) $n->author === (int) auth()->id() && $n->state === 'returned', 403);

        return view('shared.edit', ['n' => $n, 'content' => json_decode($n->content, true), 'why' => Ops::steps('shared-note', $id)->where('to_stage', 'returned')->last()]);
    }

    /** A file of the note, for everyone who may read the note. */
    public function file(int $id, string $file)
    {
        $n = self::find($id);
        abort_unless(in_array($file, array_column(json_decode($n->files, true), 'id'), true), 404);
        $f = DB::table('lesson_files')->find($file);
        abort_unless($f && Storage::disk('local')->exists("lessons/$file"), 404);
        Registry::audit('lesson.download', ['file' => $file, 'shared' => $id]);

        return response(Storage::disk('local')->get("lessons/$file"), 200, ['Content-Type' => $f->mime, 'Content-Disposition' => 'attachment; filename="'.$f->name.'"', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ---- Changes -----------------------------------------------------------------------------------------------

    /** Topics of the scheme a lesson note can stand for: those of its class level, subject, term and week. */
    public static function topics(object $note)
    {
        $level = (int) DB::table('class_groups')->where('id', $note->class_id)->value('level');
        $term = (int) DB::table('catalog')->where('id', $note->term_id)->value('position');

        return Content::items($level, (int) $note->subject, $term)->where('week', $note->week)->values();
    }

    /** Why the writer cannot share a note, or null. */
    public static function refusal(object $note): ?string
    {
        return match (true) {
            $note->state !== 'approved' => 'Your school must approve the lesson note before you share it.',
            $note->shared_id !== null => 'You started this note from one that another teacher shared, so it cannot be shared again. Share notes you wrote yourself.',
            DB::table('shared_notes')->where('lesson_note_id', $note->id)->exists() => 'You have shared this note already.',
            default => null,
        };
    }

    public function share(Request $r)
    {
        Impersonation::guard('lesson.share');
        $d = $r->validate(['note' => 'required|integer', 'item_id' => 'nullable|integer', 'agree' => 'accepted'], ['agree.accepted' => 'Confirm that the note is your own work and has no learner names in it.']);

        return DB::transaction(function () use ($d) {
            $note = DB::table('lesson_notes')->lockForUpdate()->find($d['note']);
            abort_unless($note && (int) $note->author === (int) auth()->id(), 403);
            Ops::allow('lesson.write', (int) $note->unit_id);
            $why = self::refusal($note);
            $this->e->check(! $why, (string) $why);
            $level = (int) DB::table('class_groups')->where('id', $note->class_id)->value('level');
            $term = (int) DB::table('catalog')->where('id', $note->term_id)->value('position');
            $items = self::topics($note);
            $item = $items->firstWhere('id', $d['item_id'] ?? 0);
            $this->e->check($items->isEmpty() || $item, 'Choose the topic of the scheme this note is for.');
            $id = DB::table('shared_notes')->insertGetId(['lesson_note_id' => $note->id, 'unit_id' => $note->unit_id, 'level' => $level, 'subject' => $note->subject, 'term' => $term, 'week' => $note->week, 'item_id' => $item?->id,
                'spot' => "$level-$note->subject-$term-$note->week-".($item->id ?? 0), 'topic' => mb_substr($note->topic, 0, 300), 'content' => json_encode(collect($note)->only(array_keys(Lessons::FIELDS))->all() + ['extra' => json_decode($note->extra ?? '{}', true)]),
                'files' => DB::table('lesson_files')->where('lesson_note_id', $note->id)->orderBy('created_at')->get(['id', 'name', 'size'])->toJson(), 'teacher' => $note->teacher, 'author' => $note->author, 'state' => 'shared', 'created_at' => now(), 'updated_at' => now()]);
            Ops::step('shared-note', $id, null, 'shared');

            return redirect("/shared-notes/$id")->with('status', 'Thank you for sharing. Your school recommends it first, then SUBEB checks it.');
        });
    }

    public function act(Request $r, int $id)
    {
        $action = $r->validate(['action' => 'required|in:recommend,publish,return,remove,withdraw,official,save,rate,use'])['action'];

        return DB::transaction(function () use ($r, $id, $action) {
            DB::table('shared_notes')->where('id', $id)->lockForUpdate()->first();

            return $this->{'do'.ucfirst($action)}($r, self::find($id));
        });
    }

    private function move(object $n, string $to, array $set = [], ?string $comment = null, $snapshot = null): void
    {
        DB::table('shared_notes')->where('id', $n->id)->update($set + ['state' => $to, 'updated_at' => now()]);
        Ops::step('shared-note', $n->id, $n->state, $to, $comment, $snapshot);
        if ($n->state === 'published' || $to === 'published') {
            self::choose($n->spot);
        }
    }

    private static function why(Request $r): string
    {
        return $r->validate(['comment' => 'required|string|min:5|max:500'], ['comment.required' => 'Say what is wrong, so that the teacher can learn from it.'])['comment'];
    }

    private function doRecommend(Request $r, object $n)
    {
        Impersonation::guard('lesson.recommend');
        Ops::allow('lesson.review', (int) $n->unit_id);
        abort_if((int) $n->author === (int) auth()->id(), 403, 'Another officer must recommend your note.');
        $this->e->check($n->state === 'shared', 'This note is not waiting for the school.');
        $this->move($n, 'recommended', ['school_officer' => auth()->id(), 'school_at' => now()]);

        return redirect('/shared-notes?view=school')->with('status', 'Recommended. SUBEB checks it next.');
    }

    private function doPublish(Request $r, object $n)
    {
        Impersonation::guard('content.publish');
        abort_unless(Content::reviews(), 403);
        abort_if(in_array((int) auth()->id(), [(int) $n->author, (int) $n->school_officer], true), 403, 'Another officer must publish this note. The writer and the person who recommended it cannot.');
        $this->e->check($n->state === 'recommended', 'Only a note the school has recommended can be published.');
        $this->move($n, 'published', ['publisher' => auth()->id(), 'published_at' => now()]);

        return redirect('/shared-notes?view=subeb')->with('status', 'Published. Every teacher in the state can use it now.');
    }

    private function doReturn(Request $r, object $n)
    {
        Impersonation::guard('content.return');
        $this->e->check(in_array($n->state, ['shared', 'recommended'], true), 'This note is not waiting for a decision.');
        abort_if((int) $n->author === (int) auth()->id(), 403);
        $view = $n->state === 'shared' ? 'school' : 'subeb';
        $view === 'school' ? Ops::allow('lesson.review', (int) $n->unit_id) : abort_unless(Content::reviews(), 403);
        $this->move($n, 'returned', ['school_officer' => null, 'school_at' => null], self::why($r));

        return redirect("/shared-notes?view=$view")->with('status', 'Returned to the writer with your comment.');
    }

    private function doRemove(Request $r, object $n)
    {
        Impersonation::guard('content.archive');
        abort_unless(Content::reviews(), 403);
        $this->e->check($n->state === 'published', 'Only a published note can be removed.');
        $this->move($n, 'removed', [], self::why($r));

        return redirect('/shared-notes')->with('status', 'Removed. Teachers can no longer open it. Notes they started from it stay theirs.');
    }

    private function doWithdraw(Request $r, object $n)
    {
        Impersonation::guard('lesson.share');
        abort_unless((int) $n->author === (int) auth()->id(), 403);
        $this->e->check(in_array($n->state, ['shared', 'recommended', 'returned', 'published'], true), 'This note is not shared now.');
        $this->move($n, 'withdrawn');

        return redirect('/shared-notes?view=mine')->with('status', 'You took the note back. Other teachers can no longer open it.');
    }

    private function doOfficial(Request $r, object $n)
    {
        Impersonation::guard('content.publish');
        abort_unless(Content::reviews(), 403);
        abort_if((int) $n->author === (int) auth()->id(), 403, 'Another officer must choose your note.');
        $this->e->check($n->state === 'published', 'Only a published note can be official.');
        $this->e->check(! self::rules()['auto'], 'The portal chooses the official note by its score. Headquarters can change this in the settings.');
        self::choose($n->spot, (int) $n->id);

        return back()->with('status', 'This is now the official note of the topic.');
    }

    /** The writer corrects a returned copy and sends it again. The approved note of the school stays as it was. */
    private function doSave(Request $r, object $n)
    {
        Impersonation::guard('lesson.share');
        abort_unless((int) $n->author === (int) auth()->id() && $n->state === 'returned', 403);
        $d = $r->validate(['topic' => 'required|string|max:300'] + array_fill_keys(array_keys(Lessons::FIELDS), 'nullable|string|max:5000'));
        $old = json_decode($n->content, true);
        $this->move($n, 'shared', ['topic' => $d['topic'], 'content' => json_encode($d + ['extra' => $old['extra'] ?? []])], null, $old);

        return redirect("/shared-notes/$n->id")->with('status', 'Sent again. Your school looks at it first.');
    }

    private function doRate(Request $r, object $n)
    {
        Impersonation::guard('lesson.rate');
        $d = $r->validate(['stars' => 'required|integer|between:1,5', 'words' => 'nullable|string|max:300'], ['stars.required' => 'Choose the stars.']);
        abort_unless(Ops::can('lesson.write'), 403);
        abort_if((int) $n->author === (int) auth()->id(), 403, 'You cannot rate your own note.');
        $this->e->check($n->state === 'published', 'Only a published note can be rated.');
        // The school a person votes from is their own posting. Without one the vote is kept but does not count.
        $me = Ops::me();
        $school = $me ? DB::table('postings')->where(['person_id' => $me->id, 'current' => 1])->value('unit_id') : null;
        $key = ['shared_id' => $n->id, 'user_id' => auth()->id()];
        $old = DB::table('shared_note_ratings')->where($key)->first();
        DB::table('shared_note_ratings')->updateOrInsert($key, ['unit_id' => $school, 'stars' => $d['stars'], 'words' => $d['words'] ?? null, 'updated_at' => now(), 'created_at' => $old->created_at ?? now()]);
        Registry::audit('shared-note.rated', ['id' => $n->id, 'before' => $old?->stars, 'stars' => (int) $d['stars']]);
        self::choose($n->spot);

        return redirect("/shared-notes/$n->id")->with('status', $old ? 'Your rating was changed.' : 'Thank you. Your rating was saved.');
    }

    /** Starts the teacher's own draft from the note. It counts as used once for each teacher. */
    private function doUse(Request $r, object $n)
    {
        $this->e->check($n->state === 'published', 'Only a published note can be used.');
        $d = $r->validate(['class' => 'required|integer', 'week' => 'nullable|integer|between:1,20']);
        $c = Ops::classAllowed('lesson.write', $d['class']);
        abort_unless((int) $c->level === (int) $n->level && Results::mySubjects($c)->contains('id', $n->subject), 403, 'You do not teach this subject in this class.');
        $me = Ops::me();
        $this->e->check($me && $me->kind === 'staff', 'Only staff records can author lesson notes.');
        $term = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $c->session, 'position' => $n->term])->first();
        $this->e->check((bool) $term, 'This session does not have that term.');
        AcademicCalendar::assertWritable($term->id, 'lesson_notes');
        $id = DB::table('lesson_notes')->insertGetId(collect(json_decode($n->content, true))->only(array_keys(Lessons::FIELDS))->all() + ['unit_id' => $c->unit_id, 'class_id' => $c->id, 'subject' => $n->subject, 'term_id' => $term->id, 'week' => $d['week'] ?? $n->week,
            'teacher' => $me->id, 'author' => auth()->id(), 'shared_id' => $n->id, 'extra' => '{}', 'state' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        Ops::step('lesson-note', $id, null, 'draft', "Started from shared note $n->id");
        if ((int) $n->author !== (int) auth()->id()) {
            DB::table('shared_note_uses')->insertOrIgnore(['shared_id' => $n->id, 'user_id' => auth()->id(), 'unit_id' => $c->unit_id, 'lesson_note_id' => $id, 'created_at' => now()]);
            self::choose($n->spot);
        }

        return redirect("/lessons?unit=$c->unit_id&note=$id")->with('status', "A lesson note was started from the note of $n->writer. Change it for your class.");
    }
}
