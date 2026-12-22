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
auth()->setUser(App\Models\User::whereEmail('platform@example.invalid')->firstOrFail());
$cols = app(App\Http\Sheets::class)->columns('learner');
$prefix = 'Manual'.bin2hex(random_bytes(5));
foreach (['valid' => 101, 'invalid' => 2] as $label => $n) {
    $book = new PhpOffice\PhpSpreadsheet\Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Data');
    $sheet->fromArray($cols);
    for ($i = 1; $i <= $n; $i++) {
        $d = ['unit_code' => 'DEV-A1', 'first_name' => 'Example', 'surname' => 'FolioManual', 'birth' => '2018-01-01', 'gender' => $label === 'invalid' ? 'bad-code' : 'gender-female', 'starts' => '2026-01-01', 'admission' => $prefix.$i, 'enrolment' => 'enrolment-enrolled'];
        $sheet->fromArray(array_map(fn ($k) => $d[$k] ?? null, $cols), null, 'A'.($i + 1));
    }
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save(storage_path("app/private/phase5c-$label.xlsx"));
}
