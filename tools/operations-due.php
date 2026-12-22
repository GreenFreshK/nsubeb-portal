<?php

// Daily operations notices (in-app inbox only): overdue inspection actions and low stock.
// Run once a day: php tools/operations-due.php. Inbox event keys are unique, so reruns do not duplicate notices.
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
$sent = 0;
DB::table('findings')->whereIn('state', ['open', 'in_progress'])->where('due', '<', today())->orderBy('id')->chunkById(200, function ($rows) use (&$sent) {
    foreach ($rows as $f) {
        App\Library::send('inspection.action_due', $f->unit_id, $f->id.'-'.$f->due);
        $sent++;
    }
});
$low = DB::table('stock_moves as m')->join('inventory_items as i', 'i.id', 'm.item_id')->join('stores as s', 's.id', 'm.store_id')->where('s.active', 1)
    ->groupBy('m.store_id', 'm.item_id', 'i.reorder_level', 's.unit_id')->havingRaw('sum(m.quantity) <= i.reorder_level')->select('m.store_id', 'm.item_id', 's.unit_id')->get();
foreach ($low as $l) {
    if (App\Ops::policy($l->unit_id, 'store_low_stock_alerts')) {
        App\Library::send('store.low_stock', $l->unit_id, $l->store_id.'-'.$l->item_id.'-'.today()->toDateString());
        $sent++;
    }
}
echo "$sent notice event(s) evaluated\n";
