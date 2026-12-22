<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = DB::selectOne('SELECT DATABASE() AS db, @@port AS port, @@datadir AS dir');
if (! app()->environment('local') || $db->db !== 'nsubebdev' || (int) $db->port !== 3387 || realpath($db->dir) !== realpath(storage_path('phase5-db'))) {
    exit(1);
}

foreach (['platform', 'hq', 'school', 'area', 'teacher', 'other'] as $name) {
    $pass[$name] = bin2hex(random_bytes(24));
    User::whereEmail($name.'@example.invalid')->firstOrFail()->update(['password' => bcrypt($pass[$name])]);
}
if ($argv[1] === 'start') {
    file_put_contents('storage/app/private/registry-qa.json', json_encode($pass));
} else {
    @unlink('storage/app/private/registry-qa.json');
}
