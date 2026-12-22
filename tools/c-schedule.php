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
if (($argv[1] ?? null) === 'prepare') {
    $unit = DB::table('units')->insertGetId(['code' => 'QA'.bin2hex(random_bytes(4)), 'name' => 'Schedule concurrency trial', 'kind' => 'unit', 'parent_id' => DB::table('units')->whereCode('HQ')->value('id'), 'active' => 1]);
    foreach (['platform', 'hq'] as $alias) {
        auth()->setUser(App\Models\User::whereEmail($alias.'@example.invalid')->firstOrFail());
        $r = Illuminate\Http\Request::create('/scope', 'POST', $alias === 'platform' ? ['move' => 'plan', 'unit_id' => $unit, 'parent_id' => DB::table('units')->whereCode('DEV-D')->value('id'), 'reason' => 'QA parallel schedule', 'effective' => today()->addDay()->toDateString()] : ['move' => 'approve', 'move_id' => $id]);
        app(App\Scope::class)->handle($r);
        $id = DB::table('planned_moves')->where('unit_id', $unit)->value('id');
    }
    echo $id;
} else {
    Illuminate\Support\Carbon::setTestNow(now()->addDays(2));
    echo (int) App\PlannedMove::run((int) $argv[1]);
}
