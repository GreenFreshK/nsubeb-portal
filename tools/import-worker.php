<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' || ! app()->environment('local') || realpath(DB::selectOne('select @@datadir as dir')->dir) !== realpath(storage_path('phase5-db'))) {
    exit(1);
}
do {
    DB::table('import_batches')->whereNull('completed')->where('expires_at', '<', now())->where('payload', '!=', '')->update(['payload' => '', 'state' => 'expired']);
    $id = DB::table('import_batches')->whereIn('state', ['validating', 'queued'])->orderBy('created_at')->value('id');
    if (! $id) {
        if (in_array('--drain', $argv)) {
            break;
        }sleep(2);

        continue;
    }
    if (! app(App\ImportQueue::class)->step($id)) {
        sleep(1);
    }
} while (true);
