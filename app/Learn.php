<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * My Learning: what a learner sees of lessons, videos, practice and tests. Everything starts from the class the learner
 * is in now and the subjects they take (App\LearnerOptions), so another class or subject is never listed and never
 * opens by its address.
 */
class Learn
{
    public function __construct(private Education $e) {}

    private static function mine(): object
    {
        $me = Ops::me();
        abort_unless($me && $me->kind === 'learner', 403);
        $mine = LearnerOptions::mine();
        if (! $mine) {
            abort_unless(request()->isMethod('get') && ! request()->expectsJson(), 403, 'You are not in a class now. Ask your school.');
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->view('learn.none'));
        }
        Ops::allow('cbt.take', (int) $mine->class->unit_id);

        return $mine;
    }

    /** The term to show first: the current one of the learner's session, or its first. */
    private static function term(object $mine): ?object
    {
        $t = AcademicCalendar::current('term');

        return $t && (int) $t->parent_id === (int) $mine->class->session ? $t : DB::table('catalog')->where(['type' => 'term', 'parent_id' => $mine->class->session])->orderBy('position')->first();
    }

    private static function subjects(object $mine)
    {
        return DB::table('catalog')->whereIn('id', $mine->subjects)->orderBy('position')->orderBy('name')->get();
    }

    /** Published lessons and videos for this learner, up to the term the school is in. */
    private static function items(object $mine)
    {
        return DB::table('learning_items as x')->where(['x.state' => 'published', 'x.level' => $mine->class->level, 'x.curriculum' => Content::curriculum()])->whereIn('x.subject', $mine->subjects ?: [0])->where('x.term', '<=', self::term($mine)->position ?? 3);
    }

    private static function practices(object $mine)
    {
        return Cbt::visible($mine)->where(['t.kind' => 'practice', 't.state' => 'published'])->join('catalog as c', 'c.id', 't.term_id')->where(fn ($q) => $q->whereNull('c.status')->orWhere('c.status', '!=', 'planned'));
    }

    /** Is this picture in a practice test the learner may take now? */
    public static function practiceShows(object $mine, string $picture): bool
    {
        return self::practices($mine)->where('t.questions', 'like', "%$picture%")->exists();
    }

    // ---- Today ------------------------------------------------------------------------------------------------

    /**
     * The scheme day of a date: ['week', 'day', 'school' => a school day]. Day 1 is Monday. Outside the term, and on days
     * the school is closed, 'school' is false and the learner is offered the next unfinished topic instead.
     */
    public static function schemeDay(?object $term, int $unit, string $date): array
    {
        if (! $term?->starts || $date < $term->starts || $date > $term->ends) {
            return ['week' => null, 'day' => null, 'school' => false];
        }
        // Weeks run Monday to Friday, whatever day the term began.
        $monday = \Carbon\Carbon::parse($term->starts)->startOfWeek();
        $on = \Carbon\Carbon::parse($date);

        return ['week' => intdiv((int) $monday->diffInDays($on), 7) + 1, 'day' => $on->dayOfWeekIso, 'school' => in_array($date, array_map(fn ($d) => substr((string) $d, 0, 10), Attendance::workingDays($unit, $date, $date, true)), true)];
    }

    public function home()
    {
        $mine = self::mine();
        Attempts::expire(null, (int) $mine->person->id);
        $term = self::term($mine);
        $at = self::schemeDay($term, (int) $mine->class->unit_id, Progress::day());
        $done = DB::table('learning_progress')->where('person_id', $mine->person->id)->whereNotNull('completed_at')->pluck('root_id')->all();
        $scheme = DB::table('scheme_items')->where(['curriculum' => Content::curriculum(), 'level' => $mine->class->level, 'active' => 1])->whereIn('subject', $mine->subjects ?: [0])->where('term', '<=', $term->position ?? 3)
            ->orderBy('term')->orderBy('week')->orderBy('day')->orderBy('position')->get()->groupBy('subject');
        $items = self::items($mine)->get(['x.id', 'x.root_id', 'x.kind', 'x.title', 'x.item_id', 'x.minutes', 'x.seconds'])->groupBy('item_id');
        $practice = self::practices($mine)->get(['t.id', 't.title', 't.subject', 't.term', 't.week'])->groupBy('subject');
        $cards = [];
        foreach (self::subjects($mine) as $s) {
            $topics = $scheme[$s->id] ?? collect();
            $now = $at['school'] ? $topics->first(fn ($i) => (int) $i->term === (int) $term->position && (int) $i->week === $at['week'] && (int) $i->day === $at['day']) : null;
            $today = (bool) $now;
            $now ??= $topics->first(fn ($i) => ($items[$i->id] ?? collect())->contains(fn ($x) => ! in_array($x->root_id, $done)));
            $tests = $practice[$s->id] ?? collect();
            if (! $now && $tests->isEmpty()) {
                continue;
            }
            $have = $now ? ($items[$now->id] ?? collect()) : collect();
            $cards[] = (object) ['subject' => $s->name, 'id' => $s->id, 'topic' => $now, 'today' => $today, 'lesson' => $have->firstWhere('kind', 'lesson'), 'video' => $have->firstWhere('kind', 'video'), 'done' => $done,
                'practice' => ($now ? $tests->first(fn ($t) => (int) $t->term === (int) $now->term && (int) $t->week === (int) $now->week) : null) ?? ($now ? $tests->firstWhere('term', $now->term) : null) ?? $tests->first()];
        }
        $tests = Cbt::visible($mine)->where(['t.kind' => 'assessed', 't.state' => 'published'])->where('t.closes_at', '>', now())->join('catalog as s', 's.id', 't.subject')->orderBy('t.closes_at')->limit(5)->get(['t.*', 's.name as subject_name'])
            ->reject(fn ($t) => DB::table('cbt_attempts')->where(['test_id' => $t->id, 'person_id' => $mine->person->id])->whereNotNull('submitted_at')->count() >= max(1, $t->attempts));

        $all = self::items($mine)->get(['x.id', 'x.root_id', 'x.kind', 'x.title', 'x.subject', 'x.term', 'x.week', 'x.day', 'x.files']);
        $courses = self::courses($mine, $all, DB::table('learning_progress')->where('person_id', $mine->person->id)->get()->keyBy('root_id'));

        return view('learn.home', ['courses' => $courses, 'books' => Ops::can('library.read') ? ELibrary::shelf((int) $mine->class->level)->where(fn ($q) => $q->where('i.level', $mine->class->level)->orWhereNull('i.level'))->limit(4)->get() : collect(), 'mine' => $mine, 'cards' => $cards, 'tests' => $tests, 'at' => $at, 'term' => $term, 'streak' => Progress::streak((int) $mine->person->id), 'open' => DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->where('a.person_id', $mine->person->id)->whereNull('a.submitted_at')->get(['a.id', 't.title'])]);
    }

    // ---- Practice and tests -----------------------------------------------------------------------------------

    /** Attempts of the learner for a list of tests: [test => [used, best percent, open attempt]]. */
    private static function record(object $mine, $tests): array
    {
        $out = [];
        foreach (DB::table('cbt_attempts')->where('person_id', $mine->person->id)->whereIn('test_id', $tests->pluck('id'))->orderBy('attempt')->get()->groupBy('test_id') as $t => $all) {
            $done = $all->whereNotNull('submitted_at');
            $out[$t] = ['used' => $all->count(), 'best' => $done->isEmpty() ? null : $done->max(fn ($a) => $a->maximum > 0 ? round($a->score * 100 / $a->maximum) : 0), 'open' => $all->firstWhere('submitted_at', null)?->id, 'last' => $done->last()?->id];
        }

        return $out;
    }

    public function practice()
    {
        $mine = self::mine();
        Attempts::expire(null, (int) $mine->person->id);
        $tests = self::practices($mine)->join('catalog as s', 's.id', 't.subject')->orderBy('s.position')->orderBy('s.name')->orderByDesc('t.term')->orderBy('t.week')->orderBy('t.title')->get(['t.*', 's.name as subject_name', 'c.name as term_name']);

        return view('learn.practice', ['tests' => $tests, 'record' => self::record($mine, $tests), 'used' => fn ($t, $n) => Attempts::blocked($t, (int) $mine->person->id, $n)]);
    }

    public function tests(Request $r)
    {
        $mine = self::mine();
        Attempts::expire(null, (int) $mine->person->id);
        $tests = Cbt::visible($mine)->where('t.kind', 'assessed')->join('catalog as s', 's.id', 't.subject')->orderBy('t.closes_at')->get(['t.*', 's.name as subject_name']);
        $record = self::record($mine, $tests);
        $groups = ['open' => [], 'soon' => [], 'done' => [], 'missed' => []];
        foreach ($tests as $t) {
            $x = $record[$t->id] ?? null;
            $over = $t->state === 'closed' || now()->greaterThanOrEqualTo($t->closes_at);
            $left = ($x['used'] ?? 0) < max(1, $t->attempts) || ($x['open'] ?? null);
            $key = ($x['open'] ?? null) ? 'open' : ($over || ! $left ? ($x ? 'done' : 'missed') : (now()->lessThan($t->opens_at) ? 'soon' : 'open'));
            $groups[$key][] = $t;
        }

        return view('learn.tests', ['groups' => $groups, 'record' => $record]);
    }

    // ---- Lessons and videos -----------------------------------------------------------------------------------

    public function lessons(Request $r)
    {
        $mine = self::mine();
        $d = $r->validate(['subject' => 'nullable|integer', 'term' => 'nullable|integer|between:1,3', 'saved' => 'nullable|boolean']);
        $subjects = self::subjects($mine);
        $all = self::items($mine)->get(['x.id', 'x.root_id', 'x.kind', 'x.title', 'x.subject', 'x.term', 'x.week', 'x.day', 'x.item_id', 'x.topic', 'x.minutes', 'x.seconds', 'x.files']);
        $state = DB::table('learning_progress')->where('person_id', $mine->person->id)->get()->keyBy('root_id');
        if (! $r->boolean('saved') && ! $r->has('subject')) {
            return view('learn.courses', ['courses' => self::courses($mine, $all, $state)]);
        }
        $share = $all->groupBy('subject')->map(fn ($g) => [$g->filter(fn ($x) => $state[$x->root_id]->completed_at ?? null)->count(), $g->count()]);
        $subject = (int) ($d['subject'] ?? 0);
        abort_if($subject && ! in_array($subject, $mine->subjects, true), 404);
        $subject = $subject ?: (int) ($subjects->first(fn ($s) => isset($share[$s->id]))->id ?? 0);
        $terms = $all->where('subject', $subject)->pluck('term')->unique()->sort()->values();
        $term = (int) ($d['term'] ?? $terms->last() ?? 1);
        $saved = $r->boolean('saved');
        $rows = $saved ? $all->filter(fn ($x) => $state[$x->root_id]->bookmarked ?? false) : $all->where('subject', $subject)->where('term', $term);
        $topics = DB::table('scheme_items')->whereIn('id', $rows->pluck('item_id'))->get()->keyBy('id');

        return view('learn.lessons', compact('subjects', 'share', 'subject', 'term', 'terms', 'rows', 'topics', 'state', 'saved'));
    }

    // ---- Courses: one subject and term, week by week (owner request, 22 December 2026) ---------------------------

    /**
     * One card for each subject of the learner's class (owner request, 26 December 2026): the term the school is in, or
     * the latest term before it that has work, with what the subject holds and where to go on. A subject without work yet
     * still has its card, so the learner sees all their subjects.
     */
    private static function courses(object $mine, $all, $state): array
    {
        $now = (int) (self::term($mine)->position ?? 1);
        $tests = self::practices($mine)->get(['t.id', 't.subject', 't.term'])->groupBy(fn ($t) => "$t->subject-$t->term");
        $notes = DB::table('item_supplements')->where('class_id', $mine->class->id)->whereNull('removed_at')->pluck('root_id')->countBy();
        $out = [];
        foreach (self::subjects($mine) as $s) {
            $terms = $all->where('subject', $s->id)->pluck('term')->unique()->sort()->values();
            $term = $terms->contains($now) ? $now : ($terms->filter(fn ($x) => $x < $now)->last() ?? $terms->first());
            $list = $term ? $all->where('subject', $s->id)->where('term', $term)->sortBy([['week', 'asc'], ['day', 'asc']]) : collect();
            $videos = $list->where('kind', 'video');
            $next = $videos->first(fn ($x) => ! ($state[$x->root_id]->completed_at ?? null)) ?? $list->first(fn ($x) => ! ($state[$x->root_id]->completed_at ?? null));
            $out[] = (object) ['subject' => $s, 'term' => (int) $term, 'terms' => $terms->all(), 'videos' => $videos->count(), 'lessons' => $list->where('kind', 'lesson')->count(),
                'pdfs' => $list->sum(fn ($x) => count(json_decode($x->files ?? '[]', true) ?: [])), 'notes' => $list->sum(fn ($x) => $notes[$x->root_id] ?? 0), 'practice' => count($tests["$s->id-$term"] ?? []),
                'weeks' => $list->pluck('week')->unique()->count(), 'done' => $list->filter(fn ($x) => $state[$x->root_id]->completed_at ?? null)->count(), 'total' => $list->count(),
                'started' => $list->contains(fn ($x) => isset($state[$x->root_id])), 'next' => $next];
        }

        return $out;
    }

    /**
     * The course player: the week-by-week list of a subject and term beside the item being watched or read. A week holds
     * its videos and lessons in the order of the scheme (a video before the reading of the same day), the lesson plans
     * the class teacher added, and the practice of that week. After a video the next item follows by itself.
     */
    public function course(Request $r, int $subject, int $term)
    {
        $mine = self::mine();
        abort_unless(in_array($subject, $mine->subjects, true) && $term >= 1 && $term <= 3, 404);
        $all = self::items($mine)->where(['x.subject' => $subject, 'x.term' => $term])->orderBy('x.week')->orderBy('x.day')->orderByRaw("x.kind = 'video' desc")->orderBy('x.id')
            ->get(['x.id', 'x.root_id', 'x.kind', 'x.title', 'x.week', 'x.day', 'x.item_id', 'x.minutes', 'x.seconds', 'x.files']);
        abort_if($all->isEmpty(), 404);
        $state = DB::table('learning_progress')->where('person_id', $mine->person->id)->whereIn('root_id', $all->pluck('root_id'))->get()->keyBy('root_id');
        $key = fn ($x) => "$x->kind-$x->root_id";
        // Videos play one after another; lessons to read and their PDFs are a list of their own (owner request, C56).
        $videos = $all->where('kind', 'video')->values();
        $readings = $all->where('kind', 'lesson')->values();
        $open = fn ($list) => $list->first(fn ($x) => ! ($state[$x->root_id]->completed_at ?? null));
        // What the class teacher wrote for the lessons, in the order of the lessons (week, then day): a list of its own too.
        $notes = DB::table('item_supplements as s')->join('users as u', 'u.id', 's.author')->leftJoin('private_files as f', 'f.id', 's.file_id')->where('s.class_id', $mine->class->id)->whereNull('s.removed_at')
            ->whereIn('s.root_id', $readings->pluck('root_id'))->orderBy('s.id')->get(['s.id', 's.root_id', 's.body', 's.file_id', 's.created_at', 'u.name as by', 'f.name as file_name'])
            ->map(function ($n) use ($readings) {
                $l = $readings->firstWhere('root_id', $n->root_id);

                return (object) ((array) $n + ['kind' => 'note', 'root' => $l, 'week' => (int) $l->week, 'day' => (int) $l->day, 'title' => $l->title]);
            })->sortBy([['week', 'asc'], ['day', 'asc'], ['id', 'asc']])->values();
        $note = str_starts_with((string) $r->query('item'), 'note-') ? $notes->firstWhere('id', (int) substr((string) $r->query('item'), 5)) : null;
        abort_if(str_starts_with((string) $r->query('item'), 'note-') && ! $note, 404);
        $pick = $note ? $note->root : ($all->first(fn ($x) => $key($x) === $r->query('item')) ?? $open($videos) ?? $open($readings) ?? $videos->first() ?? $readings->first());
        $list = $note ? $notes : ($pick->kind === 'video' ? $videos : $readings);
        $at = $note ? $notes->search(fn ($n) => $n->id === $note->id) : $list->search(fn ($x) => $key($x) === $key($pick));
        $x = self::item($mine, $pick->kind, (int) $pick->root_id);
        $p = Impersonation::active() || Offline::saving() ? ($state[$x->root_id] ?? (object) ['completed_at' => null, 'bookmarked' => 0, 'percent' => 0]) : self::touch($mine, $x);
        $state[$x->root_id] = $p;

        // What each lesson brings: its own PDFs and the lesson plans of the class teacher.
        $plans = DB::table('item_supplements as s')->join('users as u', 'u.id', 's.author')->leftJoin('private_files as f', 'f.id', 's.file_id')->where('s.class_id', $mine->class->id)->whereNull('s.removed_at')
            ->whereIn('s.root_id', $all->where('kind', 'lesson')->pluck('root_id'))->orderBy('s.id')->get(['s.*', 'u.name as by', 'f.name as file_name'])->groupBy('root_id');
        $tests = self::practices($mine)->where('t.subject', $subject)->where('t.term', $term)->orderBy('t.week')->orderBy('t.day')->orderBy('t.id')->get(['t.id', 't.title', 't.week', 't.day', 't.minutes', 't.pick', 't.draw']);
        $week = fn ($list) => $list->sortBy('week')->groupBy('week')->map(fn ($g, $w) => (object) ['week' => (int) $w, 'items' => $g, 'done' => $g->filter(fn ($i) => $state[$i->root_id]->completed_at ?? null)->count(),
            'minutes' => (int) ceil($g->sum(fn ($i) => $i->kind === 'video' ? (int) $i->seconds / 60 : (int) $i->minutes))]);
        $weeks = $week($videos);
        $reads = $week($readings);
        $topics = DB::table('scheme_items')->whereIn('id', $all->pluck('item_id')->filter())->get()->keyBy('id');
        $link = fn ($i) => "/learn/course/$subject/$term?item=".($i->kind === 'note' ? "note-$i->id" : $key($i));

        return view('learn.course', compact('x', 'p', 'all', 'videos', 'readings', 'notes', 'note', 'at', 'weeks', 'reads', 'tests', 'state', 'plans', 'topics', 'link') + [
            'subject' => DB::table('catalog')->find($subject), 'term' => $term, 'terms' => self::items($mine)->where('x.subject', $subject)->distinct()->orderBy('x.term')->pluck('x.term')->map(fn ($x) => (int) $x)->all(), 'termTests' => $tests->whereNull('week'), 'record' => self::record($mine, $tests),
            'prev' => $list[$at - 1] ?? null, 'next' => $list[$at + 1] ?? null, 'auto' => $r->boolean('auto'),
            'week' => $readings->where('week', $x->week)->values(), 'weekVideos' => $videos->where('week', $x->week)->values(),
            'keep' => $x->kind === 'video' && $x->video_state === 'ready' && Bunny::ready() ? Offline::videoDays() : 0,
            'player' => $x->kind === 'video' && $x->video_state === 'ready' ? Bunny::embed($x->video_id, $r->boolean('auto')) : null,
            'need' => Ops::policy((int) $mine->class->unit_id, 'video_watched'), 'done' => $all->filter(fn ($i) => $state[$i->root_id]->completed_at ?? null)->count()]);
    }

    /** A published lesson or video of this learner, by its lasting number. */
    private static function item(object $mine, string $kind, int $root): object
    {
        $x = self::items($mine)->where(['x.kind' => $kind, 'x.root_id' => $root])->select('x.*')->first();
        abort_unless($x, 404);

        return $x;
    }

    /**
     * A ready video for the learner's own device to keep without internet, for Offline::videoDays (owner request,
     * 22 December 2026). Only the device's download asks for it, with X-Offline-Save; keeping a video is not watching it,
     * so nothing is counted here. The file comes from the video storage through the portal, so its address is never shown.
     */
    public function offlineVideo(Request $r, int $root)
    {
        abort_unless($r->headers->has('X-Offline-Save') && Offline::videoDays(), 403);
        $mine = self::mine();
        $x = self::item($mine, 'video', $root);
        abort_unless($x->video_state === 'ready' && $x->video_id && (Bunny::ready() || Bunny::direct($x->video_id)), $x->video_id ? 403 : 404);
        // The network to the video storage may drop for a moment: one more try, then a clear answer instead of an error page.
        try {
            // A demonstration video kept in Cloudinary is already one MP4 file.
            $url = Bunny::direct($x->video_id) ? Bunny::embed($x->video_id)
                : retry(2, fn () => Bunny::mp4($x->video_id, Ops::policy(Content::hq(), 'offline_video_height')), 800, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException);
            abort_unless($url, 404, 'This video cannot be downloaded yet.');
            $up = retry(2, fn () => Http::withHeaders(['Referer' => rtrim((string) config('app.url'), '/').'/'])->withOptions(['stream' => true])->timeout(1800)->get($url), 800, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            abort(503, 'The video storage cannot be reached now. Try again in a moment.');
        }
        abort_unless($up->ok(), 502, 'The video could not be fetched. Try again later.');
        Registry::audit('video.offline', ['item' => (int) $x->id]);
        $body = $up->toPsrResponse()->getBody();

        return response()->stream(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(1048576);
                flush();
            }
        }, 200, array_filter(['Content-Type' => 'video/mp4', 'Content-Length' => $up->header('Content-Length') ?: null, 'Cache-Control' => 'private, no-store',
            'X-Until' => (string) (now()->addDays(Offline::videoDays())->getTimestamp() * 1000)]));
    }

    private static function touch(object $mine, object $x): object
    {
        $key = ['person_id' => $mine->person->id, 'root_id' => $x->root_id];
        DB::table('learning_progress')->insertOrIgnore($key + ['opened_at' => now()]);
        DB::table('learning_progress')->where($key)->update(['seen_at' => now()]);

        return DB::table('learning_progress')->where($key)->first();
    }

    public function show(string $kind, int $root)
    {
        $mine = self::mine();
        $x = self::item($mine, $kind, $root);
        $p = Impersonation::active() || Offline::saving() ? (DB::table('learning_progress')->where(['person_id' => $mine->person->id, 'root_id' => $root])->first() ?? (object) ['completed_at' => null, 'bookmarked' => 0, 'percent' => 0]) : self::touch($mine, $x);
        $item = $x->item_id ? DB::table('scheme_items')->find($x->item_id) : null;
        $practice = self::practices($mine)->where('t.subject', $x->subject)->where('t.term', $x->term)->orderByRaw('t.week = ? desc', [$x->week])->first(['t.id', 't.title']);
        $other = self::items($mine)->where('x.item_id', $x->item_id)->where('x.kind', '!=', $kind)->first(['x.root_id', 'x.kind', 'x.title']);
        $next = self::items($mine)->where(['x.kind' => $kind, 'x.subject' => $x->subject, 'x.term' => $x->term])->whereRaw('(x.week * 10 + coalesce(x.day,0)) > ?', [$x->week * 10 + (int) $x->day])->orderBy('x.week')->orderBy('x.day')->first(['x.root_id', 'x.title']);
        $supplements = $kind === 'lesson' ? LearningItems::supplements($root, (int) $mine->class->id) : collect();

        return view("learn.$kind", compact('x', 'p', 'item', 'practice', 'other', 'next', 'supplements') + ['subject' => DB::table('catalog')->where('id', $x->subject)->value('name'), 'player' => $kind === 'video' && $x->video_state === 'ready' ? Bunny::embed($x->video_id) : null, 'need' => Ops::policy((int) $mine->class->unit_id, 'video_watched')]);
    }

    public function mark(Request $r, string $kind, int $root)
    {
        Impersonation::guard('learn.mark');
        $action = $r->validate(['action' => 'required|in:complete,bookmark'])['action'];
        $mine = self::mine();
        $x = self::item($mine, $kind, $root);
        $p = self::touch($mine, $x);
        if ($action === 'bookmark') {
            DB::table('learning_progress')->where('id', $p->id)->update(['bookmarked' => ! $p->bookmarked]);

            return back()->with('status', $p->bookmarked ? 'Bookmark removed.' : 'Saved to your bookmarks.');
        }
        // A video is finished by watching it, not by a button.
        abort_unless($kind === 'lesson', 422);
        if (! $p->completed_at) {
            DB::table('learning_progress')->where('id', $p->id)->update(['completed_at' => now(), 'percent' => 100]);
            Progress::log((int) $mine->person->id, 'lesson', $root, (int) $x->subject);
        }

        return back()->with('status', 'Well done. Lesson completed.');
    }

    /**
     * Parts of a video that were played, in hundredths of its length. New parts are accepted only as fast as a video can
     * be played (twice its speed), so a page cannot simply claim the whole video.
     */
    public function watched(Request $r, int $root)
    {
        Impersonation::guard('learn.watch');
        $d = $r->validate(['parts' => 'required|array|max:100', 'parts.*' => 'integer|between:0,99']);
        $mine = self::mine();
        $x = self::item($mine, 'video', $root);
        // Watched without internet: the device sends it later (offline.js). The video was opened from a page kept on
        // the device, so there may be no record of it being opened yet, and it could be played since it was downloaded.
        $away = $r->headers->has('X-Offline-Watch');
        $away && DB::table('learning_progress')->insertOrIgnore(['person_id' => $mine->person->id, 'root_id' => $root, 'opened_at' => now(), 'seen_at' => now()]);
        $got = $away ? DB::table('audit_events')->where(['actor_id' => auth()->id(), 'action' => 'video.offline'])->where('details->item', (int) $x->id)->max('created_at') : null;
        $out = DB::transaction(function () use ($mine, $x, $d, $root, $got) {
            $p = DB::table('learning_progress')->where(['person_id' => $mine->person->id, 'root_id' => $root])->lockForUpdate()->first();
            abort_unless($p, 409);
            $map = str_pad((string) $p->watched, 100, '0');
            $since = max(0, \Carbon\Carbon::parse($got && $got < $p->seen_at ? $got : $p->seen_at)->diffInSeconds(now()));
            $allowed = $x->seconds ? (int) ceil($since * 2 / ($x->seconds / 100)) + 1 : 5;
            foreach (array_unique($d['parts']) as $i) {
                if ($map[$i] === '0' && $allowed-- > 0) {
                    $map[$i] = '1';
                }
            }
            $percent = substr_count($map, '1');
            $set = ['watched' => $map, 'percent' => $percent, 'seen_at' => now()];
            if (! $p->completed_at && $percent >= Ops::policy((int) $mine->class->unit_id, 'video_watched')) {
                $set['completed_at'] = now();
                Progress::log((int) $mine->person->id, 'video', $root, (int) $x->subject);
            }
            DB::table('learning_progress')->where('id', $p->id)->update($set);

            return ['percent' => $percent, 'done' => (bool) ($p->completed_at ?? $set['completed_at'] ?? null)];
        });

        return response()->json($out);
    }

    // ---- Without internet -------------------------------------------------------------------------------------

    public function offline()
    {
        self::mine();

        return view('learn.offline');
    }

    /** Pages a learner's device keeps: the overview pages and the lessons of the term. Videos stay online. */
    public static function offlinePages(object $mine): array
    {
        $term = self::term($mine)->position ?? 1;
        $lessons = self::items($mine)->where(['x.kind' => 'lesson', 'x.term' => $term])->orderBy('x.subject')->orderBy('x.week')->orderBy('x.day')->limit(120)->get(['x.root_id', 'x.subject']);
        $lists = $lessons->pluck('subject')->unique()->flatMap(fn ($s) => ["/learn/lessons?subject=$s", "/learn/lessons?subject=$s&term=$term"]);
        // The course pages of the term, so a course and the videos downloaded for it open without internet.
        // Every term the learner has courses in: learners also go back to earlier terms, as My courses shows them.
        $steps = self::items($mine)->whereIn('x.kind', ['lesson', 'video'])->orderByRaw('x.term = ? desc', [$term])->orderBy('x.term')->orderBy('x.subject')->orderBy('x.week')->orderBy('x.day')
            ->limit(240)->get(['x.root_id', 'x.kind', 'x.subject', 'x.term']);
        $courses = $steps->groupBy(fn ($x) => "$x->subject/$x->term")->flatMap(fn ($g, $c) => ["/learn/course/$c", ...$g->map(fn ($x) => "/learn/course/$c?item=$x->kind-$x->root_id")]);

        // The notes the class teacher wrote, each on a page of its own in the course.
        $notes = DB::table('item_supplements as s')->join('learning_items as x', fn ($j) => $j->on('x.root_id', 's.root_id')->where('x.state', 'published'))->where('s.class_id', $mine->class->id)->whereNull('s.removed_at')
            ->whereIn('x.subject', $mine->subjects ?: [0])->limit(120)->get(['s.id', 'x.subject', 'x.term'])->map(fn ($n) => "/learn/course/$n->subject/$n->term?item=note-$n->id");

        return ['/learn', '/learn/offline', '/learn/practice', '/learn/lessons', ...$lists, ...$courses, ...$notes, '/learn/progress', '/cbt', ...$lessons->map(fn ($x) => "/learn/lesson/$x->root_id")];
    }

    /** Every ready video of the learner's courses, for the one download of everything (owner request, 26 December 2026). */
    public static function offlineVideos(object $mine): array
    {
        return self::items($mine)->where(['x.kind' => 'video', 'x.video_state' => 'ready'])->whereNotNull('x.video_id')->orderBy('x.term')->orderBy('x.subject')->orderBy('x.week')->orderBy('x.day')->limit(200)
            ->get(['x.root_id', 'x.title', 'x.subject', 'x.term', 'x.seconds'])
            ->map(fn ($v) => ['url' => "/learn/video/$v->root_id/offline", 'title' => $v->title, 'seconds' => (int) $v->seconds, 'page' => "/learn/course/$v->subject/$v->term?item=video-$v->root_id"])->all();
    }

    /** Practice tests as a device keeps them. Like every page of a test, they hold no answer and no explanation. */
    public static function offlinePractice(object $mine): array
    {
        $tests = self::practices($mine)->join('catalog as s', 's.id', 't.subject')->orderBy('s.position')->orderBy('s.name')->orderByDesc('t.term')->orderBy('t.week')->orderBy('t.title')->get(['t.*', 's.name as subject_name', 'c.name as term_name']);
        $used = DB::table('cbt_attempts')->where('person_id', $mine->person->id)->whereIn('test_id', $tests->pluck('id'))->groupBy('test_id')->selectRaw('test_id, count(*) n')->pluck('n', 'test_id');

        return $tests->map(fn ($t) => ['id' => (int) $t->id, 'v' => md5($t->questions), 'title' => $t->title, 'subject' => $t->subject_name, 'term' => $t->term_name, 'week' => $t->week, 'instructions' => $t->instructions, 'minutes' => $t->minutes ? (int) $t->minutes : null,
            'random' => $t->pick === 'random', 'draw' => $t->pick === 'random' ? (int) $t->draw : null, 'shuffle' => (bool) $t->shuffle_questions, 'mix' => (bool) $t->shuffle_options, 'left' => $t->attempts ? max(0, $t->attempts - ($used[$t->id] ?? 0)) : null, 'questions' => Attempts::faces($t)])->all();
    }

    // ---- My progress ------------------------------------------------------------------------------------------

    public function progress()
    {
        $mine = self::mine();
        Attempts::expire(null, (int) $mine->person->id);
        $person = (int) $mine->person->id;
        $attempts = Progress::attempts($person, (int) $mine->class->session);
        $topics = Progress::topics($person, (int) $mine->class->session, $mine->subjects);
        $practice = self::practices($mine)->get(['t.id', 't.title', 't.subject', 't.term', 't.week', 't.questions']);
        $next = [];
        foreach ($topics as $t) {
            if ($t->state === 'strong' || count($next) >= 3) {
                break;
            }
            $test = $practice->where('subject', $t->subject)->first(fn ($p) => str_contains($p->questions, (string) json_encode($t->topic)));
            $test && $next[$test->id] ??= (object) ['test' => $test, 'topic' => $t];
        }
        $by = $attempts->groupBy('subject_name')->map(fn ($g) => ['n' => $g->count(), 'average' => round($g->avg('percent'), 1), 'best' => $g->max('percent')])->sortKeys();

        return view('learn.progress', ['attempts' => $attempts, 'topics' => $topics, 'next' => $next, 'by' => $by, 'streak' => Progress::streak($person), 'weeks' => Progress::heatmap($person)]);
    }

    // ---- Files ------------------------------------------------------------------------------------------------

    /** Pictures of questions and lessons, and lesson files. Each request checks that this person may see the thing the file belongs to. */
    public function file(string $id)
    {
        $f = DB::table('private_files')->whereIn('purpose', ['question', 'lesson', 'supplement', 'evidence', 'captions'])->find($id);
        abort_unless($f, 404);
        $may = match ($f->purpose) {
            'question' => Questions::mayPicture($id), default => LearningItems::mayFile($f)
        };
        abort_unless($may, 404);
        // A learner reads a PDF only inside the portal (owner decision, 26 December 2026): the file goes to the reader
        // of the portal, or to the app on the device, never to a plain download. Opened by its address, it opens the reader.
        if ($f->mime === 'application/pdf' && (Ops::me()->kind ?? null) === 'learner' && ! request()->headers->has('X-Reader') && ! Offline::saving()) {
            return redirect("/learn/read/$id");
        }

        return PrivateFiles::send(PrivateFiles::find($id, $f->purpose))->header('Cache-Control', 'private, max-age=3600')->header('Content-Disposition', 'inline');
    }

    /** The reader of a PDF lesson file inside the portal: pages are drawn on the screen, and there is no download. */
    public function reader(Request $r, string $id)
    {
        $f = DB::table('private_files')->whereIn('purpose', ['lesson', 'supplement'])->where('mime', 'application/pdf')->find($id);
        abort_unless($f && LearningItems::mayFile($f), 404);

        return view('learn.reader', ['f' => $f, 'back' => url()->previous() !== url()->current() && str_starts_with(url()->previous(), url('/learn')) ? url()->previous() : '/learn/lessons']);
    }
}
