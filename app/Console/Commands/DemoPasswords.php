<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Registry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sets fresh random passwords for Demo State accounts only, activates them and prints them once to the terminal.
 * Learners are left out: their passwords are on /learners/logins.
 * Passwords are never written to a file, log or audit record. Refuses outside APP_ENV=local or any database but nsubebdev.
 */
class DemoPasswords extends Command
{
    protected $signature = 'nsubeb:demo-passwords';

    protected $description = 'Set and print fresh random passwords for demo accounts (terminal only)';

    public function handle(): int
    {
        $db = DB::selectOne('select database() as db, @@port as port, @@datadir as dir');
        if (! app()->environment('local') || $db->db !== 'nsubebdev' || (int) $db->port !== 3387 || realpath($db->dir) !== realpath(storage_path('phase5-db'))) {
            $this->error('Refusing: this command runs only with APP_ENV=local against nsubebdev on the dedicated server.');

            return 1;
        }
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $rows = [];
        DB::transaction(function () use (&$rows, $alphabet) {
            foreach (User::whereIn('email', DemoSeed::logins())->whereNotIn('id', \Illuminate\Support\Facades\DB::table('people')->where('kind', 'learner')->whereNotNull('user_id')->select('user_id'))->orderBy('email')->lockForUpdate()->get() as $user) {
                $password = '';
                for ($i = 0; $i < 20; $i++) {
                    $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
                $user->password = $password;
                $user->active = true;
                $user->setRememberToken(null);
                $user->save();
                $grant = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('units as u', 'u.id', 'a.unit_id')->where('a.user_id', $user->id)->where('u.active', 1)->whereNull('a.revoked_at')
                    ->selectRaw('group_concat(distinct r.name order by r.name separator ", ") as roles, group_concat(distinct u.code order by u.code separator ", ") as units')->first();
                $rows[] = [$user->email, $grant->roles ?? '-', $grant->units ?? '-', $password];
            }
            Registry::audit('demo.passwords.rotated', ['count' => count($rows)]);
        });
        $this->warn('Copy these now. They are not stored anywhere and are shown only once.');
        $this->table(['Login', 'Role', 'Unit', 'Password'], $rows);

        return 0;
    }
}
