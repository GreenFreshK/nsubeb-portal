<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Management staff (owner request, 20 December 2026): the people who work at SUBEB headquarters and at each LGEA, by
 * department. They are staff like those of a school, with the same basic details, user ID, login and record, but they are
 * posted to an office and a department (postings.department) and never appear among school staff.
 *
 * Who: staff.onboard at the office itself. Headquarters reaches every office, an LGEA its own, a school none. The
 * departments and the designations are lists headquarters keeps on /staff-lists.
 */
class OfficeStaff extends BulkStaff
{
    const COLUMNS = ['No.', 'First name', 'Middle name', 'Surname', 'Gender', 'Religion', 'Date of birth', 'Designation'];

    const FIELDS = ['first_name', 'middle_name', 'surname', 'gender', 'religion', 'birth', 'designation'];

    const PAGE = '/office-staff/bulk';

    const PLACE = 'office';

    const KINDS = ['hq', 'lgea'];

    private ?object $department = null;

    /** Offices where the signed-in officer holds the right, headquarters first. */
    public static function offices(Education $e, string $right = 'staff.onboard')
    {
        return $e->units($right)->whereIn('units.kind', self::KINDS)->orderByRaw("units.kind = 'hq' desc")->orderBy('units.name')->get(['units.id', 'units.name', 'units.kind'])->each(fn ($u) => [$u->lgea, $u->lgea_id] = [null, null]);
    }

    public static function type(string $kind): string
    {
        return $kind === 'hq' ? 'subeb_department' : 'lgea_department';
    }

    /** Departments an office can have. */
    public static function departments(string $kind, array $keep = [])
    {
        return StaffLists::of(self::type($kind), $keep);
    }

    protected function schools()
    {
        return self::offices($this->e);
    }

    protected function work(Request $r): object
    {
        $office = $this->school($r);
        $this->department = $office ? self::departments($office->kind)->firstWhere('id', $r->integer('department')) : null;
        $this->e->check($this->department, 'Choose the department.');

        return $this->e->ref('work', 'work-non-teaching');
    }

    protected function about(Request $r): array
    {
        $office = $this->school($r);
        $r->filled('department') && $this->work($r);

        return [$office, $this->department->name ?? 'Department: ________________', $office ? self::rowLimit($office->id) : Ops::POLICIES['bulk_admission_rows'][0]];
    }

    protected function choose()
    {
        return view('staff.school', ['schools' => $this->schools(), 'title' => 'Add management staff', 'subtitle' => 'Staff of SUBEB headquarters or of an LGEA, by department.', 'action' => self::PAGE, 'office' => true]);
    }

    protected function extras(object $office): array
    {
        return ['office' => true, 'departments' => self::departments($office->kind), 'designations' => StaffLists::of('office_designation'), 'department' => request()->integer('department')];
    }

    protected function lists(): array
    {
        return parent::lists() + [7 => StaffLists::of('office_designation')];
    }

    protected function more(array $x, array &$bad): array
    {
        $code = self::match(StaffLists::of('office_designation'), $x['designation'] ?? '');
        if ($code === null) {
            $bad[] = 'the designation is not on the list';
        }
        $x['designation'] = $code ?: null;

        return $x;
    }

    protected function enter(object $office, object $work, array $x): int
    {
        $designation = empty($x['designation']) ? null : $this->e->ref('office_designation', $x['designation']);
        $id = parent::enter($office, $work, array_diff_key($x, ['designation' => 1]));
        DB::table('postings')->where(['person_id' => $id, 'current' => 1])->update(['department' => $this->department->id]);
        $designation && self::designate($id, $designation);

        return $id;
    }

    /** The first designation of somebody just added. */
    private static function designate(int $person, object $designation): void
    {
        $a = DB::table('appointments')->where(['person_id' => $person, 'current' => 1])->first();
        DB::table('appointments')->where('id', $a->id)->update(['designation' => $designation->id, 'snapshot' => json_encode(['designation' => $designation->name] + (json_decode($a->snapshot, true) ?: []))]);
    }

    /** Puts a list into a department without a form, for the sample data. */
    public function load(object $office, object $department, array $rows): array
    {
        $this->department = $department;

        return $this->add($office, $this->e->ref('work', 'work-non-teaching'), $rows, true);
    }

    // ---- Moving -----------------------------------------------------------------------------------------------

    /** Where this officer may put a member of management staff: [office, its departments]. */
    public static function places(Education $e): array
    {
        $lists = array_map(fn ($kind) => self::departments($kind), array_combine(self::KINDS, self::KINDS));

        return self::offices($e)->map(fn ($u) => [$u, $lists[$u->kind]])->all();
    }

    /** To another department, or to another office when the officer is responsible for both. The old posting is kept. */
    public function move(Request $r)
    {
        $d = $r->validate(['person' => 'required|integer', 'place' => ['required', 'regex:/^\d{1,18}:\d{1,18}$/D'], 'reason' => 'nullable|string|max:150'], ['place.required' => 'Choose the department.']);
        [$unit, $department] = array_map('intval', explode(':', $d['place']));
        $message = DB::transaction(function () use ($d, $unit, $department) {
            $p = StaffRecord::load((int) $d['person']);
            abort_unless($p && in_array($p->unit_kind, self::KINDS, true) && (int) $p->user_id !== (int) auth()->id(), 403);
            $this->e->allow('staff.onboard', (int) $p->unit_id);
            $this->e->allow('staff.onboard', $unit);
            $to = DB::table('units')->whereIn('kind', self::KINDS)->find($unit);
            abort_unless($to, 403);
            $new = self::departments($to->kind)->firstWhere('id', $department);
            $this->e->check($new, 'Choose the department from the list.');
            $now = DB::table('postings')->where(['person_id' => $p->id, 'current' => 1])->lockForUpdate()->first();
            $same = (int) $now->unit_id === $unit;
            $this->e->check(! $same || (int) $now->department !== $department, "$p->name already works in $new->name.");
            $reason = trim($d['reason'] ?? '') ?: null;
            if ($same && ! $now->department) {
                // Filling in what was never given is not a move.
                DB::table('postings')->where('id', $now->id)->update(['department' => $department]);
            } else {
                $this->e->history('postings', $p->id, $unit, ['starts' => max(today()->toDateString(), $now->starts), 'posting' => $this->e->ref('posting', 'posting-transfer')->id, 'department' => $department, 'reason' => $reason ?? ($same ? 'Change of department' : 'Change of office')]);
            }
            if (! $same) {
                DB::table('registry_files')->where(['person_id' => $p->id, 'unit_id' => $now->unit_id])->update(['unit_id' => $unit]);
                if ($p->user_id) {
                    DB::table('assignments')->where(['unit_id' => $now->unit_id, 'user_id' => $p->user_id])->whereNull('revoked_at')->update(['revoked_at' => now()]);
                    StaffLogin::belong((int) $p->id, $unit);
                }
            }
            StaffRecord::measure((int) $p->id);
            Registry::audit('office_staff.moved', ['person' => $p->id, 'from' => [$now->unit_id, $now->department], 'to' => [$unit, $department], 'reason' => $reason]);

            return "$p->name now works in $new->name".($same ? '.' : ", $to->name.");
        });

        return back()->with('status', $message);
    }
}
