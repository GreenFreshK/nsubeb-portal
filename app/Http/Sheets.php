<?php

namespace App\Http;

use App\Education;
use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class Sheets
{
    public ?\Closure $validationProbe = null;

    private array $orgCache = [];

    private array $versions = [];

    private array $expected = [];

    public function __construct(private Education $e) {}

    private function book($name, $sheets)
    {
        $b = new Spreadsheet;
        foreach ($sheets as $title => $rows) {
            $s = isset($s) ? $b->createSheet() : $b->getActiveSheet();
            $s->setTitle($title);
            $s->freezePane('A2');
            foreach ($rows as $i => $row) {
                foreach (array_values($row) as $j => $v) {
                    $s->setCellValueExplicit([$j + 1, $i + 1], (string) $v, DataType::TYPE_STRING);
                    if (! $i) {
                        $s->getColumnDimensionByColumn($j + 1)->setWidth(24);
                    }
                }
            }
            $s->getStyle('A1:'.\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($rows[0])).'1')->getFont()->setBold(true);
        }

        \App\Branding::sheets($b);

        return response()->streamDownload(fn () => (new Xlsx($b))->save('php://output'), "$name.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function report($kind, $q, $r)
    {
        $e = $this->e;
        foreach (['registry.export', 'registry.report'] as $right) {
            abort_unless($e->units($right)->exists(), 403);
            $q->whereIntegerInRaw($kind === 'school' ? 'units.id' : 'h.unit_id', $e->units($right)->pluck('units.id')->all());
        }
        $format = $r->input('export');
        abort_unless(in_array($format, ['xlsx', 'pdf']), 422);
        $limit = $format === 'xlsx' ? 5000 : 500;
        $report = $r->input('report', 'register');
        $day = $r->input('as_of');
        $e->check(isset(\App\RegistryReports::options($kind)[$report]), 'Unsupported report.');
        $tree = $day ? \App\History::tree($day) : null;
        $view = \App\RegistryView::get($kind, $r->integer('unit'));
        if ($report !== 'register') {
            $rows = ($report === 'area' || ($day && in_array($report, ['category', 'group', 'work']))) ? \App\History::groups($q, $kind, $report, $day) : \App\RegistryReports::rows($kind, $report, $q, $limit, $day);
            $e->check(count($rows) <= $limit + 1, 'Narrow the selection.');
            $view['title'] .= ' / '.\App\RegistryReports::options($kind)[$report];
        } else {
            $e->check((clone $q)->count() <= $limit, "Narrow the selection to $limit records.");
            $names = \App\History::references($day)->pluck('name', 'id');
            $rows = [match ($kind) {
                'school' => ['Code', 'Name'],'staff' => ['ID', 'Name', 'Unit', 'Group', 'Category', 'Designation', 'Expires'],'learner' => ['ID', 'Name', 'School', 'Admission', 'Status']
            }];
            $custom = $r->boolean('extras') && ! $day ? DB::table('catalog')->where(['active' => 1, 'type' => $kind.'_field', 'confidential' => 0])->orderBy('position')->get() : collect();
            $extraRows = [array_map(fn ($f) => $f->name, $custom->all())];
            foreach ($q->orderBy('name', $view['presentation']['sorting'] ?? 'asc')->limit($limit)->cursor() as $p) {
                if ($custom->isNotEmpty()) {
                    $values = json_decode(($kind === 'school' ? DB::table('school_profiles')->where('unit_id', $p->id)->value('extra') : $p->extra) ?? '{}', true);
                    $extraRows[] = $custom->map(function ($field) use ($values, $p) {
                        $key = 'x_'.$field->code;
                        if (($values['_versions'][$key]['private'] ?? true) || ($field->scope_id && ! in_array($field->scope_id, \App\Scope::path($p->unit_id)))) {
                            return '';
                        }

                        return $values[$key] ?? '';
                    })->values()->all();
                }
                if ($day && $kind === 'school') {
                    $p->name = $tree[$p->unit_id]->name;
                }
                if ($day && $kind !== 'school') {
                    $p->location = $tree[$p->unit_id]->name;
                    if ($kind === 'staff') {
                        $snap = json_decode($p->snapshot, true);
                        $names[$p->group_id] = ! empty($snap['parents']) ? end($snap['parents']) : ($names[$p->group_id] ?? 'Unavailable');
                        $names[$p->category] = $snap['category'] ?? $names[$p->category];
                        $names[$p->designation] = $snap['designation'] ?? $names[$p->designation] ?? 'Not set';
                    }
                }
                $rows[] = [$p->identifier, $p->name, ...match ($kind) {
                    'school' => [],'staff' => [$p->location, $names[$p->group_id], $names[$p->category], $names[$p->designation] ?? 'Not set', $p->expires],'learner' => [$p->location, $p->admission, $names[$p->enrolment]]
                }];
            }
            $view = \App\RegistryView::get($kind, $r->integer('unit'));
            $keys = array_intersect($rows[0], $view['columns']);
            $rows = array_map(fn ($row, $i) => array_merge(array_values(array_intersect_key($row, $keys)), $extraRows[$i] ?? []), $rows, array_keys($rows));
        }
        Registry::audit('registry.export', ['report' => $report, 'kind' => $kind, 'format' => $format, 'count' => count($rows) - 1]);
        $count = count($rows) - 1;
        $brand = \App\Models\WebRevision::published()->whereHas('entry', fn ($q) => $q->where('type', 'branding'))->latest('id')->first();
        $heading = $view['title'].' / '.($day ? 'As of '.$day : 'Current');
        $label = $brand->title ?? 'Nasarawa SUBEB';
        if (! $count) {
            $rows[] = ['No matching records'];
        }
        if ($format === 'xlsx') {
            return $this->book($kind, ['Register' => $rows, 'Report' => [['Institution', 'Report', 'Rows'], [$label, $heading, $count]]]);
        }
        $pdf = new \Dompdf\Dompdf;
        $header = array_shift($rows);
        $html = '<style>@page{margin:40px 30px 55px}body{font:11px sans-serif} table{border-collapse:collapse;width:100%}td,th{padding:5px;border:1px solid #ccd8d1;overflow-wrap:anywhere}th{background:#e6efeb}tr{page-break-inside:avoid}</style><h2>'.e($label).' / '.e($heading).'</h2><p>Rows / '.$count.'</p><table><thead><tr><th>'.implode('</th><th>', array_map('e', $header)).'</th></tr></thead>';
        foreach ($rows as $row) {
            $html .= '<tr><td>'.implode('</td><td>', array_map('e', $row)).'</td></tr>';
        }
        $pdf->setPaper('A4', ($r->input('orientation') ?: ($view['presentation']['orientation'] ?? 'landscape')) === 'portrait' ? 'portrait' : 'landscape');
        $pdf->loadHtml($html.'</table><p>'.e($brand->options['footer'] ?? 'Internal use only').'</p>');
        $pdf->render();
        \App\Branding::stamp($pdf);
        $pdf->getCanvas()->page_text(32, $pdf->getCanvas()->get_height() - 26, 'Page {PAGE_NUM} of {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('Helvetica'), 9);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="register.pdf"']);
    }

    private function read($file, $columns)
    {
        $e = $this->e;
        $zip = new \ZipArchive;
        $e->check($zip->open($file->path()) === true, 'Invalid workbook.');
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $part = $zip->statIndex($i);
            $size += $part['size'];
            $e->check($size <= 25000000 && $i < 100 && ! preg_match('/vbaProject|externalLinks/i', $part['name']), 'Unsupported workbook.');
        }
        $zip->close();
        if (app()->environment('testing') && $this->validationProbe) {
            ($this->validationProbe)();
        }
        try {
            $reader = new Reader;
            $info = $reader->listWorksheetInfo($file->path())[0];
            $e->check($info['totalRows'] <= 10001 && $info['totalColumns'] === count($columns), 'Check row limit and columns.');
            $reader->setReadDataOnly(true)->setLoadSheetsOnly([$info['worksheetName']]);
            $sheet = $reader->load($file->path())->getSheet(0);
            $e->check($sheet->getHighestRow() <= 10001 && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn()) === count($columns), 'Unexpected worksheet dimensions.');
            $rows = $sheet->toArray(null, false, false);
        } catch (\Throwable $ex) {
            $e->check(false, 'Invalid workbook. Use the template with up to 10000 rows.');
        }
        $e->check(array_shift($rows) === $columns && count($rows) > 0, 'Use the current template headers and supply records.');

        return $rows;
    }

    private function insert($kind, $d)
    {
        $e = $this->e;
        $unit = $this->orgCache[$d['unit_code']] ??= $e->units('registry.import')->where('code', $d['unit_code'])->first();
        $e->check($unit, 'Invalid or inaccessible organisation.');
        $rules = $this->policy[$unit->id] ??= \App\Scope::sheetPolicy($unit->id);
        if ($rules['import_reject_repeated_keys'] ?? 0) {
            $key = match ($kind) {
                'staff' => $d['official'] ?? null,'learner' => filled($d['admission'] ?? null) ? $unit->id.'|'.$d['admission'] : null,'school' => $d['code'] ?? null,
                'staff-update','learner-update','school-update' => $d['identifier'] ?? null,default => null
            };
            if (filled($key)) {
                $key = mb_strtolower(trim((string) $key));
                $e->check(! isset($this->seenKeys[$key]), 'Repeated workbook identity. Submit each record once.');
                $this->seenKeys[$key] = true;
            }
        }
        $e->check($rules["allow_$kind"] ?? ! in_array($kind, \App\Scope::CLOSED_IMPORTS, true), 'This import is disabled for the target organisation.');
        if ($rules['import_manager_confirm'] ?? 0) {
            $e->allow('reports.manage', $unit->id);
        }
        foreach ($rules as $key => $mode) {
            if (! str_starts_with($key, "column_$kind:")) {
                continue;
            }
            $field = explode(':', $key, 2)[1];
            $present = filled($d[$field] ?? null);
            $e->check($mode !== 2 || $present, "Provide $field.");
            $e->check($mode !== 0 || ! $present, "The $field column is disabled here.");
        }
        if (str_ends_with($kind, '-update')) {
            $e->check(\App\Scope::resolve($unit->id, 'contact_updates')->amount, 'Updates disabled.');
            $module = explode('-', $kind)[0];
            if ($module === 'school') {
                $e->allow('school.edit', $unit->id);
                $e->check($unit->kind === 'school' && $unit->code === $d['identifier'], 'School code must match.');
                $table = 'school_profiles';
                $key = ['unit_id' => $unit->id];
                $fields = ['head', 'address', 'phone', 'email'];
            } else {
                $e->allow("$module.edit", $unit->id);
                $e->allow("$module.private", $unit->id);
                $person = $e->people($module)->where('h.unit_id', $unit->id)->where('p.identifier', $d['identifier'])->lockForUpdate()->first();
                $e->check($person, 'Identifier does not match the organisation.');
                $table = 'people';
                $key = ['id' => $person->id];
                $fields = $module === 'staff' ? ['phone', 'email', 'address', 'emergency'] : ['emergency'];
            }
            $changes = array_filter(collect($d)->only($fields)->all(), fn ($v) => $v !== null && $v !== '');
            $e->check(count($changes) > 0, 'Supply a contact value to update.');
            foreach ($changes as $field => $v) {
                validator([$field => $v], [$field => $field === 'email' ? 'email|max:150' : ($field === 'phone' ? 'string|max:32' : 'string|max:160')])->validate();
            }
            $before = DB::table($table)->where($key)->lockForUpdate()->first();
            $hash = hash('sha256', json_encode($before));
            $e->check(! isset($this->expected[$d['identifier']]) || hash_equals($this->expected[$d['identifier']], $hash), 'Record changed since preview.');
            $e->check(! isset($this->versions[$d['identifier']]), 'Duplicate update identifier.');
            $this->versions[$d['identifier']] = $hash;
            $module === 'staff' && isset($changes['email']) && \App\StaffEmail::own((int) $person->id, $changes['email']);
            DB::table($table)->updateOrInsert($key, array_diff_key($changes, $module === 'staff' ? ['email' => 1] : []));
            Registry::audit('registry.contact.update', ['module' => $module, 'target' => $key, 'fields' => array_keys($changes)]);

            return;
        }
        if (in_array($kind, ['guardian', 'placement'])) {
            $p = $e->people('learner')->where('p.identifier', $d['identifier'])->where('h.unit_id', $unit->id)->lockForUpdate()->first();
            $e->check($p, 'Unknown learner for this school.');
            $data = $e->data($kind, $d);
            if ($kind === 'placement') {
                $e->check(! DB::table('placements')->where(['person_id' => $p->id, 'starts' => $data['starts'], 'class_id' => $data['class_id']])->exists(), 'Duplicate placement.');
                $e->place($p->id, $unit->id, $p->history, $data);
            } else {
                $e->allow('learner.edit', $unit->id);
                $e->allow('learner.private', $unit->id);
                $key = ['name' => $data['name'], 'phone' => $data['phone'], 'unit_id' => $unit->id];
                $gid = DB::table('guardians')->where($key)->value('id') ?? DB::table('guardians')->insertGetId($key);
                $links = DB::table('guardian_links')->where('person_id', $p->id);
                $e->check(! (clone $links)->where('guardian_id', $gid)->exists(), 'Guardian already linked.');
                $primary = ! empty($data['primary_contact']);
                $e->check(! $primary || ! $links->where('primary_contact', 1)->exists(), 'Primary contact already exists.');
                DB::table('guardian_links')->insert(['person_id' => $p->id, 'guardian_id' => $gid, 'relationship' => $data['relationship'], 'primary_contact' => $primary ?: null]);
            }

            return;
        }
        if ($kind !== 'school') {
            if ($kind === 'staff') {
                $e->check(! empty($d['official']), 'Bulk staff registration requires official number for duplicate protection.');
            }
            $e->register($kind, $unit->id, $d);

            return;
        }
        $e->check($unit->kind === 'lgea', 'Use an education authority.');
        $profile = $e->data('school', $d, $unit->id);
        if (isset($profile['community'])) {
            $e->check(DB::table('catalog')->find($profile['community'])->parent_id == ($profile['ward'] ?? null), 'Community must match ward.');
        }
        $key = validator($d, ['code' => 'required|alpha_dash:ascii|max:32|unique:units', 'name' => 'required|string|max:120'])->validate();
        $key['classification_id'] = DB::table('classifications')->where(['code' => $d['classification'], 'active' => 1])->value('id');
        $key['lga_id'] = DB::table('lgas')->where('code', $d['lga'])->value('id');
        $e->check($key['classification_id'] && $key['lga_id'], 'Invalid classification or LGA.');
        app(Registry::class)->create(auth()->user(), $key + ['parent_id' => $unit->id, 'kind' => 'school']);
        $id = DB::table('units')->where('code', $key['code'])->value('id');
        $e->allow('school.edit', $id);
        DB::table('school_profiles')->insert($profile + ['unit_id' => $id]);
    }

    private array $policy = [];

    private array $seenKeys = [];

    public function columns($kind)
    {
        $home = \App\Scope::home('registry.import');
        abort_unless($home, 403);
        $p = \App\Scope::sheetPolicy($home);
        $this->e->check($p["allow_$kind"] ?? ! in_array($kind, \App\Scope::CLOSED_IMPORTS, true), 'This import type is disabled.');

        $hidden = [];
        $scoped = DB::table('catalog')->where(['type' => $kind.'_field', 'active' => 1])->whereNotNull('scope_id')->get();
        if ($scoped->isNotEmpty()) {
            $allowed = $this->e->units('registry.import')->pluck('units.id')->merge(\App\Scope::path($home));
            foreach ($scoped as $field) {
                if (! $allowed->contains($field->scope_id)) {
                    $hidden[] = 'x_'.$field->code;
                }
            }
        }

        return array_values(array_filter($this->baseColumns($kind), fn ($key) => ! in_array($key, $hidden, true) && ($p["column_$kind:$key"] ?? 1) !== 0));
    }

    public function baseColumns($kind)
    {
        $e = $this->e;
        $columns = str_ends_with($kind, '-update') ? ['unit_code', 'identifier', ...match ($kind) {
            'school-update' => ['head', 'address', 'phone', 'email'],'staff-update' => ['phone', 'email', 'address', 'emergency'],default => ['emergency']
        }] : ['unit_code', ...(in_array($kind, ['guardian', 'placement']) ? ['identifier'] : []), ...($kind === 'school' ? ['code', 'name', 'classification', 'lga'] : []), ...array_keys($e->fields($kind))];

        return $columns;
    }

    public function previewRows($rows, $columns, $kind, $hook = null)
    {
        $e = $this->e;
        $e->beginChunk();
        $this->seenKeys = $this->policy = $this->orgCache = [];
        $this->versions = [];
        $errors = [];
        $stop = \App\Scope::resolve(\App\Scope::home('registry.import'), 'import_stop_first_error')->amount;
        DB::beginTransaction();
        try {
            foreach ($rows as $i => $row) {
                if ($errors && $stop) {
                    break;
                }
                if ($hook) {
                    $hook('preview');
                }
                try {
                    DB::transaction(function () use ($row, $kind, $columns, $e) {
                        foreach ($row as $cell) {
                            $e->check((is_scalar($cell) || is_null($cell)) && ! str_starts_with((string) $cell, '='), 'Use plain values only.');
                        }
                        $this->insert($kind, array_combine($columns, $row));
                    });
                } catch (\Illuminate\Validation\ValidationException $ex) {
                    $errors[] = [$i + 2, collect($ex->errors())->flatten()->first()];
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $ex) {
                    $errors[] = [$i + 2, 'Access denied or invalid organisation.'];
                }
            }
        } finally {
            DB::rollBack();
        }

        return [$errors, $this->versions];
    }

    public function executeRows($columns, $rows, $kind, $expected, $hook = null)
    {
        $this->e->beginChunk();
        $this->seenKeys = $this->policy = $this->orgCache = [];
        $this->expected = $expected;
        foreach ($rows as $row) {
            $this->insert($kind, array_combine($columns, $row));
            if ($hook) {
                $hook('row');
            }
        }
    }

    public function handle(Request $r, string $kind, ?string $batch = null)
    {
        $e = $this->e;
        $units = $e->units('registry.import');
        abort_unless($units->exists(), 403);
        $this->versions = $this->expected = [];
        $this->seenKeys = $this->policy = $this->orgCache = [];
        $e->beginChunk();
        $columns = $this->columns($kind);
        $scope = \App\Scope::home('registry.import');
        $threshold = \App\Scope::resolve($scope, 'queue_threshold')->amount;
        if ($batch) {
            return DB::transaction(function () use ($batch, $kind, $columns, $e, $r, $threshold, $scope) {
                $b = DB::table('import_batches')->where(['user_id' => auth()->id(), 'kind' => $kind])->lockForUpdate()->find($batch);
                abort_unless($b, 404);
                abort_if($b->completed || $b->state !== 'preview' || ! $b->payload || ($b->expires_at ?? $b->created_at) < now()->toDateTimeString(), 409);
                [$original,$rows,$errors,$this->expected] = decrypt($b->payload);
                if ($r->isMethod('get') && $r->boolean('review')) {
                    foreach (array_unique(array_column($rows, 0)) as $code) {
                        $e->check($e->units('registry.import')->where('code', $code)->exists(), 'Batch contains an organisation outside your scope.');
                    }

                    return view('education.preview', compact('kind', 'columns', 'rows') + ['issues' => $errors, 'id' => $batch]);
                }
                if ($r->isMethod('get')) {
                    return $this->book('errors', ['Errors' => [['Row', 'Issue'], ...$errors]]);
                }
                $e->check(count($rows) <= \App\Scope::resolve($scope, 'import_rows')->amount && ! $errors && $original === $columns, 'Correct errors or download a fresh template.');
                if (count($rows) > $threshold) {
                    DB::table('import_batches')->where('id', $batch)->update(['state' => 'queued']);
                    Registry::audit('batch.queued', ['batch' => $batch]);

                    return redirect('/imports/'.$batch);
                }
                foreach (array_chunk($rows, 50) as $chunk) {
                    foreach ($chunk as $row) {
                        $this->insert($kind, array_combine($columns, $row));
                    }
                }
                DB::table('import_batches')->where('id', $batch)->update(['completed' => now(), 'payload' => '', 'state' => 'completed', 'progress' => count($rows)]);
                \App\Library::send('import.complete', $scope, $batch);
                Registry::audit('registry.imported', ['batch' => $batch, 'count' => count($rows)]);

                return redirect('/registry/'.(in_array($kind, ['guardian', 'placement']) ? 'learner' : explode('-', $kind)[0]))->with('status', count($rows).' records imported.');
            });
        }
        if ($r->isMethod('get')) {
            $codes = [['Type', 'Code', 'Name']];
            foreach (DB::table('catalog')->where('active', 1)->get() as $o) {
                if (str_ends_with($o->type, '_field') && ($o->type !== $kind.'_field' || ! in_array('x_'.$o->code, $columns, true))) {
                    continue;
                }
                $codes[] = [$o->type, $o->code, $o->name];
            }
            foreach ($units->get() as $u) {
                $codes[] = [$u->kind, $u->code, $u->name];
            }
            if ($kind === 'school') {
                foreach (['lgas', 'classifications'] as $table) {
                    foreach (DB::table($table)->when($table === 'classifications', fn ($q) => $q->where('active', 1))->get() as $o) {
                        $codes[] = [$table, $o->code, $o->name];
                    }
                }
            }
            if (in_array($kind, ['learner', 'placement'])) {
                foreach (DB::table('class_groups')->whereIn('unit_id', $units->select('units.id'))->get() as $o) {
                    $codes[] = ['class_id', $o->id, $o->name];
                }
            }

            return $this->book($kind.'-template', ['Data' => [$columns], 'Codes' => $codes]);
        }
        $r->validate(['file' => 'required|file|max:'.\App\Scope::resolve($scope, 'upload_kb')->amount.'|extensions:xlsx']);
        $rows = $this->read($r->file('file'), $columns);
        $e->check(count($rows) <= \App\Scope::resolve($scope, 'import_rows')->amount, 'Too many rows for the applicable policy.');
        $queued = count($rows) > $threshold;
        $errors = [];
        if (! $queued) {
            [$errors,$this->versions] = $this->previewRows($rows, $columns, $kind);
        }
        DB::table('import_batches')->whereNull('completed')->where('expires_at', '<', now())->where('payload', '!=', '')->update(['payload' => '']);
        $id = (string) \Illuminate\Support\Str::uuid();
        DB::table('import_batches')->insert(['id' => $id, 'user_id' => auth()->id(), 'kind' => $kind, 'payload' => encrypt([$columns, $rows, $errors, $this->versions]), 'state' => $queued ? 'validating' : 'preview', 'failures' => count($errors), 'expires_at' => now()->addHours(\App\Scope::resolve($scope, 'retention_hours')->amount), 'count' => count($rows), 'created_at' => now()]);
        if ($queued) {
            Registry::audit('batch.upload', ['batch' => $id]);

            return redirect('/imports/'.$id);
        } Registry::audit('registry.preview', ['batch' => $id, 'errors' => count($errors)]);

        return view('education.preview', compact('kind', 'columns', 'rows', 'id') + ['issues' => $errors]);
    }
}
