<?php

namespace App;

use Illuminate\Support\Facades\DB;

/**
 * Shared services for the Phase 6-14 operational modules: module rights, scoped module policies,
 * versioned definitions, workflow history and class-assignment predicates.
 */
class Ops
{
    // Default role grants applied once when a right is first created. Grants remain editable in Manage access.
    const ADMIN = ['platform-super-administrator', 'subeb-administrator'];

    // Rights of KEMIS that head office does not get at first (owner decision, 20 December 2026).
    const KEMIS = ['ai.manage'];

    // Workflow codes accepted by Configuration Centre. The approval, return and release semantics stay in code.
    const WORKFLOWS = ['staff-transfer', 'learner-transfer', 'lesson-note', 'diary-entry', 'result-sheet', 'course', 'requisition', 'inspection'];

    // Families whose HQ versions need a second officer to publish (policy standards_second_officer). Grading systems
    // and the result formats of the levels are exempt: a change is used as soon as it is saved (owner, 19 December 2026).
    const SECOND_OFFICER = ['assessment_scheme'];

    const RIGHTS = [
        'classes.all' => ['lgea-administrator', 'school-administrator', 'head-teacher'],
        'cards.view' => ['lgea-administrator', 'school-administrator', 'head-teacher', 'subeb-management-officer'],
        'cards.issue' => ['school-administrator', 'head-teacher'],
        'cards.manage' => [],
        'attendance.view' => ['subeb-management-officer', 'lgea-administrator', 'education-inspector', 'school-administrator', 'head-teacher', 'teacher'],
        'attendance.mark' => ['school-administrator', 'head-teacher', 'teacher'],
        'attendance.correct' => ['school-administrator', 'head-teacher'],
        'attendance.leave' => ['school-administrator', 'head-teacher', 'lgea-administrator'],
        'attendance.manage' => [],
        'results.view' => ['subeb-management-officer', 'lgea-administrator', 'education-inspector', 'school-administrator', 'head-teacher', 'teacher'],
        'results.enter' => ['school-administrator', 'head-teacher', 'teacher'],
        'results.approve' => ['head-teacher', 'school-administrator'],
        'results.release' => ['head-teacher', 'school-administrator'],
        'results.manage' => [],
        'results.self' => ['learner'],
        'cbt.manage' => ['head-teacher', 'teacher'],
        'content.assign' => [],
        'content.review' => ['academic-standards-officer'],
        'cbt.take' => ['learner'],
        'scheme.manage' => [],
        'scheme.adapt' => ['head-teacher', 'school-administrator'],
        'lesson.write' => ['teacher', 'head-teacher'],
        'lesson.review' => ['head-teacher', 'lgea-administrator', 'education-inspector'],
        'lesson.view' => ['subeb-management-officer', 'lgea-administrator', 'education-inspector', 'school-administrator', 'head-teacher'],
        'library.read' => ['subeb-management-officer', 'lgea-administrator', 'education-inspector', 'school-administrator', 'head-teacher', 'teacher', 'learner', 'library-officer'],
        'library.manage' => ['library-officer'],
        'elearning.author' => ['teacher', 'head-teacher', 'library-officer'],
        'elearning.approve' => ['library-officer'],
        'elearning.learn' => ['learner'],
        'store.view' => ['subeb-management-officer', 'lgea-administrator', 'school-administrator', 'head-teacher', 'store-officer'],
        'store.request' => ['lgea-administrator', 'school-administrator', 'head-teacher', 'store-officer'],
        'store.approve' => ['store-officer', 'lgea-administrator'],
        'store.issue' => ['store-officer'],
        'store.manage' => ['store-officer'],
        'inspection.view' => ['subeb-management-officer', 'lgea-administrator', 'education-inspector', 'school-administrator', 'head-teacher'],
        'inspection.conduct' => ['education-inspector'],
        'inspection.review' => ['lgea-administrator'],
        'inspection.action' => ['school-administrator', 'head-teacher', 'lgea-administrator'],
        'inspection.manage' => [],
        'intelligence.view' => ['subeb-management-officer', 'lgea-administrator', 'school-administrator', 'head-teacher', 'education-inspector'],
        'intelligence.manage' => [],
        'impersonate.view' => ['lgea-administrator'],
        'impersonate.act' => ['lgea-administrator'],
        'branding.manage' => [],
        'reports.export' => ['subeb-management-officer', 'lgea-administrator', 'school-administrator', 'head-teacher'],
        'calendar.manage' => [],
        'calendar.reopen' => [],
        'subjects.manage' => [],
        'grading.manage' => [],
        'formats.manage' => [],
        'ai.manage' => ['kemis-support-lead'],
        'learner.password' => [],
        'staff.onboard' => ['lgea-administrator', 'school-administrator', 'head-teacher', 'emis-officer', 'ict-staff'],
        'staff.password' => [],
        'support.answer' => ['kemis-support', 'kemis-support-lead'],
        'support.manage' => ['kemis-support-lead'],
        'promotion.approve' => [],
        'zones.manage' => ['lgea-administrator', 'emis-officer'],
        'mail.send' => ['subeb-management-officer'],
        'mail.manage' => [],
        'arms.manage' => ['emis-officer', 'school-administrator', 'head-teacher', 'lgea-administrator'],
    ];

