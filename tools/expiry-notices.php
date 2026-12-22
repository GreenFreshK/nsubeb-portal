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
DB::table('appointments as a')->join('postings as p', 'p.person_id', 'a.person_id')->join('people as i', 'i.id', 'a.person_id')
    ->whereNull('i.archived_at')->where('a.current', 1)->where('p.current', 1)->whereBetween('a.expires', [today()->toDateString(), today()->addDays(730)->toDateString()])
    ->select('a.id', 'a.expires', 'p.unit_id')->chunkById(100, function ($rows) {
        foreach ($rows as $a) {
            if (! DB::table('units')->where('active', 1)->where('id', $a->unit_id)->exists()) {
                continue;
            }
            $days = App\Scope::resolve($a->unit_id, 'expiry_days')->amount;
            if ($a->expires <= today()->addDays($days)->toDateString()) {
                App\Library::send('appointment.expiry', $a->unit_id, $a->id.'-'.$a->expires);
            }
        }
    }, 'a.id', 'id');
