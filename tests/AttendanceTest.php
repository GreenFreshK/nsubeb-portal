<?php

namespace Tests;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceTest extends OperationsTestCase
{
    /** Registers are refused at weekends, so on a Saturday or Sunday these tests run as on the Friday before. */
    protected function setUp(): void
    {
        parent::setUp();
        if (today()->isWeekend()) {
            $this->travelTo(now()->previousWeekday()->setTimeFrom(now()));
        }
    }

    private function setupSchool(): array
    {
        $a = $this->id('DEV-A1');
        $ac = $this->academic($a, 'att');
        $learners = [];
        foreach ([1, 2, 3] as $i) {
            $learners[] = $this->learner($a, 'Attend'.$i, 'QAAtt'.$i, $ac['class']);
        }
        $teacher = $this->staff($a, 'AttTeacher');
        $user = $this->user('teacher');
        DB::table('people')->where('user_id', $user->id)->update(['user_id' => null]);
        DB::table('people')->where('id', $teacher)->update(['user_id' => $user->id]);
        DB::table('teaching')->insert(['class_id' => $ac['class'], 'person_id' => $teacher, 'subject' => null, 'slot' => null]);
        $other = DB::table('class_groups')->insertGetId(['unit_id' => $a, 'session' => $ac['session'], 'level' => $ac['level'], 'name' => 'Ops unassigned '.$a]);

        return compact('a', 'ac', 'learners', 'teacher', 'other');
    }

    private function statuses(array $people, string $code = 'attendance_status-present'): array
    {
        return array_fill_keys($people, $code);
    }