    // Display names for /access, grouped by the text before " / ".
    const NAMES = ['mail.send' => 'Staff / Send messages and emails to staff', 'mail.manage' => 'Staff / Email settings, automatic emails and Board addresses', 'support.answer' => 'Customer service / Answer chats', 'support.manage' => 'Customer service / Manage the team, the settings and the report', 'content.assign' => 'Central e-learning / Assign subject developers', 'content.review' => 'Central e-learning / Review and publish lessons, questions, tests and videos', 'impersonate.view' => 'Impersonation / View as (read-only)', 'impersonate.act' => 'Impersonation / Act as', 'branding.manage' => 'Configuration / Portal branding', 'reports.export' => 'Reports / Export PDF, Excel and CSV',
        'calendar.manage' => 'Academic standards / Sessions and terms', 'calendar.reopen' => 'Academic standards / Reopen a closed session or term',
        'subjects.manage' => 'Academic standards / Subjects and class subjects', 'grading.manage' => 'Academic standards / Grading systems',
        'formats.manage' => 'Academic standards / Result formats, behaviour and comments', 'ai.manage' => 'Customer service / Choose the AI service, its model and its use (KEMIS)', 'arms.manage' => 'School / Register the arms of classes', 'zones.manage' => 'LGEA / Political wards and the schools in them', 'promotion.approve' => 'Learners / Approve double promotion', 'learner.password' => 'Learners / Change learner passwords and decide who else may', 'staff.onboard' => 'Staff / Add staff from a list, keep their records, logins and transfers', 'staff.password' => 'Staff / Change staff passwords and decide who else may'];

