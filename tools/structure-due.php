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
foreach (DB::table('planned_moves')->where('state', 'approved')->where('effective', '<=', today())->orderBy('effective')->orderBy('id')->pluck('id') as $id) {
    echo $id.' '.(App\PlannedMove::run($id) ? 'applied' : 'skipped or conflict').PHP_EOL;
}
