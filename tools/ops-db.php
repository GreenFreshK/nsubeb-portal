<?php

// Read-only schema inspection helper for the operations phases (Laravel runtime account).
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
foreach (array_slice($argv, 1) as $t) {
    echo $t.': '.(Schema::hasTable($t) ? 'exists, '.DB::table($t)->count().' rows' : 'missing').PHP_EOL;
}
