<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Pages of central content: subject developers, the scheme by week and day, a developer's own items and the review list. */
class ContentPages
{
    public function __construct(private Education $e) {}

    // ---- Subject developers (headquarters) --------------------------------------------------------------------

    public function developers(Request $r)
    {
        abort_unless(Ops::root('content.assign'), 403);
        if ($r->isMethod('post')) {
            return $r->input('action') === 'end' ? $this->endDeveloper($r) : $this->assign($r);
        }
        $rows = DB::table('subject_developers as d')->join('people as p', 'p.id', 'd.person_id')->join('catalog as s', 's.id', 'd.subject')->join('catalog as l', 'l.id', 'd.level')
            ->leftJoin('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->leftJoin('units as u', 'u.id', 'h.unit_id')
            ->orderBy('p.surname')->orderBy('s.name')->orderBy('l.position')->get(['d.*', 'p.surname', 'p.first_name', 'p.identifier', 'p.user_id', 's.name as subject_name', 'l.name as level_name', 'u.name as unit_name']);
        $written = DB::table('questions')->where('scope', 'central')->selectRaw('author, count(*) n')->groupBy('author')->pluck('n', 'author');
        $items = DB::table('learning_items')->selectRaw('author, count(*) n')->groupBy('author')->pluck('n', 'author');
        $found = collect();
        if ($r->filled('q')) {
            $q = trim((string) $r->validate(['q' => 'string|max:80'])['q']);
            $found = DB::table('people as p')->leftJoin('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->leftJoin('units as u', 'u.id', 'h.unit_id')->where('p.kind', 'staff')->whereNull('p.archived_at')
                ->where(function ($w) use ($q) {
                    foreach (preg_split('/\s+/', $q) as $part) {
                        $w->where(fn ($x) => $x->where('p.surname', 'like', "%$part%")->orWhere('p.first_name', 'like', "%$part%")->orWhere('p.middle_name', 'like', "%$part%")->orWhere('p.identifier', 'like', "%$part%"));
                    }
                })->orderBy('p.surname')->limit(20)->get(['p.id', 'p.surname', 'p.first_name', 'p.middle_name', 'p.identifier', 'p.user_id', 'u.name as unit_name']);
        }

        return view('content.developers', compact('rows', 'written', 'items', 'found') + ['subjects' => Ui::refs('subject'), 'levels' => Ui::refs('level'), 'today' => now('Africa/Lagos')->toDateString()]);
    }

    private function assign(Request $r)
    {
        Impersonation::guard('content.assign');
        $d = $r->validate(['person' => 'required|integer', 'subject' => 'required|integer|exists:catalog,id,type,subject', 'levels' => 'required|array|min:1|max:12', 'levels.*' => 'integer|exists:catalog,id,type,level',
            'starts' => 'required|date_format:Y-m-d', 'ends' => 'nullable|date_format:Y-m-d|after_or_equal:starts'], ['levels.required' => 'Choose at least one class.', 'ends.after_or_equal' => 'The end date comes before the start date.']);
        $p = DB::table('people')->where('kind', 'staff')->whereNull('archived_at')->find($d['person']);
        $this->e->check((bool) $p, 'Choose a member of staff.');
        $this->e->check((bool) $p->user_id, 'This person has no login yet, so they could not write anything. Make the login first.');
        DB::transaction(function () use ($d) {
            foreach ($d['levels'] as $level) {
                $old = DB::table('subject_developers')->where(['person_id' => $d['person'], 'subject' => $d['subject'], 'level' => $level])->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', $d['starts']))->first();
                if ($old) {
                    DB::table('subject_developers')->where('id', $old->id)->update(['starts' => min($old->starts, $d['starts']), 'ends' => $d['ends'] ?? null]);
                } else {
                    DB::table('subject_developers')->insert(['person_id' => $d['person'], 'subject' => $d['subject'], 'level' => $level, 'starts' => $d['starts'], 'ends' => $d['ends'] ?? null, 'officer' => auth()->id(), 'created_at' => now()]);
                }
            }
            Registry::audit('content.developer', $d);
        });

        return redirect('/content/developers')->with('status', "$p->surname, $p->first_name can now write for ".count($d['levels']).' class(es).');
    }

    private function endDeveloper(Request $r)
    {
        Impersonation::guard('content.assign');
        $d = $r->validate(['id' => 'required|integer', 'reason' => 'required|string|min:3|max:240']);
        $row = DB::table('subject_developers')->whereNull('revoked_at')->find($d['id']);
        abort_unless($row, 404);
        DB::table('subject_developers')->where('id', $row->id)->update(['revoked_at' => now(), 'revoked_by' => auth()->id(), 'reason' => $d['reason']]);
        Registry::audit('content.developer.ended', $d + ['person' => $row->person_id]);

        return redirect('/content/developers')->with('status', 'The assignment has ended. What was written stays.');
    }

    // ---- Scheme by week and day -------------------------------------------------------------------------------

    /** HQ officers of schemes change every scheme, developers the ones of their assignment. Any staff member may read. */
    private static function mayScheme(int $subject, int $level): bool
    {
        return Ops::root('scheme.manage') || Content::mayWrite($subject, $level);
    }

    public function scheme(Request $r)
    {
        abort_unless(Ops::me()?->kind !== 'learner', 403);
        if ($r->isMethod('post')) {
            return $this->saveScheme($r);
        }
        $mine = Content::assignments();
        $d = $r->validate(['level' => 'nullable|integer', 'subject' => 'nullable|integer', 'term' => 'nullable|integer|between:1,3']);
        $level = (int) ($d['level'] ?? $mine->first()?->level ?? 0);
        $subject = (int) ($d['subject'] ?? $mine->first()?->subject ?? 0);
        $now = AcademicCalendar::current('term');
        $term = (int) ($d['term'] ?? 1);
        $items = $level && $subject ? Content::items($level, $subject, $term) : collect();
        $ready = DB::table('learning_items')->whereIn('item_id', $items->pluck('id'))->where('state', 'published')->selectRaw('item_id, kind, count(*) n')->groupBy('item_id', 'kind')->get()->groupBy('item_id')->map(fn ($g) => $g->pluck('n', 'kind'));
        $questions = DB::table('questions')->whereIn('item_id', $items->pluck('id'))->where(['scope' => 'central', 'state' => 'published'])->selectRaw('item_id, count(*) n')->groupBy('item_id')->pluck('n', 'item_id');

        return view('content.scheme', compact('level', 'subject', 'term', 'items', 'ready', 'questions', 'now') + ['can' => $level && $subject && self::mayScheme($subject, $level), 'subjects' => Ui::refs('subject'), 'levels' => Ui::refs('level'), 'curriculum' => Content::curriculum()]);
    }

    private function saveScheme(Request $r)
    {
        $d = $r->validate(['action' => 'required|in:item,paste,remove', 'level' => 'required|integer|exists:catalog,id,type,level', 'subject' => 'required|integer|exists:catalog,id,type,subject', 'term' => 'required|integer|between:1,3']);
        abort_unless(self::mayScheme($d['subject'], $d['level']), 403);
        $curriculum = Content::curriculum();
        $this->e->check($curriculum !== 'none', 'Headquarters has not published a curriculum yet.');
        $key = ['curriculum' => $curriculum, 'level' => $d['level'], 'subject' => $d['subject'], 'term' => $d['term']];
        $back = "/content/scheme?level={$d['level']}&subject={$d['subject']}&term={$d['term']}";
        if ($d['action'] === 'remove') {
            $i = DB::table('scheme_items')->where($key)->find($r->integer('id'));
            abort_unless($i, 404);
            $used = DB::table('learning_items')->where('item_id', $i->id)->exists() || DB::table('questions')->where('item_id', $i->id)->exists() || DB::table('cbt_tests')->where('item_id', $i->id)->exists() || DB::table('diary_entries')->where('scheme_item_id', $i->id)->exists();
            $this->e->check(! $used, 'Lessons, questions or diary entries use this topic, so it cannot be deleted. You can change its words.');
            DB::table('scheme_items')->where('id', $i->id)->delete();
            Registry::audit('scheme.item.deleted', (array) $i);

            return redirect($back)->with('status', 'Topic deleted.');
        }
        if ($d['action'] === 'item') {
            $x = $r->validate(['id' => 'nullable|integer', 'week' => 'required|integer|between:1,20', 'day' => 'required|integer|between:1,7', 'topic' => 'required|string|max:200', 'subtopic' => 'nullable|string|max:200', 'objectives' => 'nullable|string|max:2000']);
            $set = ['topic' => $x['topic'], 'subtopic' => $x['subtopic'] ?? null, 'objectives' => $x['objectives'] ?? null, 'officer' => auth()->id(), 'updated_at' => now()];
            if ($x['id'] ?? null) {
                $old = DB::table('scheme_items')->where($key)->find($x['id']);
                abort_unless($old, 404);
                DB::table('scheme_items')->where('id', $old->id)->update($set);
                Registry::audit('scheme.item.changed', ['id' => $old->id, 'before' => [$old->topic, $old->subtopic, $old->objectives], 'after' => $x]);
            } else {
                $this->add($key, $x['week'], $x['day'], $set);
            }

            return redirect($back)->with('status', 'Topic saved.');
        }
        $lines = $r->validate(['lines' => 'required|string|max:30000'])['lines'];
        $rows = [];
        foreach (array_filter(array_map('trim', preg_split('/\R/', $lines))) as $n => $line) {
            $p = array_pad(array_map('trim', explode('|', $line)), 5, '');
            $this->e->check(ctype_digit($p[0]) && $p[0] >= 1 && $p[0] <= 20 && ctype_digit($p[1]) && $p[1] >= 1 && $p[1] <= 7 && $p[2] !== '' && mb_strlen($p[2]) <= 200 && mb_strlen($p[3]) <= 200 && mb_strlen($p[4]) <= 2000, 'Line '.($n + 1).' must be: week | day | topic | subtopic | objectives.');
            $rows[] = $p;
        }
        DB::transaction(function () use ($rows, $key) {
            foreach ($rows as [$week, $day, $topic, $subtopic, $objectives]) {
                DB::table('scheme_items')->where($key + ['week' => $week, 'day' => $day, 'topic' => $topic])->exists() || $this->add($key, (int) $week, (int) $day, ['topic' => $topic, 'subtopic' => $subtopic ?: null, 'objectives' => $objectives ? str_replace(';', "\n", $objectives) : null, 'officer' => auth()->id(), 'updated_at' => now()]);
            }
        });

        return redirect($back)->with('status', count($rows).' line(s) read. Topics already there were left alone.');
    }

    private function add(array $key, int $week, int $day, array $set): void
    {
        $at = $key + ['week' => $week, 'day' => $day];
        $id = DB::table('scheme_items')->insertGetId($at + $set + ['position' => (int) DB::table('scheme_items')->where($at)->max('position') + 1, 'created_at' => now()]);
        Registry::audit('scheme.item.added', $at + ['id' => $id, 'topic' => $set['topic']]);
    }

    // ---- My content and the review list -----------------------------------------------------------------------

    /** Central items as one list: [kind, id, title, state, ...] newest first. */
    private function list(array $f, ?array $pairs, int $limit = 200)
    {
        $out = collect();
        foreach (Content::KINDS as $kind => [$table]) {
            if (($f['kind'] ?? $kind) !== $kind) {
                continue;
            }
            $q = DB::table("$table as x")->join('catalog as s', 's.id', 'x.subject')->join('catalog as l', 'l.id', 'x.level')->join('users as u', 'u.id', 'x.author')
                ->when($table === 'learning_items', fn ($q) => $q->where('x.kind', $kind), fn ($q) => $q->where('x.scope', 'central'))
                ->when($f['state'] ?? null, fn ($q, $s) => $q->where('x.state', $s), fn ($q) => $q->whereNotIn('x.state', ['superseded', 'archived']))
                ->when($f['level'] ?? null, fn ($q, $v) => $q->where('x.level', $v))->when($f['subject'] ?? null, fn ($q, $v) => $q->where('x.subject', $v));
            if ($pairs !== null) {
                $q->where(function ($w) use ($pairs) {
                    foreach ($pairs as [$s, $l]) {
                        $w->orWhere(fn ($x) => $x->where(['x.subject' => $s, 'x.level' => $l]));
                    }
                    $pairs || $w->whereRaw('1=0');
                });
            }
            $q->orderByDesc('x.updated_at')->orderByDesc('x.id')->limit($limit)->get(['x.*', 's.name as subject_name', 'l.name as level_name', 'u.name as author_name'])
                ->each(fn ($x) => $out->push((object) ['kind' => $kind, 'id' => $x->id, 'title' => Content::name($kind, $x), 'state' => $x->state, 'version' => $x->version, 'subject' => $x->subject_name, 'level' => $x->level_name, 'term' => $x->term, 'week' => $x->week, 'topic' => $x->topic,
                    'author' => $x->author_name, 'mine' => (int) $x->author === (int) auth()->id(), 'updated_at' => $x->updated_at]));
        }

        return $out->sortByDesc('updated_at')->take($limit)->values();
    }

    private function filters(Request $r): array
    {
        return array_filter($r->validate(['kind' => 'nullable|in:'.implode(',', array_keys(Content::KINDS)), 'state' => 'nullable|in:'.implode(',', array_keys(Content::STATES)), 'level' => 'nullable|integer', 'subject' => 'nullable|integer']));
    }

    public function index(Request $r)
    {
        $mine = Content::assignments();
        abort_if($mine->isEmpty(), 403, 'You are not a subject developer now. SUBEB headquarters assigns developers.');
        $f = $this->filters($r);
        $pairs = $mine->map(fn ($d) => [(int) $d->subject, (int) $d->level])->all();
        $counts = [];
        foreach (Content::KINDS as $kind => [$table]) {
            foreach ($mine as $d) {
                $counts["$d->subject-$d->level"][$kind] = DB::table($table)->where(['subject' => $d->subject, 'level' => $d->level, 'state' => 'published'])->when($table === 'learning_items', fn ($q) => $q->where('kind', $kind), fn ($q) => $q->where('scope', 'central'))->count();
            }
        }

        return view('content.index', ['mine' => $mine, 'f' => $f, 'rows' => $this->list($f, $pairs), 'counts' => $counts]);
    }

    /**
     * The planner of the e-learning centre (owner request, 26 December 2026): one class and subject, the term week by
     * week and day by day, with the videos, lessons and practice of each day and a button to add each of them.
     */
    public function plan(Request $r)
    {
        $mine = Content::assignments();
        abort_if($mine->isEmpty(), 403, 'You are not a subject developer now. SUBEB headquarters assigns developers.');
        $pairs = $mine->mapWithKeys(fn ($d) => ["$d->level-$d->subject" => "$d->level_name, $d->subject_name"])->all();
        $pair = (string) $r->input('pair', array_key_first($pairs));
        abort_unless(isset($pairs[$pair]), 403);
        [$level, $subject] = array_map('intval', explode('-', $pair));
        $term = min(3, max(1, $r->integer('term') ?: 1));
        $topics = Content::items($level, $subject, $term);
        $items = DB::table('learning_items')->where(['level' => $level, 'subject' => $subject, 'term' => $term, 'curriculum' => Content::curriculum()])->whereNotIn('state', ['archived', 'superseded'])
            ->orderBy('id')->get(['id', 'root_id', 'kind', 'title', 'state', 'item_id', 'video_state'])->groupBy('item_id');
        $tests = DB::table('cbt_tests')->where(['scope' => 'central', 'kind' => 'practice', 'level' => $level, 'subject' => $subject, 'term' => $term])->whereNotIn('state', ['archived', 'superseded'])
            ->orderBy('id')->get(['id', 'title', 'state', 'week', 'day']);

        return view('content.plan', compact('pairs', 'pair', 'term', 'topics', 'items', 'tests', 'level', 'subject'));
    }

    public function review(Request $r)
    {
        abort_unless(Content::reviews(), 403);
        if ($r->isMethod('post')) {
            $d = $r->validate(['action' => 'required|in:publish,return', 'items' => 'required|array|min:1|max:200', 'items.*' => ['regex:/^(question|test|lesson|video)-\d+$/'], 'comment' => 'nullable|string|max:500'], ['items.required' => 'Tick at least one item.']);
            DB::transaction(function () use ($d) {
                foreach ($d['items'] as $x) {
                    [$kind, $id] = explode('-', $x);
                    Content::move($kind, (int) $id, $d['action'], $d['comment'] ?? null);
                }
            });

            return back()->with('status', count($d['items']).($d['action'] === 'publish' ? ' item(s) published.' : ' item(s) returned with your comment.'));
        }
        $f = $this->filters($r) + ['state' => 'submitted'];

        return view('content.review', ['f' => $f, 'rows' => $this->list($f, null), 'subjects' => Ui::refs('subject'), 'levels' => Ui::refs('level')]);
    }

    public function show(string $kind, int $id)
    {
        $row = Content::find($kind, $id);
        $names = DB::table('catalog')->whereIn('id', [$row->subject, $row->level])->pluck('name', 'id');
        $item = $row->item_id ? DB::table('scheme_items')->find($row->item_id) : null;
        $versions = DB::table(Content::KINDS[$kind][0])->where('root_id', $row->root_id)->orderByDesc('version')->get(['id', 'version', 'state']);

        return view('content.show', compact('kind', 'row', 'names', 'item', 'versions') + ['steps' => Ops::steps('central-'.$kind, $id), 'canWrite' => Content::mayWrite((int) $row->subject, (int) $row->level),
            'canPublish' => Content::reviews() && $row->state === 'submitted' && ! in_array((int) auth()->id(), Content::writers($kind, $row), true), 'reviews' => Content::reviews()]);
    }

    public function move(Request $r, string $kind, int $id)
    {
        $d = $r->validate(['action' => 'required|in:submit,withdraw,publish,return,archive,revise', 'comment' => 'nullable|string|max:500']);
        if ($d['action'] === 'revise') {
            $new = Content::revise($kind, $id);

            return redirect(self::edit($kind, $new))->with('status', 'A new draft version was made. The published version stays in use until this one is published.');
        }
        $to = Content::move($kind, $id, $d['action'], $d['comment'] ?? null);

        return redirect("/content/$kind/$id")->with('status', Content::STATES[$to].'.');
    }

    /** Submits several of the developer's own drafts at once. */
    public function submit(Request $r)
    {
        $d = $r->validate(['items' => 'required|array|min:1|max:200', 'items.*' => ['regex:/^(question|test|lesson|video)-\d+$/']], ['items.required' => 'Tick at least one item.']);
        DB::transaction(function () use ($d) {
            foreach ($d['items'] as $x) {
                [$kind, $id] = explode('-', $x);
                Content::move($kind, (int) $id, 'submit');
            }
        });

        return back()->with('status', count($d['items']).' item(s) sent for review.');
    }

    public static function edit(string $kind, int $id): string
    {
        return ['question' => "/questions/$id/edit", 'test' => "/cbt/tests/$id/edit", 'lesson' => "/content/lesson/$id/edit", 'video' => "/content/video/$id/edit"][$kind];
    }
}
