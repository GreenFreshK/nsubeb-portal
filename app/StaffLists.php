<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The lists a staff record is filled in from, /staff-lists (owner request, 20 December 2026): qualifications, areas of
 * specialization, ranks, designations, grade levels and employers. Subjects have their own page, /standards/subjects.
 *
 * Marks on an entry: employer "eligible" = the government pays, so a file number, rank and grade level are expected.
 * staff_qualification "section" higher = ask which higher degree; "mandatory" = ask which teaching qualification;
 * "eligible" = the holder is qualified to teach.
 */
class StaffLists extends ChoiceLists
{
    const LISTS = ['highest' => 'staff_qualification', 'higher' => 'higher_degree', 'teaching' => 'teaching_qualification', 'specialization' => 'specialization',
        'rank' => 'staff_rank', 'designation' => 'designation', 'grade' => 'grade_level', 'employer' => 'employer',
        'subeb-department' => 'subeb_department', 'lgea-department' => 'lgea_department', 'office-designation' => 'office_designation'];

    const PAGE = '/staff-lists';

    const WORD = 'name';

    const AUDIT = 'staff.list';

    const POSITION = 500;

    const HEAD = 'designation-head-teacher';

    // What each list starts with. Headquarters changes them on the page.
    const START = [
        'higher_degree' => 'PhD,Masters,Postgraduate Diploma',
        'teaching_qualification' => 'NCE,PGDE,B.Ed,B.Sc (Ed),B.A (Ed),M.Ed,PhD (Education),ACE,Diploma in Education,TC II',
        'specialization' => 'English Language,Mathematics,Basic Science,Basic Technology,Social Studies,Civic Education,Islamic Studies,Christian Religious Studies,Agricultural Science,Home Economics,Computer Science,Physical and Health Education,Cultural and Creative Arts,Business Studies,Hausa,Arabic,French,History,Geography,Biology,Chemistry,Physics,Primary Education Studies,Early Childhood Education,Special Education,Guidance and Counselling,Educational Administration,Library Science,Accounting,Public Administration',
        'staff_rank' => 'Assistant Education Officer,Education Officer II,Education Officer I,Senior Education Officer,Principal Education Officer II,Principal Education Officer I,Assistant Chief Education Officer,Chief Education Officer,Assistant Director,Deputy Director,Director,Classroom Teacher III,Classroom Teacher II,Classroom Teacher I,Senior Classroom Teacher,Clerical Officer,Senior Clerical Officer,Chief Clerical Officer,Executive Officer,Administrative Officer,Office Assistant',
        'designation' => 'Assistant Head Teacher,Subject Teacher,Form Master,Form Mistress,Caregiver,Guidance Counsellor,Librarian,Sports Master,Bursar,Store Keeper,Cleaner,Security Guard',
        'grade_level' => 'GL 01,GL 02,GL 03,GL 04,GL 05,GL 06,GL 07,GL 08,GL 09,GL 10,GL 12,GL 13,GL 14,GL 15,GL 16,GL 17',
    ];

    const QUALIFICATIONS = [
        ['Higher degree with teaching qualification', 'higher', 1, 1], ['Higher degree without teaching qualification', 'higher', 0, 0],
        ['First degree with teaching qualification', null, 1, 1], ['First degree without teaching qualification', null, 0, 0],
        ['HND with teaching qualification', null, 1, 1], ['HND without teaching qualification', null, 0, 0],
        ['NCE', null, 1, 0], ['ACE', null, 1, 0], ['Diploma in Education', null, 1, 0], ['ND', null, 0, 0], ['OND', null, 0, 0], ['TC II', null, 1, 0], ['Others', null, 0, 0],
    ];

    // Departments of headquarters, from the Board's own list of December 2026, and the usual ones of an LGEA.
    const DEPARTMENTS = [
        'subeb_department' => ['Office of the Executive Chairman', 'Office of the Board Secretary', 'Administration and Supplies', 'Finance and Accounts', 'Physical Planning', 'Social Mobilization', 'Planning, Research and Statistics', 'Academic Services', 'Procurement', 'Internal Audit', 'Monitoring and Evaluation', 'Teacher Professional Development', 'Information and Protocol Unit'],
        'lgea_department' => ['Office of the Education Secretary', 'Administration and Supplies', 'Finance and Accounts', 'Academic Services', 'Planning, Research and Statistics', 'Social Mobilization', 'Monitoring and Evaluation', 'Physical Planning'],
    ];

