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
if (! app()->environment('local') || $db->db !== 'nsubebdev' || (int) $db->port !== 3387 || realpath($db->dir) !== realpath(storage_path('dev-db'))) {
    exit(1);
}
[$key,$secret] = json_decode(stream_get_contents(STDIN), true);
if (! preg_match('/^[a-f0-9]{24}$/', $key) || strlen($secret) !== 48) {
    exit(2);
}
DB::transaction(function () use ($argv, $key, $secret) {
    foreach (['content-manager', 'subeb-administrator'] as $role) {
        $email = "cmsqa-$role-$key@example.invalid";
        if ($argv[1] === 'start') {
            if (User::whereEmail($email)->exists()) {
                throw new LogicException;
            }
            $user = User::factory()->create(['email' => $email, 'name' => 'Synthetic website test', 'password' => $secret]);
            DB::table('assignments')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'unit_id' => DB::table('units')->where('code', 'HQ')->value('id')]);
        } elseif ($argv[1] === 'end') {
            $user = User::whereEmail($email)->firstOrFail();
            if (! password_verify($secret, $user->password)) {
                throw new LogicException;
            }
            $user->active = false;
            $user->save();
            DB::table('assignments')->where('user_id', $user->id)->update(['revoked_at' => now()]);
        }
    }
});
