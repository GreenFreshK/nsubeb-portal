<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Who may write and publish SUBEB's central content, and the one workflow of every central item: draft, submitted,
 * published or returned with comments, and archived. Writing needs a subject developer assignment for the subject and
 * class level today; publishing needs content.review at headquarters and somebody who did not write the item.
 */
class Content
{
    const KINDS = ['question' => ['questions', 'Question'], 'test' => ['cbt_tests', 'Test'], 'lesson' => ['learning_items', 'Lesson'], 'video' => ['learning_items', 'Video lesson']];

    const STATES = ['draft' => 'Draft', 'submitted' => 'Waiting for review', 'returned' => 'Returned', 'published' => 'Published', 'superseded' => 'Replaced by a newer version', 'archived' => 'Archived', 'closed' => 'Closed'];

    const PLACE = ['curriculum', 'level', 'subject', 'term', 'week', 'day', 'topic', 'item_id'];

    // ---- Who --------------------------------------------------------------------------------------------------

    /** Live developer assignments of a user today: subject, level and their names. */
    public static function assignments(?int $user = null)
    {
        $today = now('Africa/Lagos')->toDateString();

        return DB::table('subject_developers as d')->join('people as p', 'p.id', 'd.person_id')->join('catalog as s', 's.id', 'd.subject')->join('catalog as l', 'l.id', 'd.level')
            ->where('p.user_id', $user ?? auth()->id())->whereNull('p.archived_at')->whereNull('d.revoked_at')->where('d.starts', '<=', $today)->where(fn ($q) => $q->whereNull('d.ends')->orWhere('d.ends', '>=', $today))
            ->orderBy('l.position')->orderBy('s.name')->get(['d.*', 's.name as subject_name', 'l.name as level_name'])->unique(fn ($d) => "$d->subject-$d->level")->values();
    }

    public static function mayWrite(int $subject, int $level): bool
    {
        return self::assignments()->contains(fn ($d) => (int) $d->subject === $subject && (int) $d->level === $level);
    }

    public static function mustWrite(int $subject, int $level): void
    {
        abort_unless(self::mayWrite($subject, $level), 403, 'You are not a subject developer for this subject and class. SUBEB headquarters assigns developers.');
    }

    public static function reviews(): bool
    {
        return Ops::root('content.review');
    }

    public static function find(string $kind, int $id, bool $lock = false): object
    {
        abort_unless(isset(self::KINDS[$kind]), 404);
        $row = DB::table(self::KINDS[$kind][0])->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
        abort_unless($row && (isset($row->scope) ? $row->scope === 'central' : $row->kind === $kind), 404);
        abort_unless(self::reviews() || Ops::root('content.assign') || self::mayWrite((int) $row->subject, (int) $row->level), 403);

        return $row;
    }

    public static function hq(): int
    {
        return (int) DB::table('units')->where(['kind' => 'hq', 'active' => 1])->orderBy('id')->value('id');
    }

    /** Code of the curriculum in use. Content is kept by curriculum, so a new one starts with its own topics. */
    public static function curriculum(): string
    {
        return (string) (Ops::definitions('curriculum', self::hq())->sortByDesc('effective')->first()?->code ?? 'none');
    }

    // ---- Place in the scheme ----------------------------------------------------------------------------------

    /** Reads the class level, subject, term and scheme item (or only a week and topic) from a form, checked. */
    public static function place(Request $r, bool $item = false): array
    {
        $d = $r->validate(['level' => 'required|integer|exists:catalog,id,type,level', 'subject' => 'required|integer|exists:catalog,id,type,subject', 'term' => 'required|integer|between:1,3',
            'item_id' => ($item ? 'required' : 'nullable').'|integer', 'week' => 'nullable|integer|between:1,20', 'topic' => 'nullable|string|max:200'], ['item_id.required' => 'Choose the day of the scheme this belongs to.']);
        $place = ['curriculum' => self::curriculum(), 'level' => (int) $d['level'], 'subject' => (int) $d['subject'], 'term' => (int) $d['term'], 'week' => $d['week'] ?? null, 'day' => null, 'topic' => $d['topic'] ?? null, 'item_id' => null];
        if ($d['item_id'] ?? null) {
            $i = DB::table('scheme_items')->where(['id' => $d['item_id'], 'active' => 1, 'level' => $place['level'], 'subject' => $place['subject'], 'term' => $place['term']])->first();
            app(Education::class)->check((bool) $i, 'That topic belongs to another class, subject or term.');
            $place = ['curriculum' => $i->curriculum, 'week' => $i->week, 'day' => $i->day, 'topic' => $i->topic, 'item_id' => $i->id] + $place;
        }

        return $place;
    }

    /** Scheme items of a class level and subject, in order. */
    public static function items(int $level, int $subject, ?int $term = null)
    {
        return DB::table('scheme_items')->where(['curriculum' => self::curriculum(), 'level' => $level, 'subject' => $subject, 'active' => 1])->when($term, fn ($q) => $q->where('term', $term))
            ->orderBy('term')->orderBy('week')->orderBy('day')->orderBy('position')->get();
    }

    // ---- Workflow ---------------------------------------------------------------------------------------------

    public static function log(string $kind, int $id, ?string $from, string $to, ?string $comment = null): void
    {
        Ops::step('central-'.$kind, $id, $from, $to, $comment);
    }

    /** Everyone who wrote in this version. None of them may publish it. */
    public static function writers(string $kind, object $row): array
    {
        return DB::table('workflow_steps')->where(['subject' => 'central-'.$kind, 'subject_id' => $row->id])->whereIn('to_stage', ['draft', 'edited', 'submitted'])->pluck('officer')->push($row->author)->map(fn ($i) => (int) $i)->unique()->values()->all();
    }