    // key => [default, minimum, maximum, right needed to change, label]. Ranges are protected resource ceilings.
    const POLICIES = [
        'card_batch_limit' => [200, 1, 500, 'cards.manage', 'Cards per bulk issue or print run'],
        'card_public_initials' => [1, 0, 1, 'cards.manage', 'Show holder initials on public verification'],
        'attendance_weekdays' => [31, 1, 127, 'attendance.manage', 'Working weekdays bitmask (Mon=1 ... Sun=64)'],
        'attendance_edit_days' => [2, 0, 60, 'attendance.manage', 'Days a register stays editable without an approved correction'],
        'mastery_strong' => [75, 1, 100, 'results.manage', 'Topic mastery: "strong" from this percentage'],
        'mastery_developing' => [50, 1, 100, 'results.manage', 'Topic mastery: "developing" from this percentage'],
        'video_watched' => [80, 10, 100, 'content.assign', 'A video counts as watched from this percentage of its length'],
        'marks_decimals' => [1, 0, 1, 'results.manage', 'Decimal places in a mark (1 = 12.5 is allowed, 0 = whole numbers only)'],
        'ai_marks_scan' => [0, 0, 1, 'ai.manage', 'AI may read photos of mark sheets (1 = yes). They carry learners\' names'],
        'ai_confidence' => [85, 50, 100, 'ai.manage', 'AI readings less sure than this (%) must be confirmed by the teacher'],
        'lesson_review_days' => [3, 1, 30, 'scheme.manage', 'Target days for lesson-note review'],
        'store_low_stock_alerts' => [1, 0, 1, 'store.manage', 'Send in-app low stock alerts'],
        'store_approval_threshold' => [0, 0, 100000, 'store.manage', 'Requisition quantity needing approval (0 = always)'],
        'inspection_followup_days' => [14, 1, 365, 'inspection.manage', 'Default action deadline in days'],
        'intelligence_rows' => [50, 10, 500, 'intelligence.manage', 'Rows per intelligence breakdown'],
        'signed_in_days' => [7, 0, 30, 'access-manage', 'Days a person stays signed in on the same device (0 = until the browser is closed)'],
        'impersonation_minutes' => [60, 5, 480, 'access-manage', 'Minutes before an impersonation session expires'],
        'impersonation_default_mode' => [1, 0, 1, 'access-manage', 'Default impersonation mode (1 = act, 0 = view only)'],
        'standards_second_officer' => [1, 0, 1, 'access-manage', 'A second HQ officer must publish assessment schemes made on the Assessment schemes page (1 = required)'],
        'bulk_admission_rows' => [200, 10, 500, 'references.manage', 'Learners or staff in one bulk list'],
        'transfer_approval' => [0, 0, 1, 'learner.approve', 'Headquarters must approve a learner transfer before the new school takes the learner in (1 = yes)'],
        'staff_min_age' => [15, 10, 30, 'staff.password', 'Youngest age of a member of staff, to catch a wrong birth date'],
        'staff_password_schools' => [0, 0, 1, 'staff.password', 'LGEA offices and schools may change staff passwords (0 = headquarters only)'],
        'staff_transfer_approval' => [0, 0, 1, 'staff.approve', 'Headquarters must approve a staff transfer before the new school takes the person in (1 = yes)'],
        'learner_password_schools' => [0, 0, 1, 'learner.password', 'LGEA offices and schools may change learner passwords (0 = headquarters only)'],
        'ai_pages_daily' => [200, 1, 1000, 'ai.manage', 'Photos one user may have read by AI in a day'],
        'ai_support_chat' => [0, 0, 1, 'ai.manage', 'The customer service assistant may use the AI service (1 = yes). Questions of visitors are sent to it, with user IDs, long numbers and emails taken out. What learners write is never sent'],
        'ai_support_daily' => [500, 1, 20000, 'ai.manage', 'Customer service questions the AI service may answer in a day, all visitors together'],
        'shared_note_auto' => [1, 0, 1, 'content.assign', 'Shared lesson notes: the note with the highest score of a topic becomes the official one by itself (1 = yes, 0 = SUBEB confirms it)'],
        'shared_note_weight' => [70, 0, 100, 'content.assign', 'Shared lesson notes: points of the score that come from the stars. The rest comes from how many teachers use the note'],
        'shared_note_ratings' => [3, 1, 50, 'content.assign', 'Shared lesson notes: ratings from other schools a note needs before it can be official'],
        'shared_note_uses' => [2, 0, 50, 'content.assign', 'Shared lesson notes: teachers of other schools who must have used a note before it can be official'],
        'shared_note_lead' => [5, 0, 50, 'content.assign', 'Shared lesson notes: points by which another note must lead before it replaces the official one'],
        'offline_use' => [1, 0, 1, 'access-manage', 'People may use the portal without internet on their own device (1 = yes)'],
        'offline_days' => [7, 1, 60, 'access-manage', 'Days a device keeps pages and books without being connected. After this they cannot be opened'],
        'offline_video_days' => [7, 1, 7, 'access-manage', 'Days a device keeps a video a learner downloaded to watch without internet (at most a week). After this it must be downloaded again'],
        'offline_video_height' => [360, 240, 720, 'access-manage', 'Largest picture height of a downloaded video: 240, 360, 480 or 720. Smaller keeps less on the device and uses less data'],
        'website_two_officers' => [0, 0, 1, 'cms.settings', 'A second officer must approve every change to the public website (1 = yes)'],
        'library_upload_mb' => [20, 1, 40, 'library.manage', 'Largest e-library or course file in MB (bounded by the PHP upload limit)'],
    ];

    public static function allow(string $right, int $unit): void
    {
        app(Education::class)->allow($right, $unit);
    }

    public static function can(string $right, ?int $unit = null): bool
    {
        $q = app(Education::class)->units($right);

        return $unit ? $q->where('units.id', $unit)->exists() : $q->exists();
    }

    public static function root(string $right): bool
    {
        return app(Registry::class)->root(auth()->user(), $right);
    }

    public static function policy(int $unit, string $key, ?string $date = null): int
    {
        return (int) Scope::resolve($unit, $key, $date, self::POLICIES[$key][0])->amount;
    }

    public static function setPolicy(int $unit, string $key, ?int $amount, bool $locked, string $effective): void
    {
        abort_unless(isset(self::POLICIES[$key]), 422);
        [, $min, $max, $right] = self::POLICIES[$key];
        self::allow($right, $unit);
        $old = Scope::resolve($unit, $key, $effective, self::POLICIES[$key][0]);
        abort_if($old->locked && $old->unit_id !== $unit, 403);
        $hq = DB::table('units')->where('id', $unit)->value('kind') === 'hq';
        abort_if($locked && ! $hq, 403);
        app(Education::class)->check($amount === null || ($amount >= $min && $amount <= $max), "Enter a value between $min and $max.");
        $row = ['unit_id' => $unit, 'policy' => $key, 'amount' => $amount, 'locked' => $locked && $amount !== null, 'effective' => $effective, 'officer' => auth()->id(), 'created_at' => now()];
        DB::table('scope_rules')->insert($row);
        Registry::audit('policy.version', ['before' => $old, 'after' => $row]);
    }

