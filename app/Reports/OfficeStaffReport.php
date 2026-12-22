<?php

namespace App\Reports;

use App\Education;
use App\OfficeStaff;
use App\Ops;
use App\StaffRecord;
use App\Ui;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Management staff (App\OfficeStaff): the list of people, /office-staff, and the count of each department,
 * /office-staff/departments. Both show the offices where the officer holds staff.view, headquarters and LGEAs.
 */
class OfficeStaffReport extends Definition
{
    const PER_PAGE = 25;

    const NO_HEAD = 'Not named yet';

    private ?array $people = null;

    public function __construct(private bool $departments = false) {}

    public function key(): string
    {
        return $this->departments ? 'management-staff-by-department' : 'management-staff';
    }

    public function title(): string
    {
        return $this->departments ? 'Management staff by department' : 'Management staff';
    }

    public function permission(): string
    {
        return 'staff.view';
    }

    public function scope(): string
    {
        return 'SUBEB headquarters and LGEA offices in your area';
    }

    public function filters(Request $r): array
    {
        return array_filter($r->validate(['office' => 'nullable|integer', 'department' => 'nullable|integer', 'gender' => 'nullable|in:male,female', 'record' => 'nullable|in:missing,complete,checked', 'q' => 'nullable|string|max:80']), fn ($v) => $v !== null && $v !== '');
    }

    public function describe(array $f): array
    {
        $name = fn ($table, $id, $all) => $id ? (string) DB::table($table)->where('id', $id)->value('name') : $all;

        return ['Office' => $name('units', $f['office'] ?? null, 'All offices'), 'Department' => $name('catalog', $f['department'] ?? null, 'All'), 'Gender' => ucfirst($f['gender'] ?? 'all'),
            'Record' => ['missing' => 'Not complete', 'complete' => 'Complete, not checked', 'checked' => 'Checked'][$f['record'] ?? ''] ?? 'All', 'Search' => $f['q'] ?? 'None'];
    }

    public function columns(): array
    {
        $text = fn ($label) => ['label' => $label, 'type' => 'text'];
        $n = fn ($label) => ['label' => $label, 'type' => 'int'];

        return $this->departments
            ? ['name' => $text('Department'), 'office' => $text('Office'), 'head' => $text('Head of department'), 'male' => $n('Male'), 'female' => $n('Female'), 'total' => $n('Total')]
            : ['name' => $text('Name'), 'number' => $text('User ID'), 'file' => $text('File number'), 'office' => $text('Office'), 'department' => $text('Department'), 'designation' => $text('Designation'), 'gender' => $text('Gender'), 'phone' => $text('Phone'), 'status' => ['label' => 'Status', 'type' => 'status']];
    }

    public function totals(): array
    {
        return $this->departments ? ['male', 'female', 'total'] : [];
    }

    public function series(): array
    {
        return ['male' => ['Male', 'blue'], 'female' => ['Female', 'pink']];
    }

    public function percent(): bool
    {
        return false;
    }

    public function bar(array $row): array
    {
        return ['male' => $row['male'], 'female' => $row['female']];
    }

