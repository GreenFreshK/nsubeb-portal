<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Writer;

/**
 * Marks by Excel: a filled-in template for one subject or for every subject of the class, and the upload, which is
 * first shown as a preview (new, changed, unchanged and refused marks) and saved only when the teacher confirms.
 * A hidden sheet says what the file was made for; its checksum stops a file being turned into another class's file.
 */
class MarksExcel
{
    const HEAD = 6;

    const ROWS = 500;

    public function __construct(private Education $e, private MarksPages $pages) {}

    private static function seal(array $about): string
    {
        return hash_hmac('sha256', json_encode($about), config('app.key'));
    }

    public function template(Request $r)
    {
        [$class, $term, $subject, $sheet, $mine] = $this->pages->open($r, ! $r->boolean('all'), true);
        $scheme = Results::scheme($sheet);
        $this->e->check(! Results::isComments($scheme), 'This class has comment results. Comments are written on the marks page, not in Excel.');
        $subjects = $subject ? collect([$subject]) : $mine->values();
        $this->e->check($subjects->isNotEmpty(), 'There are no subjects for you in this class.');
        $roster = Marks::roster($class, $term);
        $offered = LearnerOptions::offered($class, $roster);
        $scores = DB::table('scores')->where('sheet_id', $sheet->id)->get()->groupBy(['subject', 'person_id', 'component']);
        $school = DB::table('units')->where('id', $class->unit_id)->value('name');
        $session = DB::table('catalog')->where('id', $class->session)->value('name');
        $brand = Branding::current();
        $color = 'FF'.strtoupper(ltrim($brand['primary'], '#'));
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        $this->instructions($book, $color, $scheme, "$class->name, $term->name, $session", $school, Marks::decimals($class->unit_id));
        $names = [];
        foreach ($subjects as $s) {
            $title = $subject ? 'Scores' : self::tab($s->name, $names);
            $names[$title] = (int) $s->id;
            $people = $roster->filter(fn ($p) => in_array((int) $s->id, $offered[$p->id], true))->values();
            $this->sheet($book, $title, $color, $scheme, $people, $scores[$s->id] ?? collect(), "$s->name: $class->name, $term->name, $session", $school, Marks::decimals($class->unit_id));
        }
        $about = ['school' => (int) $class->unit_id, 'class' => (int) $class->id, 'term' => (int) $term->id, 'format' => (int) $sheet->scheme_id, 'subjects' => $names];
        $hidden = $book->createSheet()->setTitle('About')->setSheetState('veryHidden');
        $hidden->setCellValueExplicit('A1', json_encode($about), DataType::TYPE_STRING);
        $hidden->setCellValueExplicit('A2', self::seal($about), DataType::TYPE_STRING);
        $hidden->getProtection()->setSheet(true);
        $book->setActiveSheetIndex(1);
        $path = tempnam(sys_get_temp_dir(), 'mrk');
        (new Writer($book))->save($path);
        Registry::audit('marks.template', ['sheet' => $sheet->id, 'subjects' => array_values($names)]);

        return response()->download($path, preg_replace('/[^\w .-]/', '', 'Marks - '.$class->name.' - '.($subject->name ?? 'All subjects').' - '.$term->name).'.xlsx')->deleteFileAfterSend();
    }

    /** A sheet name Excel accepts, different for every subject. */
    private static function tab(string $name, array $used): string
    {
        $base = mb_substr(trim(preg_replace('~[\[\]:*?/\\\\\']~', ' ', $name)), 0, 28);
        for ($i = 2, $t = $base; isset($used[$t]) || in_array($t, ['Instructions', 'About'], true); $i++) {
            $t = "$base $i";
        }

        return $t;
    }

    private function instructions(Spreadsheet $book, string $color, array $scheme, string $about, string $school, int $decimals): void
    {
        $s = $book->createSheet()->setTitle('Instructions');
        $lines = ['HOW TO FILL THIS FILE', $school, $about, '', '1. Type marks only in the white boxes. Do not change the learner ID, the name or the headings.',
            '2. Type A for a learner who was absent, and X for a learner who is exempt. A zero is a mark of 0.', '3. Leave a box empty when there is no mark yet. An empty box never removes a mark that is already in the portal.',
            $decimals ? '4. Marks may have one decimal place, for example 12.5.' : '4. Marks are whole numbers.', '5. Highest marks: '.collect($scheme['components'])->map(fn ($c) => $c['name'].' '.Marks::num($c['max']))->implode(', ').'.',
            '6. Save the file, then upload it on the same page. You will see every change before anything is saved.', '7. This file is only for the class, subject and term named above. Download a new one for another class or term.'];
        foreach ($lines as $i => $line) {
            $s->setCellValueExplicit('A'.($i + 1), $line, DataType::TYPE_STRING);
        }
        $s->getColumnDimension('A')->setWidth(110);
        $s->getStyle('A1:A'.count($lines))->getAlignment()->setWrapText(true);
        $s->getStyle('A1:A3')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB($color);
        $s->getProtection()->setSheet(true);
    }

