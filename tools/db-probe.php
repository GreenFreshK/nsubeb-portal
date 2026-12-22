<?php

// Read-only probe: audit_events row count and AUTO_INCREMENT in nsubebdev and nsubebtest.
// AUTO_INCREMENT is not reset by rolled-back transactions, so it shows whether a database was written at all.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$p = new PDO('mysql:host=127.0.0.1;port=3387', 'root', trim(file_get_contents(__DIR__.'/../storage/phase5-root')));
foreach (['nsubebdev', 'nsubebtest'] as $db) {
    $n = $p->query("select count(*) from `$db`.audit_events")->fetchColumn();
    $ai = $p->query("select auto_increment from information_schema.tables where table_schema='$db' and table_name='audit_events'")->fetchColumn();
    echo "$db audit_events rows=$n auto_increment=$ai\n";
}