    /** Everybody in the offices the officer may see, before the filters: office, department, its head first. */
    public function people(): array
    {
        return $this->people ??= app(Education::class)->people('staff')->join('units as u', 'u.id', 'h.unit_id')->whereIn('u.kind', OfficeStaff::KINDS)->leftJoin('catalog as d', 'd.id', 'h.department')->leftJoin('catalog as g', 'g.id', 'p.gender')
            ->leftJoin('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))->leftJoin('catalog as t', 't.id', 'a.designation')->leftJoin('catalog as s', 's.id', 'a.employment')->leftJoin('staff_details as sd', 'sd.person_id', 'p.id')
            ->orderByRaw("u.kind = 'hq' desc")->orderBy('u.name')->orderByRaw('d.position is null')->orderBy('d.position')->orderBy('d.name')->orderByRaw('coalesce(t.eligible, 0) desc')->orderByRaw('coalesce(t.position, 9999)')->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id')
            ->addSelect('p.phone', 'p.middle_name', 'p.extra as tags', 'u.name as office', 'd.id as department_id', 'd.name as department', 'g.code as sex', 'g.name as gender_name', 't.name as designation', 't.eligible as leads', 's.name as state', 's.eligible as serving', 'sd.complete', 'sd.checked_at')->get()->all();
    }

    public function rows(array $f): array
    {
        $q = mb_strtolower(trim($f['q'] ?? ''));
        $fits = fn ($p) => (empty($f['office']) || (int) $p->unit_id === (int) $f['office'])
            && (empty($f['department']) || (int) $p->department_id === (int) $f['department'])
            && (empty($f['gender']) || $p->sex === 'gender-'.$f['gender'])
            && match ($f['record'] ?? null) { 'missing' => (int) $p->complete < 100, 'complete' => (int) $p->complete === 100 && ! $p->checked_at, 'checked' => (bool) $p->checked_at, default => true }
            && ($q === '' || str_contains(mb_strtolower("$p->first_name $p->middle_name $p->surname $p->first_name $p->surname $p->designation"), $q) || mb_strtolower($p->identifier) === $q || mb_strtolower((string) $p->official) === $q);
        $people = array_values(array_filter($this->people(), $fits));
        if ($this->departments) {
            return self::count($people);
        }
        $opens = StaffRecord::opens();

        return array_map(fn ($p) => ['name' => trim("$p->surname, $p->first_name $p->middle_name"), 'number' => $p->identifier, 'file' => (string) $p->official, 'office' => $p->office, 'department' => $p->department ?? 'Not set',
            'designation' => $p->designation ?? 'Not set', 'gender' => $p->gender_name ?? 'Not set',
            // Phone numbers only for those who may open the record.
            'phone' => isset($opens[$p->unit_id]) ? (string) $p->phone : '', 'status' => $p->state ?? 'Not set',
            '_unit' => (int) $p->unit_id, '_department' => (int) $p->department_id, '_id' => (int) $p->id, '_active' => (bool) $p->serving, '_leads' => (bool) $p->leads, '_sex' => str_replace('gender-', '', (string) $p->sex), '_open' => isset($opens[$p->unit_id]),
            '_complete' => (int) $p->complete, '_checked' => (bool) $p->checked_at, '_initials' => Ui::initials("$p->first_name $p->surname"), '_sample' => str_contains((string) $p->tags, '"sample":true')], $people);
    }

    /** One row for each department that has somebody, with who leads it. */
    public static function count(array $people): array
    {
        $rows = [];
        foreach ($people as $p) {
            $k = $p->unit_id.':'.($p->department_id ?? 0);
            $rows[$k] ??= ['name' => $p->department ?? 'Department not set', 'office' => $p->office, 'head' => self::NO_HEAD, 'male' => 0, 'female' => 0, 'total' => 0, '_unit' => (int) $p->unit_id, '_department' => (int) $p->department_id];
            $rows[$k]['total']++;
            $p->sex === 'gender-male' && $rows[$k]['male']++;
            $p->sex === 'gender-female' && $rows[$k]['female']++;
            if ($p->leads && $rows[$k]['head'] === self::NO_HEAD) {
                $rows[$k]['head'] = "$p->first_name $p->surname, $p->designation";
            }
        }

        return array_values($rows);
    }

    public function page(Request $r)
    {
        $offices = OfficeStaff::offices(app(Education::class), 'staff.view');
        abort_if($offices->isEmpty(), 403);
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS), 'page' => 'nullable|integer|min:1']);
        if (! $r->filled('office') && $offices->count() === 1) {
            $r->merge(['office' => $offices->first()->id]);
        }
        $f = $this->filters($r);
        $office = $offices->firstWhere('id', $f['office'] ?? 0);
        abort_if(isset($f['office']) && ! $office, 403);
        $result = $this->result($r);
        if ($r->filled('export')) {
            return Reports::export($result, $r->input('export'));
        }
        $at = max(1, $r->integer('page', 1));
        $rows = new LengthAwarePaginator(array_slice($result->rows, ($at - 1) * self::PER_PAGE, self::PER_PAGE), count($result->rows), self::PER_PAGE, $at, ['path' => $r->url(), 'query' => $f]);
        $here = array_values(array_filter($this->people(), fn ($p) => ! $office || (int) $p->unit_id === (int) $office->id));

        return view($this->departments ? 'office-staff.departments' : 'office-staff.index', ['d' => $this, 'f' => $f, 'result' => $result, 'rows' => $rows, 'offices' => $offices, 'office' => $office, 'here' => $here,
            'all' => collect($this->people())->countBy('unit_id'), 'counts' => collect(self::count($here))->keyBy('_department'),
            'departments' => $office ? OfficeStaff::departments($office->kind, array_map(fn ($p) => $p->department_id, $here)) : collect(),
            'canExport' => Reports::canExport(), 'canAdd' => $office ? Ops::can('staff.onboard', (int) $office->id) : OfficeStaff::offices(app(Education::class))->isNotEmpty()]);
    }
}
