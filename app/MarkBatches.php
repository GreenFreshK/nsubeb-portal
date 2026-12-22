<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Marks read from an Excel file or a scanned sheet, waiting for the teacher. The preview compares them with what is in
 * the portal now. Saving is refused while anything the teacher must look at is open, and when marks changed after the
 * preview was made the teacher sees the new comparison first. Every saved mark keeps the number of its batch.
 */
class MarkBatches
{
    public function __construct(private Education $e) {}

    public static function make(object $sheet, ?int $subject, string $method, array $payload, ?string $file, string $name, int $size): int
    {
        $payload['seen'] = self::stamp($sheet->id, array_unique(array_column($payload['cells'] ?? [], 's')) ?: [$subject]);
        $id = DB::table('mark_batches')->insertGetId(['sheet_id' => $sheet->id, 'subject' => $subject, 'method' => $method, 'state' => 'preview', 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'file_id' => $file,
            'name' => mb_substr($name, 0, 160), 'size' => $size, 'officer' => auth()->id(), 'created_at' => now()]);
        Registry::audit('marks.batch', ['batch' => $id, 'sheet' => $sheet->id, 'subject' => $subject, 'method' => $method, 'size' => $size]);

        return $id;
    }

    /** Changes whenever a mark of these subjects changes. */
    private static function stamp(int $sheet, array $subjects): string
    {
        return md5(DB::table('scores')->where('sheet_id', $sheet)->whereIn('subject', $subjects)->orderBy('id')->get(['person_id', 'subject', 'component', 'score', 'absent', 'exempt'])->toJson());
    }

    private function open(int $id): array
    {
        $b = DB::table('mark_batches')->find($id);
        abort_unless($b, 404);
        $sheet = DB::table('result_sheets')->find($b->sheet_id);
        $class = Ops::classAllowed('results.enter', $sheet->class_id);
        $mine = Results::mySubjects($class)->pluck('id')->all();
        $payload = json_decode($b->payload, true);
        $subjects = $b->subject ? [(int) $b->subject] : array_values(array_unique(array_column($payload['cells'], 's')));
        abort_if(array_diff($subjects, $mine), 403);

        return [$b, $sheet, $class, $payload, $subjects];
    }

    /** Each mark beside what is stored: new, changed, unchanged or refused. [subject => [person => [component => ...]]] and counts. */
    public static function compare(object $class, object $sheet, array $cells): array
    {
        $scheme = Results::scheme($sheet);
        $parts = collect($scheme['components'])->keyBy('code');
        $decimals = Marks::decimals($class->unit_id);
        $term = DB::table('catalog')->find($sheet->term_id);
        $roster = Marks::roster($class, $term)->keyBy('id');
        $offered = LearnerOptions::offered($class, $roster);
        $names = DB::table('catalog')->whereIn('id', array_unique(array_column($cells, 's')))->pluck('name', 'id');
        $now = DB::table('scores')->where('sheet_id', $sheet->id)->get()->keyBy(fn ($x) => "$x->subject-$x->person_id-$x->component");
        $grid = [];
        $count = ['new' => 0, 'changed' => 0, 'same' => 0, 'invalid' => 0];
        foreach ($cells as $x) {
            $old = Marks::show($now["{$x['s']}-{$x['p']}-{$x['c']}"] ?? null);
            [$state, $t, $problem] = Marks::parse($x['v'], (float) ($parts[$x['c']]['max'] ?? 0), $decimals);
            $new = ['absent' => 'A', 'exempt' => 'X', 'missing' => ''][$state] ?? ($t === null ? $x['v'] : Marks::num($t / 10));
            if (! $roster->has($x['p'])) {
                $problem = 'is for a learner who is not in this class now';
            } elseif (! in_array($x['s'], $offered[$x['p']], true)) {
                $problem = 'is for a learner who does not offer '.$names[$x['s']];
            }
            $kind = $problem ? 'invalid' : ($new === $old ? 'same' : ($old === '' ? 'new' : 'changed'));
            $count[$kind]++;
            $grid[$x['s']][$x['p']][$x['c']] = ['kind' => $kind, 'old' => $old, 'new' => $new, 'why' => $problem];
        }

        return [$grid, $count, $roster, $scheme, $names];
    }

