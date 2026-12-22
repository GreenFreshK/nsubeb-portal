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
$actor = App\Models\User::whereEmail('platform@example.invalid')->firstOrFail();
auth()->setUser($actor);
function measure($label, $fn)
{
    $start = hrtime(true);
    $v = $fn();
    echo $label.' '.round((hrtime(true) - $start) / 1e6, 2).' ms / '.$v.PHP_EOL;
}

$e = app(App\Education::class);
$unit = DB::table('units')->where('code', 'DEV-A1')->value('id');

$n = (int) $argv[1];
$prefix = bin2hex(random_bytes(6)).'-';
$controller = app(App\Http\Sheets::class);
$book = new PhpOffice\PhpSpreadsheet\Spreadsheet;
$sheet = $book->getActiveSheet();
$cols = ['unit_code', ...array_keys($e->fields('learner'))];
$sheet->fromArray($cols);
for ($i = 1; $i <= $n; $i++) {
    $d = ['unit_code' => 'DEV-A1', 'first_name' => 'Import', 'surname' => 'Sample', 'birth' => '2018-01-01', 'gender' => 'gender-female', 'starts' => '2026-01-01', 'admission' => $prefix.$i, 'enrolment' => 'enrolment-enrolled'];
    $sheet->fromArray(array_map(fn ($k) => $d[$k] ?? null, $cols), null, 'A'.($i + 1));
}
ob_start();
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
$file = Illuminate\Http\UploadedFile::fake()->createWithContent('bench.xlsx', ob_get_clean());

$book->disconnectWorksheets();
unset($sheet,$book);
$job = app(App\ImportQueue::class);
$r = Illuminate\Http\Request::create('/', 'POST', [], [], ['file' => $file]);
DB::beginTransaction();
$queries = 0;
$freq = [];
DB::listen(function ($q) use (&$queries, &$freq) {
    $queries++;
    $s = substr($q->sql, 0, 45);
    $freq[$s] = ($freq[$s] ?? 0) + 1;
});
$start = microtime(true);
$v = $controller->handle($r, 'learner');
$id = $n <= 100 ? $v['id'] : basename($v->getTargetUrl());
$b = fn () => DB::table('import_batches')->find($id);
if ($n > 100 && ! $job->step($id)) {
    throw new Exception($b()->message);
}
if ($b()->failures || $b()->state !== 'preview') {
    throw new Exception('validation');
}
$mid = microtime(true);
echo "$n preview ".round($mid - $start, 3)." seconds\n";
$controller->handle($r, 'learner', $id);
while ($b()->state === 'queued') {
    if (! $job->step($id)) {
        throw new Exception($b()->message);
    }
}
echo "$n execution ".round(microtime(true) - $mid, 3).' seconds '.$b()->state.' rows '.$b()->progress.' peak '.round(memory_get_peak_usage(true) / 1048576)." MiB\n";

arsort($freq);
echo "queries $queries\n";
print_r(array_slice($freq, 0, 6));
DB::rollBack();