    public static function editable(object $row): bool
    {
        return in_array($row->state, ['draft', 'returned'], true);
    }

    /** One step of the workflow for one item. Returns the new state. */
    public static function move(string $kind, int $id, string $action, ?string $comment = null): string
    {
        return DB::transaction(function () use ($kind, $id, $action, $comment) {
            $e = app(Education::class);
            $row = self::find($kind, $id, true);
            $table = self::KINDS[$kind][0];
            if (in_array($action, ['publish', 'return'], true) || ($action === 'archive' && ! self::editable($row))) {
                Impersonation::guard('content.'.$action);
                abort_unless(self::reviews(), 403);
            } else {
                self::mustWrite((int) $row->subject, (int) $row->level);
            }
            $set = [];
            switch ($action) {
                case 'submit':
                    $e->check(self::editable($row), 'Only a draft or returned item can be submitted.');
                    self::complete($kind, $row);
                    $to = 'submitted';
                    break;
                case 'withdraw':
                    $e->check($row->state === 'submitted', 'Only an item waiting for review can be taken back.');
                    $to = 'draft';
                    break;
                case 'publish':
                    $e->check($row->state === 'submitted', 'Only a submitted item can be published.');
                    abort_if(in_array((int) auth()->id(), self::writers($kind, $row), true), 403, 'Another officer must publish this. The person who wrote it cannot.');
                    self::complete($kind, $row, true);
                    $to = 'published';
                    $set = ['publisher' => auth()->id(), 'published_at' => now()] + ($kind === 'test' ? Cbt::freeze($row) : []);
                    foreach (DB::table($table)->where(['root_id' => $row->root_id, 'state' => 'published'])->where('id', '!=', $id)->pluck('id') as $old) {
                        DB::table($table)->where('id', $old)->update(['state' => 'superseded', 'updated_at' => now()]);
                        self::log($kind, $old, 'published', 'superseded');
                    }
                    break;
                case 'return':
                    $e->check($row->state === 'submitted', 'Only a submitted item can be returned.');
                    $e->check(mb_strlen(trim((string) $comment)) >= 5, 'Say what must be corrected.');
                    $to = 'returned';
                    break;
                case 'archive':
                    $e->check(! in_array($row->state, ['archived', 'superseded', 'submitted'], true), 'This item cannot be archived now.');
                    $to = 'archived';
                    break;
                default:
                    abort(422);
            }
            DB::table($table)->where('id', $id)->update($set + ['state' => $to, 'updated_at' => now()]);
            self::log($kind, $id, $row->state, $to, $comment ? mb_substr(trim($comment), 0, 500) : null);

            return $to;
        });
    }

    /** Stops an item that is not ready for learners. */
    private static function complete(string $kind, object $row, bool $publish = false): void
    {
        $e = app(Education::class);
        if ($kind === 'lesson') {
            $e->check(RichText::plain($row->body) !== '', 'Write the lesson first.');
        }
        if ($kind === 'video') {
            $e->check(! $publish || $row->video_state === 'ready', 'The video has not been uploaded and prepared yet, so it cannot be published.');
        }
        if ($kind === 'test') {
            Cbt::ready($row, $publish);
        }
    }

    /** A new draft version of a published item. The published one stays in use until the new one is published. */
    public static function revise(string $kind, int $id): int
    {
        return DB::transaction(function () use ($kind, $id) {
            $row = self::find($kind, $id, true);
            self::mustWrite((int) $row->subject, (int) $row->level);
            $e = app(Education::class);
            $table = self::KINDS[$kind][0];
            $e->check($row->state === 'published', 'Only a published item gets a new version. Change a draft directly.');
            $open = DB::table($table)->where('root_id', $row->root_id)->whereIn('state', ['draft', 'submitted', 'returned'])->value('id');
            $e->check(! $open, 'A newer version of this item is already being worked on.');
            $copy = (array) $row;
            unset($copy['id']);
            $new = DB::table($table)->insertGetId(['state' => 'draft', 'version' => DB::table($table)->where('root_id', $row->root_id)->max('version') + 1, 'author' => auth()->id(), 'publisher' => null, 'published_at' => null, 'created_at' => now(), 'updated_at' => now()] + $copy);
            self::log($kind, $new, null, 'draft', "New version of number $id");

            return $new;
        });
    }

    /** Files a new central item: first version, its own root. */
    public static function start(string $kind, array $row): int
    {
        self::mustWrite((int) $row['subject'], (int) $row['level']);
        $table = self::KINDS[$kind][0];
        $id = DB::table($table)->insertGetId($row + ['state' => 'draft', 'author' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table($table)->where('id', $id)->update(['root_id' => $id]);
        self::log($kind, $id, null, 'draft');

        return $id;
    }

    /** Changes a draft or returned item. */
    public static function change(string $kind, int $id, array $set): void
    {
        $row = self::find($kind, $id, true);
        self::mustWrite((int) $row->subject, (int) $row->level);
        app(Education::class)->check(self::editable($row), 'Only a draft or returned item can be changed. Make a new version of a published item.');
        self::mustWrite((int) ($set['subject'] ?? $row->subject), (int) ($set['level'] ?? $row->level));
        DB::table(self::KINDS[$kind][0])->where('id', $id)->update($set + ['updated_at' => now()]);
        self::log($kind, $id, $row->state, 'edited');
    }

    public static function name(string $kind, object $row): string
    {
        return $kind === 'question' ? (RichText::plain($row->body, 90) ?: 'Picture question') : $row->title;
    }
}
