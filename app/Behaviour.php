<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Behaviour and comments (/standards/behaviour): affective and psychomotor skills, the rating key and the comment bank.
 * HQ adds one or many of each at a time. A change is used at once; old sessions are locked by Results::lockOld.
 * Skills and ratings are catalog rows. The comment bank is one definition whose versions are its history.
 */
class Behaviour
{
    const FAMILY = 'comment_bank';

    const CODE = 'standard';

    const RIGHT = 'formats.manage';

    // Teachers type ratings as one digit or 10, and the report card has room for no more.
    const MAX_RATING = 10;

    const MAX_ROWS = 30;

    const MAX_COMMENTS = 100;

    public function __construct(private Education $e) {}

    // ---- Reading -------------------------------------------------------------------------------------------

    /** The comment bank in use, or null before the first comment. */
    public static function bank(): ?object
    {
        return Standards::published(self::FAMILY, self::CODE);
    }

    /** Comments in the bank, best averages first: key, min, max (null for any average), teacher, head. */
    public static function comments(): array
    {
        $bank = self::bank();
        $rows = $bank ? json_decode($bank->body, true)['bands'] : [];
        foreach ($rows as $i => $c) {
            $rows[$i] += ['key' => $i + 1, 'min' => null, 'max' => null, 'teacher' => '', 'head' => ''];
        }
        usort($rows, fn ($a, $b) => [$b['min'] ?? -1, $a['key']] <=> [$a['min'] ?? -1, $b['key']]);

        return $rows;
    }

    /** Ready comments for a learner. $kind is teacher or head; $average is in tenths, null when there is none yet. */
    public static function suggestions(array $comments, string $kind, ?int $average): array
    {
        $fits = fn ($c) => $average === null || $c['min'] === null || ($average * 10 >= (int) round($c['min'] * 100) && $average * 10 <= (int) round($c['max'] * 100));

        return array_values(array_unique(array_filter(array_map(fn ($c) => $fits($c) ? $c[$kind] : '', $comments))));
    }

    /** Highest rating teachers can give: the highest value in the rating key. */
    public static function scale(): int
    {
        return min(self::MAX_RATING, (int) (DB::table('catalog')->where(['type' => 'behaviour_rating', 'active' => 1])->max('position') ?: 5));
    }

    // ---- Saving --------------------------------------------------------------------------------------------

    public function save(Request $r, string $action): string
    {
        Impersonation::guard('standards.behaviour');

        return match ($action) {
            'traits' => $this->addTraits($r),
            'trait' => $this->editTrait($r),
            'traits-delete' => $this->deleteTraits($r),
            'ratings' => $this->addRatings($r),
            'rating' => $this->editRating($r),
            'comments' => $this->addComments($r),
            'comment' => $this->editComment($r),
            'comments-delete' => $this->deleteComments($r),
            default => abort(404),
        };
    }

    /** Adds one or many skills to a domain: parent_id, name[]. Blank rows are skipped. */
    private function addTraits(Request $r): string
    {
        $d = $r->validate(['parent_id' => 'required|integer|exists:catalog,id,type,behaviour_domain', 'name' => 'required|array|max:'.self::MAX_ROWS, 'name.*' => 'nullable|string|max:60']);
        $names = array_values(array_filter(array_map(fn ($n) => trim((string) $n), $d['name']), fn ($n) => $n !== ''));
        $this->e->check((bool) $names, 'Enter at least one skill.');
        $domain = DB::table('catalog')->lockForUpdate()->find($d['parent_id']);
        $next = (int) DB::table('catalog')->where(['type' => 'behaviour', 'parent_id' => $domain->id])->max('position');
        foreach ($names as $name) {
            $this->unusedName($name, $domain);
            $row = ['type' => 'behaviour', 'code' => Standards::makeCode('behaviour-', $name), 'name' => $name, 'parent_id' => $domain->id, 'position' => min(99, ++$next), 'active' => 1];
            $id = DB::table('catalog')->insertGetId($row);
            Registry::audit('standards.behaviour', ['id' => $id, 'before' => null, 'after' => $row]);
        }
        $n = count($names);

        return "$n ".strtolower($domain->name).($n === 1 ? ' skill' : ' skills').' added.';
    }

