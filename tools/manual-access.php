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
if (! stream_isatty(STDOUT) || ! stream_isatty(STDIN)) {
    exit('Interactive terminal required.');
}
$alias = $argv[1] ?? '';
$extra = ['editorqa' => 'content-manager', 'authorityqa' => 'lgea-administrator', 'deniedqa' => null];
if (! in_array($alias, ['platform', 'hq', 'area', 'teacher', 'school', 'other', ...array_keys($extra)], true)) {
    exit(2);
}
$secret = bin2hex(random_bytes(18));
DB::transaction(function () use ($alias, $secret, $extra) {
    $email = $alias.'@example.invalid';
    $user = DB::table('users')->where('email', $email)->lockForUpdate()->first();
    $password = Illuminate\Support\Facades\Hash::make($secret);
    if (! $user) {
        if (! array_key_exists($alias, $extra)) {
            throw new Exception('Missing synthetic account');
        }
        $id = DB::table('users')->insertGetId(compact('email', 'password') + ['name' => 'Manual QA '.$alias, 'active' => 1, 'created_at' => now()]);
        if ($extra[$alias]) {
            DB::table('assignments')->insert(['user_id' => $id, 'role_id' => DB::table('roles')->whereCode($extra[$alias])->firstOrFail()->id, 'unit_id' => DB::table('units')->whereCode($alias === 'authorityqa' ? 'DEV-A' : 'HQ')->firstOrFail()->id]);
        }
    } else {
        $id = $user->id;
        DB::table('users')->where('id', $id)->update(['password' => $password, 'remember_token' => null]);
    }
    App\Registry::audit('synthetic.password.rotated', ['id' => $id]);
});
echo "$alias@example.invalid  $secret\n";
