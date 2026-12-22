<?php

use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = DB::selectOne('select database() as db, @@datadir as dir, @@port as port');
if (! app()->environment('local') || $db->db !== 'nsubebdev' || realpath($db->dir) !== realpath(storage_path('phase5-db')) || $db->port != 3387) {
    exit(2);
}
$actor = App\Models\User::whereEmail('platform@example.invalid')->firstOrFail();
auth()->setUser($actor);
function measure($label, $fn)
{
    $start = hrtime(true);
    $v = $fn();
    echo $label.' '.round((hrtime(true) - $start) / 1e6, 2).' ms / '.$v.PHP_EOL;
}
$admin = app(App\Http\EducationAdmin::class);
DB::beginTransaction();
try {
    $unit = DB::table('units')->where('code', 'DEV-A1')->first();
    $ref = DB::table('catalog')->pluck('id', 'code');
    $ids = implode(',', array_map(fn ($code) => $ref[$code], ['category-permanent-teaching', 'designation-class-teacher', 'work-teaching', 'appointment-regular', 'employment-active', 'group-permanent']));
    foreach ([100, 1000] as $n) {
        $from = $n === 100 ? 0 : 100;
        DB::statement("insert into units(name,code,kind,parent_id,lga_id,classification_id) select concat('Practice ',seq),concat('PERF-',seq),'school',$unit->parent_id,$unit->lga_id,$unit->classification_id from seq_1_to_$n where seq>$from");
        foreach (['staff' => 20, 'learner' => 100] as $kind => $multiple) {
            $max = $multiple * $n;
            $min = $multiple * $from;
            DB::statement("insert into people(kind,identifier,first_name,surname,gender,birth) select '$kind',concat('BENCH-$kind-',seq),'Sample',concat('Person',seq),".$ref['gender-male'].",'2000-01-01' from seq_1_to_$max where seq>$min");
            [$t,$col,$val] = $kind === 'staff' ? ['postings', 'posting', $ref['posting-initial']] : ['enrolments', 'enrolment,admission', $ref['enrolment-enrolled'].',p.identifier'];
            $join = " from seq_1_to_$max s join people p on p.identifier=concat('BENCH-$kind-',s.seq) join units u on u.code=concat('PERF-',ceil(s.seq/$multiple)) where s.seq>$min";
            DB::statement("insert into $t(person_id,unit_id,officer,starts,$col) select p.id,u.id,$actor->id,'2026-01-01',$val".$join);
            if ($kind === 'staff') {
                DB::statement("insert into appointments(person_id,unit_id,officer,starts,appointed,category,designation,work,appointment,employment,group_id,snapshot) select p.id,u.id,$actor->id,'2026-01-01','2025-12-01',$ids,'{}'".$join);
            }
            $page=$admin::ordered($admin->listing($kind,new Illuminate\Http\Request),$kind)->limit(20);
if($max===100000)foreach($page->explain() as $plan)echo "$plan->table $plan->key $plan->rows $plan->Extra\n";
measure("$max $kind page", fn () => $admin::ordered($admin->listing($kind,new Illuminate\Http\Request),$kind)->limit(20)->get()->count());
            measure("$max $kind search", fn () => $admin->listing($kind, Illuminate\Http\Request::create('/', 'GET', ['q' => "BENCH-$kind-$max"]))->count());
            $dim = $kind === 'staff' ? 'a.category' : 'p.gender';
            measure("$max $kind distribution", fn () => $admin->listing($kind, new Illuminate\Http\Request)->select($dim)->selectRaw('count(*) as n')->groupBy($dim)->get()->sum('n'));
        }
    }
} finally {
    DB::rollBack();
}
