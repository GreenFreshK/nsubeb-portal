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

if($argv[1]==='prepare'){
$cols=app(App\Http\Sheets::class)->columns('learner');
$prefix=bin2hex(random_bytes(8));$rows=[];
for($i=0;$i<5;$i++){
$d=['unit_code'=>'DEV-A1','first_name'=>'Overlap','surname'=>$prefix,'admission'=>$prefix.$i,'gender'=>'gender-male','birth'=>'2018-01-01','starts'=>'2026-01-01','enrolment'=>'enrolment-enrolled'];
$rows[]=array_map(fn($k)=>$d[$k]??null,$cols);}
for($i=0;$i<2;$i++){
$id=(string)Illuminate\Support\Str::uuid();
DB::table('import_batches')->insert(['id'=>$id,'user_id'=>$actor->id,'kind'=>'learner','payload'=>encrypt([$cols,$rows,[],[]]),'count'=>5,'state'=>'queued','expires_at'=>now()->addHour(),'created_at'=>now()]);
echo "$id\n";
}
echo $prefix;exit;
}
if($argv[1]==='run'){app(App\ImportQueue::class)->step($argv[2]);exit;}
$ids=[$argv[2],$argv[3]];
foreach(DB::table('import_batches')->whereIn('id',$ids)->get() as $b)echo "$b->state $b->progress $b->message\n";
echo DB::table('people')->where('surname',$argv[4])->count()." people\n";