    private function editTrait(Request $r): string
    {
        $d = $r->validate(['id' => 'required|integer', 'name' => 'required|string|max:60', 'parent_id' => 'required|integer|exists:catalog,id,type,behaviour_domain',
            'position' => 'required|integer|min:1|max:99', 'active' => 'required|boolean']);
        $old = DB::table('catalog')->where('type', 'behaviour')->lockForUpdate()->find($d['id']);
        abort_unless($old, 404);
        $row = ['name' => trim($d['name']), 'parent_id' => (int) $d['parent_id'], 'position' => (int) $d['position'], 'active' => (int) $d['active']];
        $this->unusedName($row['name'], DB::table('catalog')->find($row['parent_id']), $old->id);
        DB::table('catalog')->where('id', $old->id)->update($row);
        Registry::audit('standards.behaviour', ['id' => $old->id, 'before' => $old, 'after' => $row]);

        return "{$row['name']} saved.";
    }

    private function unusedName(string $name, object $domain, int $except = 0): void
    {
        $same = DB::table('catalog')->where(['type' => 'behaviour', 'parent_id' => $domain->id])->where('id', '!=', $except)->get(['name'])->contains(fn ($t) => mb_strtolower($t->name) === mb_strtolower($name));
        $this->e->check(! $same, "$name is already in $domain->name skills.");
    }

    /** Deletes the ticked skills together, or none of them when one is already on a report card. */
    private function deleteTraits(Request $r): string
    {
        $ids = $r->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer'], ['ids.required' => 'Tick at least one skill.'])['ids'];
        $rows = DB::table('catalog')->where('type', 'behaviour')->whereIn('id', $ids)->lockForUpdate()->get();
        $this->e->check($rows->isNotEmpty(), 'Those skills no longer exist.');
        $used = $rows->filter(fn ($t) => Standards::usage('catalog', $t))->pluck('name');
        $this->e->check($used->isEmpty(), $used->join(', ', ' and ').' cannot be deleted because learners have already been rated on '.($used->count() === 1 ? 'it' : 'them').'. Edit and make inactive instead. Nothing was deleted.');
        DB::table('catalog')->whereIn('id', $rows->pluck('id'))->delete();
        foreach ($rows as $row) {
            Registry::audit('standards.deleted', ['page' => 'behaviour', 'table' => 'catalog', 'row' => $row, 'owned' => []]);
        }

        return $rows->count().($rows->count() === 1 ? ' skill' : ' skills').' deleted.';
    }

    /** Adds one or many ratings: value[], label[]. */
    private function addRatings(Request $r): string
    {
        $d = $r->validate(['value' => 'required|array|max:'.self::MAX_RATING, 'value.*' => 'nullable|integer|min:1|max:'.self::MAX_RATING, 'label' => 'required|array', 'label.*' => 'nullable|string|max:40']);
        $added = 0;
        foreach ($d['value'] as $i => $value) {
            $label = trim((string) ($d['label'][$i] ?? ''));
            if (blank($value) && $label === '') {
                continue;
            }
            $this->e->check(! blank($value) && $label !== '', 'Rating #'.($i + 1).': enter both the value and what it means.');
            $old = DB::table('catalog')->where(['type' => 'behaviour_rating', 'code' => 'rating-'.(int) $value])->lockForUpdate()->first();
            $this->e->check(! $old || ! $old->active, "Rating $value is already in the key".($old ? " ($old->name)" : '').'. Edit it instead.');
            $row = ['type' => 'behaviour_rating', 'code' => 'rating-'.(int) $value, 'name' => $label, 'position' => (int) $value, 'active' => 1];
            $old ? DB::table('catalog')->where('id', $old->id)->update($row) : $id = DB::table('catalog')->insertGetId($row);
            Registry::audit('standards.behaviour_rating', ['id' => $old->id ?? $id, 'before' => $old, 'after' => $row]);
            $added++;
        }
        $this->e->check($added > 0, 'Enter at least one rating.');

        return $added.($added === 1 ? ' rating' : ' ratings').' added.';
    }

    /** Changes what a rating means. Its value stays, because learners have been rated with it. */
    private function editRating(Request $r): string
    {
        $d = $r->validate(['id' => 'required|integer', 'name' => 'required|string|max:40']);
        $old = DB::table('catalog')->where('type', 'behaviour_rating')->lockForUpdate()->find($d['id']);
        abort_unless($old, 404);
        DB::table('catalog')->where('id', $old->id)->update(['name' => trim($d['name'])]);
        Registry::audit('standards.behaviour_rating', ['id' => $old->id, 'before' => $old, 'after' => ['name' => trim($d['name'])]]);

        return "Rating $old->position saved.";
    }

    // ---- Comment bank --------------------------------------------------------------------------------------

