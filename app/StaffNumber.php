<?php

namespace App;

use Illuminate\Support\Facades\DB;

/**
 * Staff user IDs (owner request, 20 December 2026), made like the learners' (App\LearnerNumber): STF/2026/LAF-LEP/00001.
 * 2026 is the year the person was added, LAF-LEP the school. Staff have their own count in each school. The ID is never
 * given twice and never changes, also not after a transfer. The file number is another number (people.official).
 */
class StaffNumber
{
    const PREFIX = 'STF';

    /** LAF-LEP for a school, LAF-LGEA for a local government's office, HQ for any other office. */
    private static function place(int $unit): string
    {
        $u = DB::table('units as u')->leftJoin('lgas as l', 'l.id', 'u.lga_id')->where('u.id', $unit)->first(['u.kind', 'l.code']);

        return match ($u->kind) {
            'school' => LearnerNumber::place($unit),
            'lgea' => ($u->code ? (LearnerNumber::LGAS[$u->code] ?? strtoupper(substr(preg_replace('/[^a-z]/', '', $u->code), 0, 3))).'-' : '').'LGEA',
            default => 'HQ',
        };
    }

    private static function format(string $day, string $place, int $number): string
    {
        return self::PREFIX.'/'.substr($day, 0, 4)."/$place/".str_pad($number, 5, '0', STR_PAD_LEFT);
    }

    public static function next(int $unit, string $day): string
    {
        $place = self::place($unit);
        DB::table('staff_numbers')->insertOrIgnore(['unit_id' => $unit, 'last' => 0]);
        do {
            // One statement, so two officers never get the same number. Offices can share a place, so the ID is also looked up.
            DB::update('update staff_numbers set last = last_insert_id(last + 1) where unit_id = ?', [$unit]);
            $id = self::format($day, $place, (int) DB::selectOne('select last_insert_id() as n')->n);
        } while (DB::table('people')->where('identifier', $id)->exists());

        return $id;
    }

    /** What the next person added today will get. Nothing is used up. */
    public static function preview(int $unit): string
    {
        return self::format(today()->toDateString(), self::place($unit), 1 + (int) DB::table('staff_numbers')->where('unit_id', $unit)->value('last'));
    }
}