    private function sheet(Spreadsheet $book, string $title, string $color, array $scheme, $people, $scores, string $about, string $school, int $decimals): void
    {
        $s = $book->createSheet()->setTitle($title);
        $parts = $scheme['components'];
        $end = Coordinate::stringFromColumnIndex(2 + count($parts));
        $text = fn ($cell, $v) => $s->setCellValueExplicit($cell, (string) $v, DataType::TYPE_STRING);
        foreach ([1 => Branding::current()['board_name'], 2 => $school, 3 => $about, 4 => 'Type marks in the white boxes. A = absent, X = exempt. Leave a box empty when there is no mark yet.'] as $i => $words) {
            $s->mergeCells("A$i:$end$i");
            $text("A$i", $words);
            $s->getStyle("A$i")->getAlignment()->setHorizontal('center')->setVertical('center')->setWrapText(true);
        }
        $s->getStyle("A1:{$end}3")->getFont()->setBold(true)->getColor()->setARGB($color);
        $s->getRowDimension(4)->setRowHeight(32);
        foreach (self::heads($parts) as $i => $head) {
            $text([$i + 1, self::HEAD], $head);
        }
        $h = $s->getStyle('A'.self::HEAD.":$end".self::HEAD);
        $h->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $h->getFill()->setFillType('solid')->getStartColor()->setARGB($color);
        $h->getAlignment()->setWrapText(true)->setVertical('center');
        $s->getRowDimension(self::HEAD)->setRowHeight(30);
        $s->getColumnDimension('A')->setWidth(22);
        $s->getColumnDimension('B')->setWidth(38);
        $row = self::HEAD;
        foreach ($people as $p) {
            $row++;
            $text("A$row", $p->identifier);
            $text("B$row", "$p->surname, $p->first_name");
            foreach ($parts as $i => $c) {
                $v = Marks::show(($scores[$p->id][$c['code']] ?? collect())->first());
                $v !== '' && (is_numeric($v) ? $s->setCellValue([3 + $i, $row], (float) $v) : $text([3 + $i, $row], $v));
            }
        }
        if ($row > self::HEAD) {
            $from = self::HEAD + 1;
            $s->getStyle('A'.self::HEAD.":$end$row")->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setARGB('FFB7C2CF');
            $s->getStyle("A$from:B$row")->getFill()->setFillType('solid')->getStartColor()->setARGB('FFF1F4F9');
            $s->getStyle("C$from:$end$row")->getProtection()->setLocked('unprotected');
            $s->getStyle("C$from:$end$row")->getAlignment()->setHorizontal('center');
            foreach ($parts as $i => $c) {
                $col = Coordinate::stringFromColumnIndex(3 + $i);
                $s->getColumnDimension($col)->setWidth(14);
                $max = Marks::num($c['max']);
                $whole = $decimals ? "ROUND($col$from,1)=$col$from" : "INT($col$from)=$col$from";
                $s->getCell("$col$from")->getDataValidation()->setType('custom')->setErrorStyle('stop')->setAllowBlank(true)->setShowErrorMessage(true)->setShowInputMessage(true)
                    ->setPromptTitle($c['name'])->setPrompt("0 to $max, A or X")->setErrorTitle('Not a mark')->setError("Type a number from 0 to $max, A for absent or X for exempt.")
                    ->setFormula1("=IF(ISNUMBER($col$from),AND($col$from>=0,$col$from<=$max,$whole),OR(UPPER($col$from)=\"A\",UPPER($col$from)=\"X\"))")->setSqref("$col$from:$col$row");
            }
        }
        $s->freezePane('C'.(self::HEAD + 1));
        $s->getProtection()->setSheet(true)->setFormatColumns(false);
        $s->getPageSetup()->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(self::HEAD, self::HEAD);
    }

    private static function heads(array $parts): array
    {
        return array_merge(['Learner ID', 'Name'], array_map(fn ($c) => $c['name'].' /'.Marks::num($c['max']), $parts));
    }

    // ---- Upload and preview -----------------------------------------------------------------------------------

