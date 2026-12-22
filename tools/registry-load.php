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
if (isset($argv[1])) {
    DB::transaction(function () use ($e, $unit, $argv) {
        $id = $e->register('learner', $unit, ['first_name' => 'Concurrency', 'surname' => 'Fixture', 'birth' => '2018-01-01', 'gender' => 'gender-female', 'starts' => '2026-01-01', 'admission' => $argv[1], 'enrolment' => 'enrolment-enrolled']);
        echo DB::table('people')->find($id)->identifier.PHP_EOL;
    }, 5);
    exit;
}
$controller = app(App\Http\Sheets::class);
$book = new PhpOffice\PhpSpreadsheet\Spreadsheet;
$sheet = $book->getActiveSheet();
$cols = ['unit_code', ...array_keys($e->fields('learner'))];
$sheet->fromArray($cols);
for ($i = 1; $i <= 100; $i++) {
    $d = ['unit_code' => 'DEV-A1', 'first_name' => 'Import', 'surname' => 'Sample', 'birth' => '2018-01-01', 'gender' => 'gender-female', 'starts' => '2026-01-01', 'admission' => 'PERF-'.$i, 'enrolment' => 'enrolment-enrolled'];
    $sheet->fromArray(array_map(fn ($k) => $d[$k] ?? null, $cols), null, 'A'.($i + 1));
}
ob_start();
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
$file = Illuminate\Http\UploadedFile::fake()->createWithContent('bench.xlsx', ob_get_clean());
DB::beginTransaction();
try {
    $r = Illuminate\Http\Request::create('/', 'POST', [], [], ['file' => $file]);
    measure('100 learner preview', function () use ($controller, $r, &$id) {
        $v = $controller->handle($r, 'learner');
        $id = $v['id'];

        return count($v['issues']).' issues';
    });
    measure('100 learner confirmation', function () use ($controller, $r, $id) {
        $controller->handle($r, 'learner', $id);

        return DB::table('enrolments')->where('admission', 'like', 'PERF-%')->count();
    });
} finally {
    DB::rollBack();
}
