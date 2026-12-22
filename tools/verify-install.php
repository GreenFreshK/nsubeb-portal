<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
chdir(dirname(__DIR__));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
try {
    $db = new PDO('mysql:host=127.0.0.1;port=3387', 'root', trim(file_get_contents('storage/'.(getenv('PHASE5_TEST') === '1' ? 'phase5-root' : 'dev-root'))));
    if (realpath($db->query('SELECT @@datadir')->fetchColumn()) !== realpath(getenv('PHASE5_TEST') === '1' ? 'storage/phase5-db' : 'storage/dev-db')) {
        exit(2);
    }
    $name = 'nsubebcheck'.bin2hex(random_bytes(4));
    $db->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db->exec("GRANT ALL ON $name.* TO 'portal'@'127.0.0.1'");
    config(['database.connections.mysql.database'=>$name,'database.connections.mysql.username'=>'portal','database.connections.mysql.password'=>env('DB_PASSWORD')]);
    Illuminate\Support\Facades\DB::purge('mysql');
    if (Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db !== $name) {
        exit(3);
    }
    foreach (['migrate', 'db:seed', 'db:seed', 'migrate'] as $command) {
        try {
            $code = $kernel->call($command, ['--no-interaction' => true]);
        } catch (Throwable $failure) {
            fwrite(STDERR, "$command failed: ".$failure->getMessage()."\n");
            exit(4);
        }
        if ($code) {
            exit(4);
        }
        echo $kernel->output();
    }
    foreach (['roles' => 12, 'lgas' => 13, 'permissions' => 16 + count(explode(' ', config('education.rights'))), 'units' => 1, 'users' => 0, 'permission_role' => 38 + 4 * count(explode(' ', config('education.rights'))) - 10] as $table => $expected) {
        $actual = Illuminate\Support\Facades\DB::table($table)->count();
        echo "$table: $actual\n";
        if ($actual !== $expected) {
            exit(5);
        }
    }
    echo "Verified $name\n";
} catch (Throwable $error) {
    echo get_class($error).' '.$error->getCode();
    exit(6);
}
