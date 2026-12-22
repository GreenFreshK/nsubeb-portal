<?php

namespace App\Seeding;

use App\Console\Commands\DemoSeed;
use App\Education;
use App\OfficeStaff;
use Illuminate\Support\Facades\DB;

/**
 * Sample management staff: invented people in the departments of headquarters and of every LGEA. An office that has
 * somebody already is left alone. Headquarters gets no sample directors, so nobody mistakes one for a real director.
 */
class OfficeSeed
{
    const HEADQUARTERS = ['Deputy Director', 'Principal Officer', 'Clerical Officer'];

    // Department (place in the list) => designations, for an LGEA.
    const LGEA = [['Education Secretary', 'Confidential Secretary'], ['Head of Department'], ['Head of Department', 'Accountant'], ['Head of Department', 'School Supervisor'], ['EMIS Officer'], ['Social Mobilization Officer']];

    public function __construct(private \Closure $as, private object $officer) {}

    public static function count(): int
    {
        return DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->join('units as u', 'u.id', 'h.unit_id')->whereIn('u.kind', OfficeStaff::KINDS)
            ->where('p.extra', 'like', '%"sample":true%')->whereNull('p.archived_at')->count();
    }

    /** @param int|null $lgeas how many LGEAs to fill, all when left out */
    public function run(?int $lgeas = null): void
    {
        $offices = DB::table('units')->whereIn('kind', OfficeStaff::KINDS)->where('active', 1)->orderByRaw("kind = 'hq' desc")->orderBy('name')->get();
        $seat = 0;
        foreach ($offices->take($lgeas === null ? 99 : $lgeas + 1) as $office) {
            $departments = OfficeStaff::departments($office->kind)->values();
            foreach ($departments as $i => $department) {
                $posts = $office->kind === 'hq' ? ($i < 2 || $i > 11 ? ['Administrative Officer'] : self::HEADQUARTERS) : (self::LGEA[$i] ?? []);
                $rows = [];
                foreach ($posts as $post) {
                    $rows[] = self::person($seat++, $post, count($rows) + 1);
                }
                if ($rows && ! DB::table('postings')->where(['unit_id' => $office->id, 'department' => $department->id])->exists()) {
                    ($this->as)($this->officer);
                    foreach ((new OfficeStaff(app(Education::class)))->load($office, $department, $rows) as $id) {
                        DB::table('people')->where('id', $id)->update(['extra' => json_encode(['sample' => true])]);
                    }
                }
            }
        }
    }

    private static function person(int $n, string $post, int $line): array
    {
        $female = $n % 5 < 2;
        $first = $female ? DemoSeed::FEMALE : DemoSeed::MALE;
        $surnames = DemoSeed::SURNAMES;

        return ['line' => $line, 'first_name' => $first[($n * 7 + 3) % count($first)], 'middle_name' => '', 'surname' => $surnames[($n * 11 + 5) % count($surnames)], 'gender' => $female ? 'female' : 'male', 'religion' => $n % 2 ? 'christianity' : 'islam',
            'birth' => sprintf('%02d/%02d/%d', $n % 27 + 1, $n % 12 + 1, 1968 + $n % 24), 'designation' => $post];
    }
}