    public function test_daily_register_rules_corrections_and_scanning()
    {
        extract($this->setupSchool());
        $today = today()->toDateString();
        $this->as('teacher');
        $this->get("/attendance?unit=$a&kind=learner&class={$ac['class']}&day=$today")->assertOk()->assertSee('Save register');
        // Teacher cannot open or mark an unassigned class or the staff register.
        $this->get("/attendance?unit=$a&kind=learner&class=$other&day=$today")->assertForbidden();
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $other, 'day' => $today, 'status' => []])->assertForbidden();
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'staff', 'day' => $today, 'status' => []])->assertForbidden();
        // Incomplete register is rejected.
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $today, 'status' => [$learners[0] => 'attendance_status-present']])->assertSessionHasErrors();
        $status = $this->statuses($learners);
        $status[$learners[1]] = 'attendance_status-absent';
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $today, 'status' => $status])->assertRedirect()->assertSessionHasNoErrors();
        // Repeat save on the same day keeps a single register and records the earlier marks in history.
        $status[$learners[1]] = 'attendance_status-late';
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $today, 'status' => $status])->assertSessionHasNoErrors();
        $registers = DB::table('attendance_registers')->where(['unit_id' => $a, 'class_id' => $ac['class'], 'day' => $today])->get();
        $this->assertCount(1, $registers);
        $this->assertSame(3, DB::table('attendance_marks')->where('register_id', $registers[0]->id)->count());
        $this->assertSame(1, DB::table('workflow_steps')->where(['subject' => 'attendance', 'subject_id' => $registers[0]->id, 'to_stage' => 'edited'])->count());
        // A person who is not on the register is refused.
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $today, 'status' => $status + [$teacher => 'attendance_status-present']])->assertSessionHasErrors();

        // Future, weekend and closed days are refused.
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => today()->addDay()->toDateString(), 'status' => $status])->assertSessionHasErrors();
        $saturday = Carbon::now()->previous(Carbon::SATURDAY)->toDateString();
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $saturday, 'status' => $status])->assertSessionHasErrors();
        $closed = today()->subWeek()->toDateString();
        $this->as('platform');
        $this->post('/attendance', ['action' => 'closure', 'unit' => $this->id('DEV-A'), 'name' => 'QA holiday', 'starts' => $closed, 'ends' => $closed])->assertRedirect();
        $this->as('teacher');
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $closed, 'status' => $status])->assertSessionHasErrors();
        $this->assertFalse(\App\Attendance::working($this->id('DEV-A2'), $closed)[0]);
        $this->assertTrue(\App\Attendance::working($this->id('DEV-B1'), $closed)[0]);

        // Late submission is allowed once, then the register closes for editing and needs an approved correction.
        $old = today()->subWeeks(2)->toDateString();
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $old, 'status' => $this->statuses($learners)])->assertSessionHasNoErrors();
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $old, 'status' => $this->statuses($learners, 'attendance_status-absent')])->assertSessionHasErrors();
        $reg = DB::table('attendance_registers')->where(['class_id' => $ac['class'], 'day' => $old])->first();
        $this->post('/attendance', ['action' => 'correct', 'register' => $reg->id, 'person' => $learners[2], 'status' => 'attendance_status-excused', 'reason' => 'Medical note supplied'])->assertRedirect();
        $correction = DB::table('attendance_corrections')->where('register_id', $reg->id)->first();
        $this->post('/attendance', ['action' => 'decide', 'correction' => $correction->id, 'decision' => 'approve'])->assertForbidden();
        $this->as('school');
        $this->post('/attendance', ['action' => 'decide', 'correction' => $correction->id, 'decision' => 'approve'])->assertRedirect();
        $this->assertSame($this->id('attendance_status-excused', 'catalog'), DB::table('attendance_marks')->where(['register_id' => $reg->id, 'person_id' => $learners[2]])->value('status'));
        $this->assertSame('approved', DB::table('attendance_corrections')->find($correction->id)->state);

        // New status value created in Configuration Centre is usable immediately.
        $this->as('platform');
        $this->post('/registry/configuration', ['type' => 'attendance_status', 'code' => 'attendance_status-sports', 'name' => 'School sports', 'position' => 9, 'active' => 1, 'eligible' => 1])->assertRedirect();
        $this->as('teacher');
        $yesterday = today()->subDay()->isWeekend() ? Carbon::now()->previous(Carbon::FRIDAY)->toDateString() : today()->subDay()->toDateString();
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $yesterday, 'status' => $this->statuses($learners, 'attendance_status-sports')])->assertSessionHasNoErrors();

        // Card scanning marks a holder present.
        $this->as('platform');
        $hq = $this->id('HQ');
        $this->post('/cards/designs', ['unit' => $hq, 'code' => 'qa-att', 'title' => 'Att', 'effective' => today()->toDateString(), 'kind' => 'learner', 'prefix' => 'QA-L', 'validity_days' => 365, 'fields' => ['name'], 'colour' => '#086046', 'accent' => '#ccaa56', 'heading' => 'H']);
        $design = DB::table('definitions')->where('code', 'qa-att')->value('id');
        $this->post('/cards/designs', ['unit' => $hq, 'id' => $design, 'action' => 'publish']);
        $this->as('school');
        $this->post('/cards', ['action' => 'issue', 'unit' => $a, 'design' => $design, 'identifier' => DB::table('people')->find($learners[0])->identifier])->assertRedirect();
        $handle = \Illuminate\Support\Facades\Crypt::decryptString(DB::table('id_cards')->where(['person_id' => $learners[0], 'current' => 1])->value('handle'));
        $day3 = today()->subWeeks(3)->toDateString();
        $absent = $this->statuses($learners, 'attendance_status-absent');
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $day3, 'status' => $absent, 'scan' => "http://127.0.0.1:8013/verify/$handle\n".DB::table('people')->find($learners[1])->identifier])->assertSessionHasNoErrors();
        $marks = DB::table('attendance_marks')->where('register_id', DB::table('attendance_registers')->where(['class_id' => $ac['class'], 'day' => $day3])->value('id'))->pluck('status', 'person_id');
        $present = $this->id('attendance_status-present', 'catalog');
        $this->assertSame([$present, $present, $this->id('attendance_status-absent', 'catalog')], [$marks[$learners[0]], $marks[$learners[1]], $marks[$learners[2]]]);
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => today()->subWeeks(4)->toDateString(), 'status' => $absent, 'scan' => 'L-NOTREAL'])->assertSessionHasErrors();
    }

    public function test_staff_leave_and_reports()
    {
        extract($this->setupSchool());
        $today = today()->toDateString();
        $extra = $this->staff($a, 'AttLeave');
        $this->as('teacher');
        $this->post('/attendance', ['action' => 'leave', 'unit' => $a, 'person' => $extra, 'leave_type' => 'leave_type-sick-leave', 'starts' => $today, 'ends' => $today, 'reason' => 'QA'])->assertRedirect();
        $leave = DB::table('staff_leave')->where('person_id', $extra)->first();
        $this->as('school');
        $this->post('/attendance', ['action' => 'leave', 'unit' => $a, 'person' => $extra, 'leave_type' => 'leave_type-sick-leave', 'starts' => $today, 'ends' => $today, 'reason' => 'Overlap'])->assertSessionHasErrors();
        $this->post('/attendance', ['action' => 'leave_decision', 'leave' => $leave->id, 'decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', DB::table('staff_leave')->find($leave->id)->state);
        $roster = \App\Attendance::staffRoster($a, $today)->pluck('id')->all();
        $status = array_fill_keys(array_diff($roster, [$extra]), 'attendance_status-present');
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'staff', 'day' => $today, 'status' => $status])->assertSessionHasNoErrors();
        $reg = DB::table('attendance_registers')->where(['unit_id' => $a, 'kind' => 'staff', 'day' => $today])->first();
        $this->assertNull(DB::table('attendance_marks')->where(['register_id' => $reg->id, 'person_id' => $extra])->first());

        // Learner registers: today and one earlier day. Report counts missing registers separately from absences.
        $this->as('teacher');
        $status = array_fill_keys($learners, 'attendance_status-present');
        $status[$learners[2]] = 'attendance_status-absent';
        $this->post('/attendance', ['action' => 'mark', 'unit' => $a, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $today, 'status' => $status])->assertSessionHasNoErrors();
        $from = today()->startOfWeek()->toDateString();
        $expectedDays = count(\App\Attendance::workingDays($a, $from, $today));
        $this->as('school');
        $view = $this->get("/attendance/reports?unit=$a&kind=learner&period=week&day=$today")->assertOk();
        $row = collect($view->viewData('rows'))->firstWhere('label', 'Ops att '.$a);
        $this->assertSame($expectedDays, $row['expected']);
        $this->assertSame(1, $row['submitted']);
        $this->assertSame($expectedDays - 1, $row['missing']);
        $this->assertSame([3, 2, 1], [$row['marked'], $row['present'], $row['absent']]);
        $this->assertEquals(66.7, $row['rate']);
        $staffRow = \App\Attendance::summary($a, 'staff', $today, $today)[0][0];
        $this->assertSame(count($roster) - 1, $staffRow['marked']);
        // LGEA view aggregates by school, and is denied to another authority's officer.
        $this->as('area');
        $area = $this->id('DEV-A');
        $rows = collect($this->get("/attendance/reports?unit=$area&kind=learner&period=custom&from=$today&to=$today")->assertOk()->viewData('rows'));
        $this->assertSame(3, $rows->firstWhere('label', 'Demo School A1')['marked']);
        $this->get("/attendance/reports?unit=$area&kind=learner&period=week&day=$today&export=xlsx")->assertOk();
        $pdf = $this->get("/attendance/reports?unit=$area&kind=learner&period=week&day=$today&export=pdf")->assertOk()->getContent();
        $this->assertStringContainsString('Demo School A1', $this->pdfText($pdf, 'qa-attendance'));
        $this->get('/attendance/reports?unit='.$this->id('DEV-B').'&kind=learner')->assertForbidden();
        $this->as('other');
        $this->get("/attendance/reports?unit=$a")->assertForbidden();
        // Term period uses the dated calendar.
        $this->as('school');
        $this->get("/attendance/reports?unit=$a&kind=learner&period=term&day=$today")->assertOk();
        // Weekday policy change at the school affects the working-day calculation.
        $this->as('platform');
        $this->post('/operations/settings', ['unit' => $a, 'policy' => 'attendance_weekdays', 'amount' => 127, 'effective' => $today])->assertRedirect();
        $this->assertSame(127, \App\Ops::policy($a, 'attendance_weekdays', $today));
        // Effective dating: the change does not reinterpret past weekends.
        $this->assertFalse(\App\Attendance::working($a, Carbon::now()->previous(Carbon::SATURDAY)->toDateString())[0]);
    }
}
