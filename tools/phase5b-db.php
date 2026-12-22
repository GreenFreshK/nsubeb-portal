<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Phase 3A: set after bootstrap so Laravel's handler cannot replace it. Any uncaught failure (for example the
// database not running) exits 1, never 0.
set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, 'FAILED: '.get_class($e).': '.$e->getMessage()."\n");
    exit(1);
});
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' || ! app()->environment('local')) {
    exit(1);
}
$p = new PDO('mysql:host=127.0.0.1;port=3387', 'root', trim(file_get_contents('storage/phase5-root')));
if (realpath($p->query('select @@datadir')->fetchColumn()) !== realpath('storage/phase5-db')) {
    exit(2);
}
$mode = $argv[1] ?? 'verify';
if ($mode === 'stop') {
    $p->exec('shutdown');
    exit;
}
foreach ($p->query('check table mysql.db,mysql.proxies_priv,mysql.global_priv') as $row) {
    echo "$row[0] $row[3]\n";
    // An index file with an unused block at its end (left by the crash of 19 December 2026) is harmless: the check's own
    // final status, the next row, must still be OK. Every other warning or error stops here.
    if ($row[2] === 'warning' && preg_match('/^Size of indexfile is: (\d+)\s+Expected: (\d+)$/', $row[3], $size) && $size[1] > $size[2]) {
        continue;
    }
    if ($row[3] !== 'OK') {
        exit(3);
    }
}
if ($mode === 'backup') {
    $name = 'restore5b'.bin2hex(random_bytes(5));
    $file = "storage/app/private/$name.sql";
    $run = function ($binary, $args, $io) {
        $env = ['MYSQL_PWD' => trim(file_get_contents('storage/phase5-root'))] + getenv();
        $proc = proc_open(["C:/xampp/mysql/bin/$binary.exe", '--no-defaults', '-h127.0.0.1', '-P3387', '-uroot', ...$args], $io, $pipes, null, $env);
        if (proc_close($proc) !== 0) {
            throw new RuntimeException('Database utility failed');
        }
    };
    $run('mysqldump', ['--single-transaction', '--hex-blob', '--skip-lock-tables', 'nsubebdev'], [1 => ['file', $file, 'xb']]);
    file_put_contents("$file.sha256", hash_file('sha256', $file));
    $p->exec("create database $name character set utf8mb4 collate utf8mb4_unicode_ci");
    $run('mysql', [$name], [0 => ['file', $file, 'rb']]);
    $tables = $p->query('show tables from nsubebdev')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        $hash = fn ($db) => $p->query("checksum table `$db`.`$t` extended")->fetchColumn(1);
        // An open website writes "last seen" and "typing" into the chat table every few seconds. These three times are left out of the comparison, and only there.
        $rows = fn ($db) => hash('sha256', json_encode(array_map(fn ($row) => array_diff_key($row, ['visitor_seen' => 1, 'visitor_typing' => 1, 'agent_typing' => 1]), $p->query("select * from `$db`.`$t` order by id")->fetchAll(PDO::FETCH_ASSOC))));
        if ($hash($name) !== $hash('nsubebdev') && ($t !== 'support_chats' || $rows($name) !== $rows('nsubebdev'))) {
            throw new RuntimeException($t);
        }
    }
    echo "$file verified ".count($tables)." checksums\n";
    config(['database.connections.mysql.database' => $name, 'database.connections.mysql.username' => 'root', 'database.connections.mysql.password' => trim(file_get_contents('storage/phase5-root'))]);
    DB::purge();
    auth()->setUser(App\Models\User::whereEmail('platform@example.invalid')->firstOrFail());
    echo app(App\Http\EducationAdmin::class)->listing('staff', request())->count()." staff read from restore\n";
    exit;
}
if ($mode === 'provision') {
    $pw = bin2hex(random_bytes(32));
    $f = fopen('storage/phase5b-runtime', 'x');
    if (! $f) {
        exit(5);
    }
    fwrite($f, $pw);
    fclose($f);
    $p->exec("create user 'registry_app'@'127.0.0.1' identified by '$pw'");
    $p->exec("grant select,insert,update,delete on nsubebdev.* to 'registry_app'@'127.0.0.1'");
}
if ($mode === 'migrate') {
    // Target is nsubebdev by default; set DB_DATABASE=nsubebtest to migrate the test database. Nothing else is accepted.
    $target = config('database.connections.mysql.database');
    if (! in_array($target, ['nsubebdev', 'nsubebtest'], true)) {
        fwrite(STDERR, "Refusing to migrate $target\n");
        exit(2);
    }
    config(['database.connections.mysql.username' => 'portal', 'database.connections.mysql.password' => env('DB_PASSWORD')]);
    DB::purge();
    // Phase 2 fix: Artisan::call throws on a failed migration. Uncaught, Laravel's global handler rendered it and PHP exited 0.
    try {
        $code = Illuminate\Support\Facades\Artisan::call('migrate', ['--no-interaction' => true, '--force' => true]);
        echo Illuminate\Support\Facades\Artisan::output();
    } catch (Throwable $e) {
        fwrite(STDERR, "Migration FAILED on $target: ".get_class($e).': '.$e->getMessage()."\n");
        exit(1);
    }
    if ($code !== 0) {
        fwrite(STDERR, "Migration FAILED on $target: exit $code\n");
        exit(1);
    }
    try {
        Illuminate\Support\Facades\Artisan::call('migrate:status');
        $status = Illuminate\Support\Facades\Artisan::output();
    } catch (Throwable $e) {
        fwrite(STDERR, 'migrate:status FAILED: '.$e->getMessage()."\n");
        exit(1);
    }
    echo $status;
    if (preg_match('/\bPending\b/', $status)) {
        fwrite(STDERR, "Pending migrations remain on $target\n");
        exit(1);
    }
    echo "Migrations complete and none pending on $target\n";
    exit(0);
}
print_r(DB::selectOne('select database() db, current_user() actor,@@foreign_key_checks checks'));
DB::beginTransaction();
try {
    DB::table('assignments')->insert(['user_id' => 0, 'role_id' => 0, 'unit_id' => 0]);
    throw new RuntimeException('FK failed');
} catch (Illuminate\Database\QueryException $x) {
    if (($x->errorInfo[1] ?? 0) !== 1452) {
        throw $x;
    }echo "FK rejected\n";
} finally {
    DB::rollBack();
}
