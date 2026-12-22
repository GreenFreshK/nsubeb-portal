<?php

namespace Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class InspectionTest extends OperationsTestCase
{
    public function test_checklist_schedule_conduct_review_findings_and_report()
    {
        $hq = $this->id('HQ');
        $a = $this->id('DEV-A1');
        $inspector = \App\Models\User::create(['name' => 'QA Inspector', 'email' => 'qa-inspector@example.invalid', 'password' => bin2hex(random_bytes(8))])->fresh();
        DB::table('assignments')->insert(['user_id' => $inspector->id, 'role_id' => $this->id('education-inspector', 'roles'), 'unit_id' => $this->id('DEV-A'), 'created_at' => now(), 'updated_at' => now()]);
        $this->as('platform');
        $this->post('/inspections/checklists', ['unit' => $hq, 'code' => 'qa-routine', 'title' => 'QA', 'effective' => today()->toDateString(), 'items' => 'Bad line'])->assertSessionHasErrors();
        $this->post('/inspections/checklists', ['unit' => $hq, 'code' => 'qa-routine', 'title' => 'QA routine', 'effective' => today()->toDateString(),
            'items' => "Infrastructure | classrooms | Condition of classrooms | score | 5\nInfrastructure | toilets | Functional toilets | yesno\nTeaching | quality | Teaching quality | score | 10\nSafety | notes | Safety notes | text"])->assertSessionHasNoErrors();
        $checklist = DB::table('definitions')->where(['family' => 'inspection_checklist', 'code' => 'qa-routine'])->value('id');
        $this->post('/inspections/checklists', ['unit' => $hq, 'id' => $checklist, 'action' => 'publish'])->assertSessionHasNoErrors();
        $this->post('/inspections', ['action' => 'schedule', 'school' => $this->id('DEV-B1'), 'type' => 'inspection_type-routine', 'checklist' => 'qa-routine', 'inspector' => $inspector->id, 'planned_on' => today()->toDateString()])->assertSessionHasErrors();
        $this->post('/inspections', ['action' => 'schedule', 'school' => $a, 'type' => 'inspection_type-routine', 'checklist' => 'qa-routine', 'inspector' => $inspector->id, 'planned_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $id = DB::table('inspections')->where(['unit_id' => $a, 'inspector' => $inspector->id])->value('id');

        // Only the assigned inspector records.
        $this->as('school');
        $this->post('/inspections', ['action' => 'record', 'inspection' => $id, 'value' => ['classrooms' => '4']])->assertForbidden();
        $this->flushSession()->actingAs($inspector);
        $this->get('/inspections?unit='.$this->id('DEV-A'))->assertOk()->assertSee('Demo School A1');
        $this->post('/inspections', ['action' => 'record', 'inspection' => $id, 'value' => ['classrooms' => '6']])->assertSessionHasErrors();
        $this->post('/inspections', ['action' => 'record', 'inspection' => $id, 'value' => ['toilets' => 'maybe']])->assertSessionHasErrors();
        $this->post('/inspections', ['action' => 'record', 'inspection' => $id, 'value' => ['classrooms' => '4']])->assertSessionHasNoErrors();
        $this->assertArrayHasKey('learner_attendance', json_decode(DB::table('inspections')->find($id)->context, true));
        $this->post('/inspections', ['action' => 'submit', 'inspection' => $id])->assertSessionHasErrors();
        $this->post('/inspections', ['action' => 'record', 'inspection' => $id, 'value' => ['classrooms' => '4', 'toilets' => 'no', 'quality' => '7.5', 'notes' => 'Gate broken'], 'summary' => 'Satisfactory'])->assertSessionHasNoErrors();
        $img = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($img);
        file_put_contents($p = storage_path('app/private/qa-evidence.png'), ob_get_clean());
        $this->post('/inspections', ['action' => 'evidence', 'inspection' => $id, 'file' => new UploadedFile($p, 'gate.png', null, null, true)])->assertSessionHasNoErrors();
        $school = $this->user('school');
        $this->post('/inspections', ['action' => 'finding', 'inspection' => $id, 'severity' => 'finding_severity-high', 'finding' => 'No girls toilet', 'recommendation' => 'Repair the toilet block', 'responsible' => $this->user('other')->id])->assertSessionHasErrors();
        $this->post('/inspections', ['action' => 'finding', 'inspection' => $id, 'severity' => 'finding_severity-high', 'finding' => 'No girls toilet', 'recommendation' => 'Repair the toilet block', 'responsible' => $school->id])->assertSessionHasNoErrors();
        $this->post('/inspections', ['action' => 'finding', 'inspection' => $id, 'severity' => 'finding_severity-low', 'finding' => 'Gate broken', 'recommendation' => 'Fix gate', 'responsible' => $school->id, 'due' => today()->toDateString()])->assertSessionHasNoErrors();
        $first = DB::table('findings')->where(['inspection_id' => $id, 'finding' => 'No girls toilet'])->first();
        $this->assertSame(today()->addDays(14)->toDateString(), $first->due);
        $this->post('/inspections', ['action' => 'submit', 'inspection' => $id])->assertSessionHasNoErrors();
        $i = DB::table('inspections')->find($id);
        $this->assertEquals([11.5, 15.0], [$i->score, $i->maximum]);
        $this->post('/inspections', ['action' => 'record', 'inspection' => $id, 'value' => ['classrooms' => '5']])->assertSessionHasErrors();
        $this->post('/inspections', ['action' => 'review', 'inspection' => $id, 'decision' => 'reviewed'])->assertForbidden();

        $this->as('area');
        $this->get("/inspections/$id")->assertOk()->assertSee('Gate broken');
        $this->post('/inspections', ['action' => 'review', 'inspection' => $id, 'decision' => 'reviewed', 'comment' => 'Agreed'])->assertSessionHasNoErrors();
        $this->as('school');
        $this->post('/inspections', ['action' => 'update', 'finding' => $first->id, 'state' => 'resolved', 'note' => 'Toilet repaired'])->assertSessionHasNoErrors();
        $this->post('/inspections', ['action' => 'update', 'finding' => $first->id, 'state' => 'verified', 'note' => 'Self check'])->assertForbidden();
        $this->flushSession()->actingAs($inspector);
        $this->post('/inspections', ['action' => 'update', 'finding' => $first->id, 'state' => 'verified', 'note' => 'Seen on follow-up'])->assertSessionHasNoErrors();
        $this->assertSame(['open', 'resolved', 'verified'], DB::table('finding_updates')->where('finding_id', $first->id)->orderBy('id')->pluck('state')->all());
        DB::table('findings')->where(['inspection_id' => $id, 'finding' => 'Gate broken'])->update(['due' => today()->subDay()]);

        $this->as('area');
        $rows = collect($this->get('/inspections/report?unit='.$this->id('DEV-A'))->assertOk()->viewData('rows'));
        $row = $rows->firstWhere('label', 'Demo School A1');
        $this->assertSame([1, 1, 1, 1, 1], [$row['scheduled'], $row['completed'], $row['open'], $row['overdue'], $row['closed']]);
        $this->assertEquals(76.7, $row['average']);
        $pdf = $this->get('/inspections/report?unit='.$this->id('DEV-A').'&export=pdf')->assertOk()->getContent();
        $this->assertStringContainsString('Demo School A1', $this->pdfText($pdf, 'qa-inspections'));
        $evidence = DB::table('inspection_evidence')->where('inspection_id', $id)->value('id');
        $this->get("/inspections/evidence/$evidence")->assertOk();
        $this->as('other');
        $this->get("/inspections/$id")->assertForbidden();
        $this->get("/inspections/evidence/$evidence")->assertForbidden();
    }
}
