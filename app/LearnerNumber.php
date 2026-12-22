<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Learner user IDs (owner decision, 19 December 2026): STU/2026/LAF-LEP/00001.
 *
 * 2026 is the year the learner was admitted, LAF the local government and LEP the school's own code, unique in the state.
 * The last number counts every learner the school has ever admitted: it starts at 00001, goes on through the years
 * without starting again, and grows past 99999. It is never given twice. The learner signs in with this ID and keeps it
 * in every class and school. The admission number is another number, which the school may add itself.
 */
class LearnerNumber
{
    const PREFIX = 'STU';

    // Local governments by their code in the lgas table. Any other is the first three letters of its code.
    const LGAS = ['karu' => 'KRU', 'nasarawa-eggon' => 'NEG'];

    // Words in many school names, which say nothing about which school it is.
    const COMMON = ['PRIMARY', 'SCHOOL', 'SCHOOLS', 'NURSERY', 'JUNIOR', 'SENIOR', 'SECONDARY', 'GOVERNMENT', 'GOVT', 'LGEA', 'LEA', 'UBE', 'ECCE', 'ECCDE', 'AND', 'OF', 'THE'];

    /** The school's short code, made from its name the first time it is needed. */
    public static function code(int $unit): string
    {
        return DB::table('school_numbers')->where('unit_id', $unit)->value('code') ?? self::assign($unit);
    }

    private static function assign(int $unit): string
    {
        $name = DB::table('units')->where(['id' => $unit, 'kind' => 'school'])->value('name');
        abort_unless($name, 422, 'Learner IDs are only for schools.');
        $taken = DB::table('school_numbers')->pluck('code')->flip();
        foreach (self::candidates($name) as $code) {
            // insertOrIgnore: another request may take the same code, or make this school's, at the same moment.
            if (! isset($taken[$code]) && ! self::used($code) && (DB::table('school_numbers')->insertOrIgnore(['unit_id' => $unit, 'code' => $code]) || DB::table('school_numbers')->where('unit_id', $unit)->exists())) {
                return DB::table('school_numbers')->where('unit_id', $unit)->value('code');
            }
        }
        abort(500, 'No free school code is left.');
    }

    /** Three-letter codes for a name, the best first: Central Pilot, New Karu gives CPN. */
    private static function candidates(string $name): \Generator
    {
        $all = preg_split('/[^A-Z]+/', str_replace("'", '', strtoupper(\Illuminate\Support\Str::ascii($name))), -1, PREG_SPLIT_NO_EMPTY) ?: ['SCH'];
        $words = array_values(array_diff($all, self::COMMON)) ?: $all;
        $letters = implode('', $words);
        $first = $letters[0];
        $best = match (true) {
            count($words) > 2 => $words[0][0].$words[1][0].$words[2][0],
            count($words) === 2 => $words[0][0].substr($words[1], 0, 2),
            default => substr($letters, 0, 3),
        };
        if (strlen($best) === 3) {
            yield $best;
        }
        for ($i = 1; $i < strlen($letters); $i++) {
            for ($j = $i + 1; $j < strlen($letters); $j++) {
                yield $first.$letters[$i].$letters[$j];
            }
        }
        foreach (array_unique([$first, ...range('A', 'Z')]) as $a) {
            foreach (range('A', 'Z') as $b) {
                foreach (range('A', 'Z') as $c) {
                    yield $a.$b.$c;
                }
            }
        }
    }

    /** Whether a learner or staff ID with this code was ever given, so a code given up by one school never reaches another. */
    private static function used(string $code): bool
    {
        return DB::table('people')->where(fn ($q) => $q->where('identifier', 'like', self::PREFIX."/%-$code/%")->orWhere('identifier', 'like', self::PREFIX."/%/$code/%")->orWhere('identifier', 'like', StaffNumber::PREFIX."/%-$code/%")->orWhere('identifier', 'like', StaffNumber::PREFIX."/%/$code/%"))->exists();
    }

    /** The place part of an ID: LAF-LEP. */
    public static function place(int $unit): string
    {
        $lga = DB::table('units as u')->leftJoin('units as o', 'o.id', 'u.parent_id')->join('lgas as l', 'l.id', DB::raw('coalesce(u.lga_id, o.lga_id)'))->where('u.id', $unit)->value('l.code');

        return ($lga ? (self::LGAS[$lga] ?? strtoupper(substr(preg_replace('/[^a-z]/', '', $lga), 0, 3))).'-' : '').self::code($unit);
    }

    /** The next ID of a school, for a learner admitted on the day. */
    public static function next(int $unit, string $day): string
    {
        $place = self::place($unit);
        // One statement, so two officers admitting at once never get the same number.
        DB::update('update school_numbers set last = last_insert_id(last + 1) where unit_id = ?', [$unit]);

        return self::format($day, $place, (int) DB::selectOne('select last_insert_id() as n')->n);
    }

    private static function format(string $day, string $place, int $number): string
    {
        return self::PREFIX.'/'.substr($day, 0, 4)."/$place/".str_pad($number, 5, '0', STR_PAD_LEFT);
    }

    /** What a learner admitted today will get. Nothing is used up. */
    public static function preview(int $unit): string
    {
        return self::format(today()->toDateString(), self::place($unit), 1 + (int) DB::table('school_numbers')->where('unit_id', $unit)->value('last'));
    }

    /** Headquarters changes a school's short code. IDs already given stay as they are. */
    public function save(Request $r, int $unit)
    {
        abort_unless(Ops::root('school.edit') && DB::table('units')->where(['id' => $unit, 'kind' => 'school'])->exists(), 403);
        $r->merge(['code' => strtoupper(trim((string) $r->input('code')))]);
        $code = $r->validate(['code' => 'required|regex:/^[A-Z0-9]{2,5}$/D'], ['code.regex' => 'The school code is 2 to 5 letters or numbers.'])['code'];
        $old = self::code($unit);
        if ($code !== $old) {
            $e = app(Education::class);
            $e->check(! DB::table('school_numbers')->where('code', $code)->exists(), "Another school already has the code $code.");
            $e->check(! self::used($code), "The code $code is already part of learner IDs, so it cannot be given to a school again.");
            DB::table('school_numbers')->where('unit_id', $unit)->update(['code' => $code]);
            Registry::audit('school.code_changed', ['unit' => $unit, 'from' => $old, 'to' => $code]);
        }

        return redirect("/registry/school/$unit")->with('status', "The school code is $code. New learner IDs use it.");
    }
}
