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

$e = app(App\Education::class);
$unit = DB::table('units')->where('code', 'DEV-A1')->value('id');

[$script,$op,$prefix,$n]=$argv;
if(!preg_match('/^[a-f0-9]{12}$/D',$prefix))exit(2);
$marker=$prefix.$n;
$s=['first_name'=>'Parallel','surname'=>$prefix,'birth'=>'1980-01-01','gender'=>'gender-female','official'=>$marker,'starts'=>'2026-01-01','appointed'=>'2025-12-01','posting'=>'posting-initial','appointment'=>'appointment-regular','category'=>'category-permanent-teaching','employment'=>'employment-active','work'=>'work-teaching','designation'=>'designation-class-teacher'];
$l=['first_name'=>'Parallel','surname'=>$prefix,'birth'=>'2018-01-01','gender'=>'gender-male','admission'=>$marker,'starts'=>'2026-01-01','enrolment'=>'enrolment-enrolled'];
$admin=app(App\Http\EducationAdmin::class);
$start=microtime(true);
if($op==='create'){
foreach(['staff'=>$s,'learner'=>$l] as $kind=>$d){
$id=DB::transaction(fn()=>$e->register($kind,$unit,$d),5);
echo DB::table('people')->find($id)->identifier.' ';
}
}else{
foreach(['staff','learner'] as $kind){
$p=DB::table('people')->where(['surname'=>$prefix,'kind'=>$kind])->orderBy('id')->firstOrFail();
try{
$admin->save(Illuminate\Http\Request::create('/','POST',['action'=>'transfer','destination'=>DB::table('units')->where('code','DEV-B1')->value('id'),'reason'=>'reason-relocation','effective'=>'2026-02-02']),$kind,$p->id);
echo "$kind requested ";
}catch(Illuminate\Validation\ValidationException $x){echo "$kind blocked ";}
$view=$admin->index(Illuminate\Http\Request::create('/','GET',['q'=>$prefix]),$kind);
echo $view['stats']['Total'].' ';
}
try{
app(App\Http\OrganisationChange::class)(Illuminate\Http\Request::create('/','POST',['parent_id'=>DB::table('units')->where('code','HQ')->value('id'),'name'=>'Demo Education Department','reason'=>'Concurrent verification '.$marker]),DB::table('units')->where('code','DEV-D')->value('id'),$e);
echo 'structure ';
}catch(Throwable $x){echo get_class($x);}
}
echo round(microtime(true)-$start,3)." seconds\n";