    public function upload(Request $r)
    {
        [$class, $term, $subject, $sheet, $mine] = $this->pages->open($r, ! $r->boolean('all'), true);
        AcademicCalendar::assertWritable($term, 'score_entry');
        $this->e->check($sheet->state === 'draft', 'The sheet has been submitted, so a file cannot change it.');
        $file = $r->validate(['file' => 'required|file|max:4096|extensions:xlsx'], ['file.extensions' => 'Choose the Excel file (.xlsx) you downloaded here.'])['file'];
        [$about, $tabs] = $this->read($file);
        $wrong = match (true) {
            $about['school'] !== (int) $class->unit_id => 'another school',
            $about['class'] !== (int) $class->id => 'another class: '.(DB::table('class_groups')->where(['id' => $about['class'], 'unit_id' => $class->unit_id])->value('name') ?? 'not this one'),
            $about['term'] !== (int) $term->id => 'another term: '.DB::table('catalog')->where('id', $about['term'])->value('name'),
            $subject && array_values($about['subjects']) !== [(int) $subject->id] => count($about['subjects']) > 1 ? 'all subjects. Upload it on the "All subjects" line' : 'another subject: '.DB::table('catalog')->where('id', array_values($about['subjects'])[0] ?? 0)->value('name'),
            $about['format'] !== (int) $sheet->scheme_id => 'an earlier result format. Download a new template and copy your marks into it',
            default => null,
        };
        $this->e->check(! $wrong, "This file was made for $wrong. Nothing was read from it.");
        $scheme = Results::scheme($sheet);
        $roster = Marks::roster($class, $term)->keyBy('identifier');
        $rows = $problems = [];
        foreach ($about['subjects'] as $tab => $sid) {
            $label = $subject ? '' : "$tab, ";
            $this->e->check($mine->has($sid), 'You are not assigned to enter '.DB::table('catalog')->where('id', $sid)->value('name').' in this class.');
            $cells = $tabs[$tab] ?? null;
            if (! $cells) {
                $problems[] = "The sheet \"$tab\" is missing.";

                continue;
            }
            $head = array_map(fn ($v) => trim((string) $v), $cells[self::HEAD - 1] ?? []);
            if (array_slice($head, 0, 2 + count($scheme['components'])) !== self::heads($scheme['components'])) {
                $problems[] = "{$label}the headings were changed, so nothing was read from this sheet. Use the template as it is.";

                continue;
            }
            $seen = [];
            foreach (array_slice($cells, self::HEAD, null, true) as $i => $row) {
                if (! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                    continue;
                }
                $line = $label.'row '.($i + 1);
                $id = trim((string) $row[0]);
                $p = $roster[$id] ?? null;
                if (! $p || isset($seen[$id])) {
                    $problems[] = $p ? "$line: $id appears twice. The second one was left out." : "$line: ".($id === '' ? 'a row without a learner ID' : "\"".mb_substr($id, 0, 40)."\" is not a learner of this class").'. It was left out.';

                    continue;
                }
                $seen[$id] = true;
                if (trim((string) $row[1]) !== "$p->surname, $p->first_name") {
                    $problems[] = "$line: the name beside $id was changed to \"".mb_substr(trim((string) $row[1]), 0, 60)."\". The marks were read for $p->surname, $p->first_name.";
                }
                if (array_filter(array_slice($row, 2 + count($scheme['components'])), fn ($v) => trim((string) $v) !== '')) {
                    $problems[] = "$line: there is writing outside the mark boxes. It was left out.";
                }
                foreach ($scheme['components'] as $k => $c) {
                    $v = $row[2 + $k] ?? '';
                    $v = is_float($v) || is_int($v) ? rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.') : trim((string) $v);
                    if ($v !== '') {
                        $rows[] = ['s' => $sid, 'p' => (int) $p->id, 'c' => $c['code'], 'v' => mb_substr($v, 0, 20)];
                    }
                }
            }
        }
        $id = MarkBatches::make($sheet, $subject?->id, 'excel', ['cells' => $rows, 'problems' => $problems], null, $file->getClientOriginalName(), $file->getSize());

        return redirect("/marks/batch/$id");
    }

    /** What the file says it is, and its cells by sheet name. Refuses anything but an untouched, sealed template. */
    private function read($file): array
    {
        $bad = 'This is not a marks template from this page. Download the template, fill it and upload that file.';
        $zip = new \ZipArchive;
        $this->e->check($zip->open($file->getRealPath()) === true, $bad);
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'];
            $name = $zip->getNameIndex($i);
            $this->e->check(! preg_match('~vbaProject|/externalLinks/|/embeddings/~i', $name), 'The file has macros or links to other files. Download a new template.');
        }
        $this->e->check($zip->numFiles <= 200 && $size <= 30000000, $bad);
        $zip->close();
        try {
            $book = (new Reader)->setReadDataOnly(true)->load($file->getRealPath());
            $about = json_decode((string) $book->getSheetByName('About')?->getCell('A1')->getValue(), true);
            $seal = (string) $book->getSheetByName('About')?->getCell('A2')->getValue();
            $tabs = [];
            foreach (is_array($about['subjects'] ?? null) ? array_keys($about['subjects']) : [] as $tab) {
                $s = $book->getSheetByName((string) $tab);
                $tabs[$tab] = $s ? $s->rangeToArray('A1:'.Coordinate::stringFromColumnIndex(min(26, max(4, Coordinate::columnIndexFromString($s->getHighestDataColumn())))).min($s->getHighestDataRow(), self::HEAD + self::ROWS), null, false, false) : null;
            }
        } catch (\Throwable) {
            $about = null;
        }
        $this->e->check(is_array($about) && isset($about['school'], $about['class'], $about['term'], $about['format'], $about['subjects']) && hash_equals(self::seal($about), $seal), $bad);

        return [$about, $tabs];
    }
}