    /** Closest published definition on the unit path (unit first, then ancestors), effective on the date. */
    public static function definitions(string $family, int $unit, ?string $date = null)
    {
        $path = Scope::path($unit);

        return DB::table('definitions')->where('family', $family)->where('state', 'published')->whereIn('unit_id', $path)
            ->where('effective', '<=', $date ?? today()->toDateString())->orderByDesc('version')->get()
            ->sortBy(fn ($d) => array_search($d->unit_id, $path))->unique('code')->values();
    }

    public static function definition(string $family, int $unit, string $code, ?string $date = null)
    {
        return self::definitions($family, $unit, $date)->firstWhere('code', $code);
    }

    public static function draft(string $family, string $right, int $unit, string $code, string $title, array $body, string $effective): int
    {
        self::allow($right, $unit);
        $version = (int) DB::table('definitions')->where(compact('family', 'code') + ['unit_id' => $unit])->lockForUpdate()->max('version') + 1;
        $id = DB::table('definitions')->insertGetId(['family' => $family, 'code' => $code, 'unit_id' => $unit, 'version' => $version, 'title' => $title,
            'body' => json_encode($body, JSON_THROW_ON_ERROR), 'state' => 'draft', 'effective' => $effective, 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        Registry::audit('definition.draft', compact('family', 'code', 'unit', 'version', 'id'));

        return $id;
    }

    public static function transition(string $family, string $right, int $id, string $action): void
    {
        \App\Impersonation::guard('definition.transition');
        $d = DB::table('definitions')->where('family', $family)->lockForUpdate()->find($id);
        abort_unless($d, 404);
        self::allow($right, $d->unit_id);
        if ($action === 'publish') {
            app(Education::class)->check($d->state === 'draft', 'Only drafts can be published.');
            if (in_array($family, self::SECOND_OFFICER, true) && ! str_starts_with($d->code, ResultFormat::PREFIX) && DB::table('units')->where('id', $d->unit_id)->value('kind') === 'hq' && self::policy($d->unit_id, 'standards_second_officer')) {
                abort_if((int) $d->officer === (int) auth()->id(), 403, 'A second HQ officer must publish this version.');
            }
            DB::table('definitions')->where(['family' => $family, 'code' => $d->code, 'unit_id' => $d->unit_id, 'state' => 'published'])
                ->where('effective', '<=', $d->effective)->update(['state' => 'superseded', 'updated_at' => now()]);
            DB::table('definitions')->where('id', $id)->update(['state' => 'published', 'publisher' => auth()->id(), 'updated_at' => now()]);
        } else {
            app(Education::class)->check(in_array($d->state, ['draft', 'published']), 'Already archived.');
            DB::table('definitions')->where('id', $id)->update(['state' => 'archived', 'updated_at' => now()]);
        }
        Registry::audit('definition.'.$action, ['id' => $id, 'family' => $family, 'code' => $d->code, 'before' => $d->state]);
    }

    public static function step(string $subject, int $id, ?string $from, string $to, ?string $comment = null, $snapshot = null): void
    {
        DB::table('workflow_steps')->insert(['subject' => $subject, 'subject_id' => $id, 'from_stage' => $from, 'to_stage' => $to, 'comment' => $comment,
            'snapshot' => $snapshot === null ? null : json_encode($snapshot), 'officer' => auth()->id(), 'created_at' => now()]);
        Registry::audit("$subject.$to", ['id' => $id, 'from' => $from, 'comment' => $comment]);
    }

    public static function steps(string $subject, int $id)
    {
        return DB::table('workflow_steps as w')->join('users as u', 'u.id', 'w.officer')->where(['subject' => $subject, 'subject_id' => $id])
            ->orderBy('w.id')->select('w.*', 'u.name as officer_name')->get();
    }

    /** Workflow configured in Configuration Centre (catalog type workflow), with role checks along the unit path. */
    public static function workflow(string $code)
    {
        return DB::table('catalog')->where(['type' => 'workflow', 'code' => $code, 'active' => 1])->first();
    }

    public static function holdsRole(?int $role, int $unit): bool
    {
        if (! $role) {
            return true;
        }

        return DB::table('assignments')->where(['role_id' => $role, 'user_id' => auth()->id()])->whereNull('revoked_at')->whereIn('unit_id', Scope::path($unit))->exists();
    }

    /** The current user's staff record, if any. */
    public static function me()
    {
        return DB::table('people')->where('user_id', auth()->id())->whereNull('archived_at')->first();
    }

    /** Class access: organisational right on the school plus either classes.all or an active teaching assignment. */
    public static function classAllowed(string $right, int $class): object
    {
        $c = DB::table('class_groups')->find($class);
        abort_unless($c, 404);
        self::allow($right, $c->unit_id);
        if (! self::can('classes.all', $c->unit_id)) {
            $me = self::me();
            abort_unless($me && DB::table('teaching')->where(['class_id' => $class, 'person_id' => $me->id])->whereNull('ended')->exists(), 403);
        }

        return $c;
    }

    public static function classes(string $right, int $unit)
    {
        self::allow($right, $unit);
        $q = DB::table('class_groups as c')->join('catalog as s', 's.id', 'c.session')->join('catalog as l', 'l.id', 'c.level')
            ->where('c.unit_id', $unit)->select('c.*', 's.name as session_name', 'l.name as level_name', 's.eligible as current_session')->orderByDesc('s.starts')->orderBy('l.position')->orderBy('c.name');
        if (! self::can('classes.all', $unit)) {
            $me = self::me();
            $q->whereIn('c.id', DB::table('teaching')->where('person_id', $me?->id ?? 0)->whereNull('ended')->select('class_id'));
        }

        return $q->get();
    }

    /** Learners currently placed in a class (active enrolment, not archived). */
    public static function roster(int $class, ?string $day = null)
    {
        $day ??= today()->toDateString();

        return DB::table('placements as pl')->join('people as p', 'p.id', 'pl.person_id')->join('enrolments as en', 'en.id', 'pl.enrolment_id')
            ->where('pl.class_id', $class)->where('pl.starts', '<=', $day)->where(fn ($q) => $q->whereNull('pl.ends')->orWhere('pl.ends', '>', $day))
            ->where(fn ($q) => $q->whereNull('en.closed_on')->orWhere('en.closed_on', '>', $day))->whereNull('p.archived_at')
            ->orderBy('p.surname')->orderBy('p.first_name')->select('p.id', 'p.identifier', 'p.first_name', 'p.surname', 'p.gender', 'en.admission')->get();
    }

    public static function units(string $right)
    {
        return app(Education::class)->units($right)->orderByRaw("kind='hq' desc")->orderBy('name')->get()->keyBy('id');
    }

    public static function home(string $right, $r): int
    {
        $unit = $r->integer('unit') ?: (int) Scope::home($right);
        abort_unless($unit, 403);
        self::allow($right, $unit);

        return $unit;
    }

    /** Shared tabular export for every operational report: allowlisted columns, plain values, no formulas. */
    public static function export(string $format, string $title, array $headers, iterable $rows, string $file, array $meta = [])
    {
        Registry::audit('operations.export', ['title' => $title, 'format' => $format, 'meta' => $meta]);
        $clean = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
        if ($format === 'xlsx') {
            $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
            $sheet = $book->getActiveSheet()->setTitle('Report');
            $sheet->fromArray([[$title], ['Generated', now()->toDateTimeString(), 'By', auth()->user()->name]], null, 'A1');
            $line = 3;
            foreach ($meta as $k => $v) {
                $sheet->fromArray([[$k, (string) $v]], null, 'A'.$line++);
            }
            $sheet->fromArray([$headers], null, 'A'.(++$line));
            foreach ($rows as $row) {
                $sheet->fromArray([array_map($clean, array_values((array) $row))], null, 'A'.(++$line), true);
            }
            Branding::sheets($book);
            $path = tempnam(sys_get_temp_dir(), 'ops');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

            return response()->download($path, "$file.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
        }
        $rows = collect($rows)->take(2000);
        $html = view('operations.report-pdf', compact('title', 'headers', 'rows', 'meta') + ['brand' => self::brand()])->render();
        $pdf = \App\Branding::stamp(\Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', count($headers) > 6 ? 'landscape' : 'portrait'));

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$file.'.pdf"']);
    }

    public static function brand(): string
    {
        return \App\Models\WebRevision::published()->whereHas('entry', fn ($q) => $q->where('type', 'branding'))->latest('id')->first()?->title ?? 'Nasarawa SUBEB';
    }

    /** Units below (and including) a unit, for aggregate reports. */
    public static function below(int $unit): array
    {
        $ids = [$unit];
        $frontier = [$unit];
        while ($frontier) {
            $frontier = DB::table('units')->whereIn('parent_id', $frontier)->where('active', 1)->pluck('id')->all();
            $ids = array_merge($ids, $frontier);
        }

        return $ids;
    }
}