    public function show(int $id)
    {
        [$b, $sheet, $class, $payload] = $this->open($id);
        $term = DB::table('catalog')->find($sheet->term_id);
        $base = ['b' => $b, 'sheet' => $sheet, 'class' => $class, 'term' => $term, 'back' => "/marks?class=$class->id&term=$term->id".($b->subject ? "&subject=$b->subject" : ''), 'subject' => $b->subject ? DB::table('catalog')->find($b->subject) : null];
        if ($b->method === 'ai-scan') {
            return app(MarksScan::class)->preview($base, $payload);
        }
        [$grid, $count, $roster, $scheme, $names] = self::compare($class, $sheet, $payload['cells']);

        return view('marks.batch', $base + compact('grid', 'count', 'roster', 'scheme', 'names') + ['problems' => $payload['problems'] ?? []]);
    }

    public function save(Request $r, int $id)
    {
        [$b, $sheet, $class, $payload, $subjects] = $this->open($id);
        $d = $r->validate(['action' => 'required|in:confirm,discard']);
        $back = "/marks?class=$class->id&term=$sheet->term_id".($b->subject ? "&subject=$b->subject" : '');
        $this->e->check($b->state === 'preview', 'This upload has already been '.($b->state === 'confirmed' ? 'saved' : 'discarded').'.');
        if ($d['action'] === 'discard') {
            DB::table('mark_batches')->where(['id' => $id, 'state' => 'preview'])->update(['state' => 'discarded', 'closed_at' => now()]);
            Registry::audit('marks.batch_discarded', ['batch' => $id]);

            return redirect($back)->with('status', 'Nothing was saved. The upload was discarded.');
        }
        if ($b->method === 'ai-scan') {
            $payload['cells'] = app(MarksScan::class)->checked($r, $class, $sheet, (int) $b->subject, $payload);
        }
        $stamp = self::stamp($sheet->id, $subjects);
        if ($b->method === 'excel' && $stamp !== $payload['seen']) {
            $payload['seen'] = $stamp;
            DB::table('mark_batches')->where('id', $id)->update(['payload' => json_encode($payload)]);

            return redirect("/marks/batch/$id")->withErrors(['marks' => 'Marks of this class were changed after you uploaded the file. The comparison below is up to date. Check it, then save.']);
        }
        $n = DB::transaction(function () use ($id, $b, $sheet, $class, $payload) {
            $taken = DB::table('mark_batches')->where(['id' => $id, 'state' => 'preview'])->update(['state' => 'confirmed', 'closed_at' => now()]);
            $this->e->check($taken === 1, 'This upload has already been saved.');
            $sheet = DB::table('result_sheets')->lockForUpdate()->find($sheet->id);
            [$grid] = self::compare($class, $sheet, $payload['cells']);
            $n = 0;
            foreach ($grid as $s => $people) {
                $input = [];
                foreach ($people as $p => $cells) {
                    foreach ($cells as $c => $x) {
                        in_array($x['kind'], ['new', 'changed'], true) && $input[$p][$c] = $x['new'];
                    }
                }
                $n += $input ? Marks::write($class, $sheet, (int) $s, $input, $b->method, $id)['changed'] : 0;
            }
            DB::table('mark_batches')->where('id', $id)->update(['saved' => $n, 'payload' => json_encode($payload)]);

            return $n;
        });
        Registry::audit('marks.batch_saved', ['batch' => $id, 'marks' => $n]);

        return redirect($back)->with('status', $n ? "$n mark(s) saved as a draft." : 'Every mark was already in the portal. Nothing was changed.');
    }

    /** The scanned sheet, kept as evidence. */
    public function image(int $id)
    {
        [$b] = $this->open($id);

        return PrivateFiles::send(PrivateFiles::find($b->file_id, 'mark-sheet'));
    }
}