    /** Adds one or many comments: min[], max[], teacher[], head[]. */
    private function addComments(Request $r): string
    {
        $d = $r->validate(['min' => 'array|max:'.self::MAX_ROWS, 'min.*' => 'nullable|string|max:8', 'max' => 'array', 'max.*' => 'nullable|string|max:8',
            'teacher' => 'required|array|max:'.self::MAX_ROWS, 'teacher.*' => 'nullable|string|max:300', 'head' => 'required|array|max:'.self::MAX_ROWS, 'head.*' => 'nullable|string|max:300'],
            ['teacher.*.max' => 'A comment can have at most 300 characters.', 'head.*.max' => 'A comment can have at most 300 characters.']);
        [$rows, $next] = $this->open($r);
        $added = 0;
        foreach (array_keys($d['teacher'] + $d['head']) as $i) {
            $row = [$d['min'][$i] ?? '', $d['max'][$i] ?? '', $d['teacher'][$i] ?? '', $d['head'][$i] ?? ''];
            if (! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $rows[] = $this->comment($row, 'Comment #'.($i + 1).': ') + ['key' => $next++];
            $added++;
        }
        $this->e->check($added > 0, 'Enter at least one comment.');
        $this->storeBank($rows, $next);

        return $added.($added === 1 ? ' comment' : ' comments').' added. Teachers can use '.($added === 1 ? 'it' : 'them').' now.';
    }

    private function editComment(Request $r): string
    {
        $d = $r->validate(['key' => 'required|integer', 'min' => 'nullable|string|max:8', 'max' => 'nullable|string|max:8', 'teacher' => 'nullable|string|max:300', 'head' => 'nullable|string|max:300']);
        [$rows, $next] = $this->open($r);
        $at = array_search((int) $d['key'], array_column($rows, 'key'), true);
        $this->e->check($at !== false, 'That comment no longer exists.');
        $rows[$at] = $this->comment([$d['min'] ?? '', $d['max'] ?? '', $d['teacher'] ?? '', $d['head'] ?? '']) + ['key' => (int) $d['key']];
        $this->storeBank($rows, $next);

        return 'Comment saved.';
    }

    private function deleteComments(Request $r): string
    {
        $keys = array_map('intval', $r->validate(['keys' => 'required|array', 'keys.*' => 'integer'], ['keys.required' => 'Tick at least one comment.'])['keys']);
        [$rows, $next] = $this->open($r);
        $left = array_filter($rows, fn ($c) => ! in_array($c['key'], $keys, true));
        $n = count($rows) - count($left);
        $this->e->check($n > 0, 'Those comments no longer exist.');
        $this->storeBank($left, $next);

        return $n.($n === 1 ? ' comment' : ' comments').' deleted. Comments already on report cards stay there.';
    }

    /** The comments now and the next free number. The screen sends the version it showed, so two officers cannot overwrite each other. */
    private function open(Request $r): array
    {
        DB::table('definitions')->where(['family' => self::FAMILY, 'code' => self::CODE])->lockForUpdate()->get(['id']);
        $bank = self::bank();
        $this->e->check(! $r->filled('base') || $r->integer('base') === (int) ($bank->id ?? 0), 'Someone else has just changed the comment bank. Check the comments below and try again.');
        $rows = self::comments();

        return [$rows, max(($bank ? json_decode($bank->body, true)['next'] ?? 0 : 0), $rows ? max(array_column($rows, 'key')) + 1 : 1)];
    }

    /** Validates one comment. $row is lowest average, highest average, class teacher, head teacher. */
    private function comment(array $row, string $at = ''): array
    {
        [$min, $max, $teacher, $head] = array_map(fn ($v) => trim((string) $v), $row);
        $this->e->check($teacher !== '' || $head !== '', $at.'write a comment for the class teacher, the head teacher or both.');
        if ($min === '' && $max === '') {
            return ['min' => null, 'max' => null, 'teacher' => $teacher, 'head' => $head];
        }
        $lo = Standards::hundredths($min);
        $hi = Standards::hundredths($max);
        $this->e->check($lo !== null && $hi !== null && $hi > $lo, $at.'enter a lowest and a higher average from 0 to 100, or leave both blank for any average.');

        return ['min' => $lo / 100, 'max' => $hi / 100, 'teacher' => $teacher, 'head' => $head];
    }

    private function storeBank(array $rows, int $next): void
    {
        $this->e->check(count($rows) <= self::MAX_COMMENTS, 'The comment bank can hold at most '.self::MAX_COMMENTS.' comments.');
        $id = Ops::draft(self::FAMILY, self::RIGHT, Standards::hq(), self::CODE, 'Comment bank', ['bands' => array_values($rows), 'next' => $next], today()->toDateString());
        Ops::transition(self::FAMILY, self::RIGHT, $id, 'publish');
    }
}