    // Designations of management staff. 1 = leads a department: shown first, and only the office gives it.
    const OFFICE = ['Executive Chairman' => 1, 'Permanent Member' => 1, 'Board Secretary' => 1, 'Education Secretary' => 1, 'Director' => 1, 'Acting Director' => 1, 'Head of Department' => 1, 'Head of Unit' => 1, 'Deputy Director' => 0, 'Assistant Director' => 0, 'Head of Section' => 0,
        'Principal Officer' => 0, 'Senior Officer' => 0, 'Administrative Officer' => 0, 'Education Officer' => 0, 'School Supervisor' => 0, 'Planning Officer' => 0, 'Statistician' => 0, 'EMIS Officer' => 0, 'ICT Officer' => 0, 'Accountant' => 0, 'Internal Auditor' => 0, 'Procurement Officer' => 0,
        'Engineer' => 0, 'Quantity Surveyor' => 0, 'Social Mobilization Officer' => 0, 'Information Officer' => 0, 'Protocol Officer' => 0, 'Store Officer' => 0, 'Confidential Secretary' => 0, 'Clerical Officer' => 0, 'Office Assistant' => 0, 'Driver' => 0, 'Security Guard' => 0, 'Cleaner' => 0];

    const EMPLOYERS = ['SUBEB' => 1, 'LGEA' => 1, 'PTA' => 0, 'FTS' => 0, 'Volunteer' => 0, 'Others' => 0];

    /** The lists as they start. Entries already there, also removed or renamed ones, are left alone. */
    public static function seed(): void
    {
        $add = fn (string $type, string $name, int $position, array $more = []) => DB::table('catalog')->insertOrIgnore(['type' => $type, 'code' => Str::limit($type.'-'.Str::slug($name), 64, ''), 'name' => $name, 'position' => $position] + $more + ['eligible' => 0]);
        foreach (self::START as $type => $names) {
            foreach (explode(',', $names) as $i => $name) {
                $add($type, $name, 10 + $i);
            }
        }
        foreach (self::QUALIFICATIONS as $i => [$name, $section, $teaching, $ask]) {
            $add('staff_qualification', $name, 10 + $i, ['section' => $section, 'eligible' => $teaching, 'mandatory' => $ask]);
        }
        $i = 10;
        foreach (self::EMPLOYERS as $name => $paid) {
            $add('employer', $name, $i++, ['eligible' => $paid]);
        }
        foreach (self::DEPARTMENTS as $type => $names) {
            foreach ($names as $i => $name) {
                $add($type, $name, 10 + $i);
            }
        }
        $i = 10;
        foreach (self::OFFICE as $name => $leads) {
            $add('office_designation', $name, $i++, ['eligible' => $leads]);
        }
    }

    /** The entries on offer, "Others" last. $keep: entries already on a record, offered there even when removed since. */
    public static function of(string $type, array $keep = [])
    {
        return DB::table('catalog')->where('type', $type)->where(fn ($q) => $q->where('active', 1)->orWhereIn('id', array_filter($keep)))->orderByRaw("name in ('Other', 'Others')")->orderBy('position')->orderBy('name')->get(['id', 'code', 'name', 'eligible', 'mandatory', 'section']);
    }

    protected function splitter(string $type): string
    {
        // "Planning, Research and Statistics" is one department.
        return str_ends_with($type, '_department') ? '/[;\n\r]+/' : parent::splitter($type);
    }

    protected function marks(string $type): array
    {
        return match ($type) {
            'office_designation' => ['eligible' => request()->boolean('leads')],
            'staff_qualification' => ['section' => request()->boolean('higher') ? 'higher' : null, 'eligible' => request()->boolean('qualified'), 'mandatory' => request()->boolean('qualified')],
            'employer' => ['eligible' => request()->boolean('paid')], default => []
        };
    }

    protected function allowed(object $row, string $action): void
    {
        $this->e->check($row->code !== self::HEAD || $action === 'restore', "The portal uses $row->name for the name on certificates, so it stays as it is.");
    }

    public function index()
    {
        abort_unless(Ops::root('references.manage'), 403);
        $all = DB::table('catalog')->whereIn('type', self::LISTS)->orderBy('position')->orderBy('name')->get();
        $live = DB::table('people')->where('kind', 'staff')->whereNull('archived_at')->select('id');
        $used = collect();
        foreach (['highest', 'higher_type', 'specialization', 'rank', 'grade', 'employer'] as $column) {
            $used = $used->union(DB::table('staff_details')->whereIn('person_id', $live)->whereNotNull($column)->groupBy($column)->selectRaw("`$column` as id, count(*) as n")->pluck('n', 'id'));
        }
        $used = $used->union(DB::table('staff_choices')->whereIn('person_id', $live)->groupBy('choice')->selectRaw('choice, count(*) as n')->pluck('n', 'choice'))
            ->union(DB::table('appointments')->where('current', 1)->whereIn('person_id', $live)->whereNotNull('designation')->groupBy('designation')->selectRaw('designation, count(*) as n')->pluck('n', 'designation'));

        $used = $used->union(DB::table('postings')->where('current', 1)->whereIn('person_id', $live)->whereNotNull('department')->groupBy('department')->selectRaw('department, count(*) as n')->pluck('n', 'department'));

        return view('staff-lists', ['lists' => collect(self::LISTS)->map(fn ($type) => (object) ['active' => $all->where('type', $type)->where('active', 1), 'removed' => $all->where('type', $type)->where('active', 0)]), 'used' => $used]);
    }
}
