<?php

// Phase 3B review samples. Builds the schools, LGEA, learner and staff directory results for a Demo State
// account's scope on nsubebdev and writes PDF, Excel and CSV to storage/review/phase3b. Read-only: it calls the
// exporters directly, so no audit row is written (exports made in the browser are audited). Synthetic data only.
//   php tools/phase3b-samples.php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function ($e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    exit(1);
});

use App\Models\User;
use App\Reports\LgeasReport;
use App\Reports\PeopleReport;
use App\Reports\Reports;
use App\Reports\SchoolsReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$db = DB::selectOne('select database() as db');
if ($db->db !== 'nsubebdev') {
    fwrite(STDERR, "Refusing: expected nsubebdev, found {$db->db}\n");
    exit(2);
}
$out = storage_path('review/phase3b');
is_dir($out) || mkdir($out, 0775, true);
$jobs = [
    ['hq.admin', new SchoolsReport, [], 'schools-hq'],
    ['hq.admin', new LgeasReport, [], 'lgea-offices-hq'],
    ['dn.admin', new SchoolsReport, [], 'schools-demo-north'],
    ['dps.head', new PeopleReport('learner'), ['unit' => DB::table('units')->where('code', 'DEMO-DPS')->value('id')], 'learners-dps'],
    ['dps.head', new PeopleReport('staff'), ['unit' => DB::table('units')->where('code', 'DEMO-DPS')->value('id')], 'staff-dps'],
];
foreach ($jobs as [$login, $definition, $query, $name]) {
    $user = User::whereEmail($login.'@demo.nsubeb.invalid')->firstOrFail();
    auth()->setUser($user);
    App\Branding::forget();
    $result = $definition->result(Request::create('/', 'GET', $query));
    file_put_contents("$out/$name.pdf", Reports::pdf($result));
    file_put_contents("$out/$name.xlsx", Reports::xlsx($result));
    file_put_contents("$out/$name.csv", Reports::csv($result));
    printf("%-20s %-10s rows=%-4d fingerprint=%s\n", $name, $login, count($result->rows), $result->fingerprint);
}
auth()->forgetUser();
