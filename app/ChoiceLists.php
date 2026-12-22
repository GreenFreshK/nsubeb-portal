<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lists headquarters keeps and schools only choose from, so the figures can be compared. An entry is never deleted: one
 * that is removed is no longer offered, stays on the records that have it, and can be brought back.
 */
abstract class ChoiceLists
{
    const LISTS = []; // name of the list in the form => type in the catalog

    const PAGE = '/';

    const WORD = 'reason';

    const AUDIT = 'choice.list';

    const POSITION = 0; // of an entry that is added

    public function __construct(protected Education $e) {}

    /** More columns for a new entry. */
    protected function marks(string $type): array
    {
        return [];
    }

    /** Stops a change to an entry the portal itself depends on. */
    protected function allowed(object $row, string $action): void {}

    public function save(Request $r)
    {
        abort_unless(Ops::root('references.manage'), 403);
        $d = $r->validate(['action' => 'required|in:add,rename,remove,restore', 'list' => 'required|in:'.implode(',', array_keys(static::LISTS)), 'id' => 'required_unless:action,add|integer',
            'names' => 'required_if:action,add|nullable|string|max:1000', 'name' => 'required_if:action,rename|nullable|string|max:120'], ['names.required_if' => 'Write a '.static::WORD.'.', 'name.required_if' => 'Write the '.static::WORD.'.']);
        $type = static::LISTS[$d['list']];
        $message = DB::transaction(function () use ($d, $type) {
            $all = DB::table('catalog')->where('type', $type)->lockForUpdate()->get();
            if ($d['action'] === 'add') {
                return $this->add($type, $all, (string) $d['names']);
            }
            $row = $all->firstWhere('id', (int) $d['id']);
            abort_unless($row, 404);
            $this->allowed($row, $d['action']);
            $change = match ($d['action']) {
                'rename' => ['name' => $this->tidy((string) $d['name'])], 'remove' => ['active' => 0], 'restore' => ['active' => 1]
            };
            $this->e->check($d['action'] !== 'rename' || ! $all->contains(fn ($x) => $x->id !== $row->id && mb_strtolower($x->name) === mb_strtolower($change['name'])), 'This '.static::WORD.' is already in the list.');
            $this->write($row->id, $change);

            return match ($d['action']) {
                'rename' => "$row->name is now {$change['name']}.", 'remove' => "$row->name is no longer offered.", 'restore' => "$row->name is offered again."
            };
        });

        return redirect(static::PAGE.'#'.$d['list'])->with('status', $message);
    }

    /** What stands between two new names. */
    protected function splitter(string $type): string
    {
        return '/[,;\n\r]+/';
    }

    private function add(string $type, $all, string $names): string
    {
        $new = collect(preg_split($this->splitter($type), $names))->filter(fn ($n) => trim($n) !== '')->map(fn ($n) => $this->tidy($n))->unique(fn ($n) => mb_strtolower($n))->values();
        $this->e->check($new->isNotEmpty(), 'Write a '.static::WORD.'.');
        $n = 0;
        foreach ($new as $name) {
            $old = $all->first(fn ($x) => mb_strtolower($x->name) === mb_strtolower($name));
            if ($old) {
                // One that was removed comes back instead of being made twice.
                if (! $old->active) {
                    $this->write($old->id, ['active' => 1]);
                    $n++;
                }

                continue;
            }
            $base = $code = $type.'-'.(trim(Str::limit(Str::slug($name), 40, ''), '-') ?: 'entry');
            for ($i = 2; DB::table('catalog')->where('code', $code)->exists(); $i++) {
                $code = "$base-$i";
            }
            $this->write((int) DB::table('catalog')->insertGetId(['type' => $type, 'code' => $code, 'name' => $name, 'position' => static::POSITION] + $this->marks($type) + ['eligible' => 0]), []);
            $n++;
        }
        $this->e->check($n, 'Already in the list.');

        return $n.' '.Str::plural(static::WORD, $n).' added. Schools can choose '.($n === 1 ? 'it' : 'them').' now.';
    }

    /** Changes a reason and keeps what it was, as the Configuration Centre does. */
    private function write(int $id, array $change): void
    {
        $before = DB::table('catalog')->find($id);
        $change && DB::table('catalog')->where('id', $id)->update($change);
        $after = DB::table('catalog')->find($id);
        DB::table('definition_versions')->insert(['field_id' => $id, 'definition' => json_encode($after), 'officer' => auth()->id(), 'created_at' => now()]);
        Registry::audit(static::AUDIT, ['before' => $change ? $before : null, 'after' => $after]);
    }

    private function tidy(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        $this->e->check(preg_match("/^[\p{L}0-9][\p{L}\p{M}0-9 ',().\/&-]{1,79}$/u", $name), 'A '.static::WORD.' has 2 to 80 letters or numbers.');

        return Str::ucfirst($name);
    }
}
