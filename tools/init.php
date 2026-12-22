<?php

chdir(dirname(__DIR__));
if (PHP_SAPI !== 'cli' || file_exists('.env')) {
    exit(1);
}
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3387', 'root', trim(file_get_contents('storage/dev-root')));
    if (realpath($pdo->query('SELECT @@datadir')->fetchColumn()) !== realpath('storage/dev-db')) {
        exit(2);
    }
    $pass = bin2hex(random_bytes(24));
    $pdo->exec('CREATE DATABASE nsubebdev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec("CREATE USER 'portal'@'127.0.0.1' IDENTIFIED BY '$pass'");
    $pdo->exec("GRANT ALL ON nsubebdev.* TO 'portal'@'127.0.0.1'");
    $key = base64_encode(random_bytes(32));
    fwrite(fopen('.env', 'x'), "APP_ENV=local\nAPP_NAME=NSUBEB\nAPP_DEBUG=false\nAPP_KEY=base64:$key\nAPP_URL=http://127.0.0.1:8013\nDB_PASSWORD=$pass\nCACHE_STORE=file\nSESSION_DRIVER=file\nQUEUE_CONNECTION=sync\nMAIL_MAILER=array\nLOG_CHANNEL=single\n");
    echo "Created empty nsubebdev\n";
} catch (Throwable $e) {
    echo 'Local provisioning failed '.$e->getCode();
    exit(1);
}
