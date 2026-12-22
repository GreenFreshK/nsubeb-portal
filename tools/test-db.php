<?php

// Isolated test database tool. Creates nsubebtest on the dedicated 3387 server and refreshes it from a
// dump of nsubebdev (synthetic data). Database names are fixed here: this tool can never write to nsubebdev.
//   php tools/test-db.php create    create nsubebtest and mirror the dev grants for portal and registry_app
//   php tools/test-db.php refresh   dump nsubebdev and load it into nsubebtest, then compare table checksums
// Secrets are read from storage files and passed through the environment only. Nothing secret is printed.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = trim(file_get_contents(__DIR__.'/../storage/phase5-root'));
$p = new PDO('mysql:host=127.0.0.1;port=3387', 'root', $root, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (realpath($p->query('select @@datadir')->fetchColumn()) !== realpath(__DIR__.'/../storage/phase5-db')) {
    fwrite(STDERR, "Unexpected server data directory\n");
    exit(2);
}
$source = 'nsubebdev';
$target = 'nsubebtest';
$mode = $argv[1] ?? '';
try {
    if ($mode === 'create') {
        $p->exec("create database if not exists `$target` character set utf8mb4 collate utf8mb4_unicode_ci");
        $p->exec("grant all privileges on `$target`.* to 'portal'@'127.0.0.1'");
        $p->exec("grant select, insert, update, delete on `$target`.* to 'registry_app'@'127.0.0.1'");
        echo "$target ready; grants mirror $source\n";
        exit(0);
    }
    if ($mode === 'refresh') {
        $file = tempnam(sys_get_temp_dir(), 'nsubebtest');
        $env = ['MYSQL_PWD' => $root] + getenv();
        $run = function (string $binary, array $args, array $io) use ($env) {
            $proc = proc_open(["C:/xampp/mysql/bin/$binary.exe", '--no-defaults', '-h127.0.0.1', '-P3387', '-uroot', ...$args], $io, $pipes, null, $env);
            if (proc_close($proc) !== 0) {
                throw new RuntimeException("$binary failed");
            }
        };
        $run('mysqldump', ['--single-transaction', '--hex-blob', '--skip-lock-tables', '--routines', $source], [1 => ['file', $file, 'wb']]);
        $run('mysql', [$target], [0 => ['file', $file, 'rb']]);
        unlink($file);
        $tables = $p->query("show tables from `$source`")->fetchAll(PDO::FETCH_COLUMN);
        $bad = [];
        foreach ($tables as $t) {
            $sum = fn ($db) => $p->query("checksum table `$db`.`$t`")->fetchColumn(1);
            if ($sum($source) !== $sum($target)) {
                $bad[] = $t;
            }
        }
        echo count($tables).' tables copied; '.(count($tables) - count($bad))." checksums match\n";
        exit($bad ? 3 : 0);
    }
    fwrite(STDERR, "Usage: php tools/test-db.php create|refresh\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, 'Failed: '.$e->getMessage()."\n");
    exit(1);
}
