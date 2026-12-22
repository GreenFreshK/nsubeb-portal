<?php

require 'vendor/autoload.php';
$b = PhpOffice\PhpSpreadsheet\IOFactory::load('storage/qa-template.xlsx');
$s = $b->getSheet(0);
$fields = $s->toArray()[0];
$d = ['unit_code' => 'DEV-A1', 'first_name' => 'Sample', 'surname' => 'Workbook', 'birth' => '1991-01-01', 'gender' => 'gender-female', 'official' => uniqid('WB'), 'starts' => '2026-01-01', 'appointed' => '2025-12-01', 'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => $argv[1] === 'valid' ? 'category-permanent-teaching' : 'invalid', 'employment' => 'employment-active', 'work' => 'work-teaching', 'designation' => 'designation-class-teacher'];
$s->fromArray(array_map(fn ($k) => $d[$k] ?? null, $fields), null, 'A2');
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($b))->save('storage/qa.xlsx');
