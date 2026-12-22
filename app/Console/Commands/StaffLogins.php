<?php

namespace App\Console\Commands;

use App\StaffLogin;
use App\StaffRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * User IDs and logins for staff who were there before the portal made them (owner request, 20 December 2026). The Staff
 * logins page does the same for one school. With --sample the records of sample staff are filled in with made-up details,
 * some only partly, so the pages have something to show. A record somebody has begun is never touched.
 */
class StaffLogins extends Command
{
    protected $signature = 'nsubeb:staff-logins {--sample : Also fill in made-up details for sample staff (development only)}';

    protected $description = 'Give staff without one a user ID and a login';

    public function handle(): int
    {
        if ($this->option('sample') && ($why = DemoSeed::guardEnvironment())) {
            $this->error($why);

            return 1;
        }
        $n = DB::transaction(fn () => StaffLogin::backfill());
        $this->info("$n logins made.");
        // How complete each record is, for the directory.
        DB::table('people as p')->leftJoin('staff_details as d', 'd.person_id', 'p.id')->where('p.kind', 'staff')->whereNull('p.archived_at')->whereNull('d.person_id')->pluck('p.id')->each(fn ($id) => StaffRecord::measure((int) $id));
        if ($this->option('sample')) {
            $this->info(DB::transaction(fn () => self::sample()).' sample records filled in.');
        }

        return 0;
    }

    /** Made-up details, the same on every run. One in five stays empty and one in five is half done. */
    public static function sample(): int
    {
        $list = fn (string $type) => DB::table('catalog')->where(['type' => $type, 'active' => 1])->orderBy('position')->orderBy('id')->get(['id', 'code', 'name', 'eligible', 'mandatory', 'section']);
        [$highest, $higher, $teaching, $areas, $ranks, $grades, $employers, $religions] = array_map($list, ['staff_qualification', 'higher_degree', 'teaching_qualification', 'specialization', 'staff_rank', 'grade_level', 'employer', 'religion']);
        // Most teachers hold an NCE or a first degree with a teaching qualification.
        $common = array_values(array_filter(array_map(fn ($code) => $highest->firstWhere('code', 'staff_qualification-'.$code), ['nce', 'nce', 'nce', 'first-degree-with-teaching-qualification', 'first-degree-with-teaching-qualification', 'higher-degree-with-teaching-qualification', 'hnd-with-teaching-qualification', 'first-degree-without-teaching-qualification', 'diploma-in-education'])));
        $subjects = $list('subject')->take(16)->values();
        $areasOf = config('nigeria.states');
        $states = ['Nasarawa', 'Nasarawa', 'Nasarawa', 'Benue', 'Plateau', 'Kaduna', 'Kogi'];
        $people = DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->join('units as u', 'u.id', 'h.unit_id')->join('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))->join('catalog as w', 'w.id', 'a.work')
            ->leftJoin('users as s', 's.id', 'p.user_id')->leftJoin('staff_details as d', 'd.person_id', 'p.id')->where(['p.kind' => 'staff', 'u.active' => 1])->whereIn('u.kind', ['school', ...\App\OfficeStaff::KINDS])->where('p.extra', 'like', '%"sample":true%')->whereNull('p.archived_at')->whereNull('d.updated_at')
            // The sample people who sign in with an email address fill in their own.
            ->whereNull('s.email')->orderBy('p.id')->get(['p.id', 'p.birth', 'u.name as school', 'u.kind', 'w.eligible as teaches']);
        $done = 0;
        foreach ($people as $p) {
            $i = (int) $p->id; // not the place in the list, which changes between runs
            if ($i % 5 === 4 || ! $common) {
                continue;
            }
            $state = $states[$i % count($states)];
            $lga = $areasOf[$state][($i * 7) % count($areasOf[$state])];
            DB::table('people')->where('id', $p->id)->update(['phone' => '0800'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'address' => ($i % 90 + 1).' Sample Street, '.$lga, 'origin' => "$lga, $state", 'religion' => $religions[$i % max(1, $religions->count())]->id ?? null]);
            $d = ['person_id' => $p->id, 'state' => $state, 'lga' => $lga, 'created_at' => now(), 'updated_at' => now()];
            if ($i % 5 !== 3) {
                $q = $p->teaches ? $common[$i % count($common)] : $highest->firstWhere('code', $i % 2 ? 'staff_qualification-nd' : 'staff_qualification-ond');
                $boss = $employers->firstWhere('code', $p->kind === 'school' ? ['employer-subeb', 'employer-lgea', 'employer-subeb', 'employer-pta', 'employer-subeb', 'employer-volunteer'][$i % 6] : ($p->kind === 'hq' ? 'employer-subeb' : 'employer-lgea'));
                $first = min(today()->subYears(3)->toDateString(), ((int) substr((string) ($p->birth ?: '1985-01-01'), 0, 4) + 24 + $i % 6).'-0'.($i % 9 + 1).'-15');
                $d += ['highest' => $q?->id, 'higher_type' => $q?->section === 'higher' ? $higher[$i % $higher->count()]->id : null, 'specialization' => $areas[($i * 3) % $areas->count()]->id, 'employer' => $boss?->id, 'first_place' => $p->school, 'first_appointed' => $first]
                    + ($boss?->eligible ? ['grade' => $grades[6 + $i % 6]->id ?? null, 'rank' => $ranks[$p->teaches ? $i % 6 : min(15 + $i % 4, $ranks->count() - 1)]->id, 'confirmed_on' => date('Y-m-d', strtotime("$first +2 years")), 'promoted_on' => $i % 3 ? date('Y-m-d', strtotime("$first +3 years")) : null] : []);
                $choices = [];
                if ($q?->mandatory) {
                    $choices[] = $teaching[$i % 2 ? 1 : 3]->id ?? $teaching->first()?->id;
                } elseif ($q?->eligible && ($same = $teaching->firstWhere('name', $q->name))) {
                    $choices[] = $same->id;
                }
                if ($p->teaches) {
                    array_push($choices, $subjects[$i % $subjects->count()]->id, $subjects[($i + 5) % $subjects->count()]->id);
                }
                DB::table('staff_choices')->insertOrIgnore(array_map(fn ($c) => ['person_id' => $p->id, 'choice' => $c], array_unique(array_filter($choices))));
            }
            DB::table('staff_details')->updateOrInsert(['person_id' => $p->id], $d);
            StaffRecord::measure((int) $p->id);
            $done++;
        }

        return $done;
    }
}
