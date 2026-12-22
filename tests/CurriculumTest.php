<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

class CurriculumTest extends OperationsTestCase
{
    public function test_schemes_adaptation_lesson_review_diary_and_coverage()
    {
        $a = $this->id('DEV-A1');
        $a2 = $this->id('DEV-A2');
        $hq = $this->id('HQ');
        $ac = $this->academic($a, 'cur');
        $english = $this->id('subject-english', 'catalog');
        $cg = DB::table('class_groups')->find($ac['class']);
        DB::table('level_subjects')->insertOrIgnore(['unit_id' => $cg->unit_id, 'level' => $cg->level, 'subject' => $english]);
        $teacher = $this->staff($a, 'CurTeacher');
        $user = $this->user('teacher');
        DB::table('people')->where('user_id', $user->id)->update(['user_id' => null]);
        DB::table('people')->where('id', $teacher)->update(['user_id' => $user->id]);
        DB::table('teaching')->insert(['class_id' => $ac['class'], 'person_id' => $teacher, 'subject' => $english, 'slot' => null]);

        // Central scheme at HQ. Bad lines are rejected.
        $this->as('platform');
        $base = ['action' => 'create', 'unit' => $hq, 'level' => $ac['level'], 'subject' => $english, 'term' => $ac['term'], 'title' => 'QA English scheme'];
        $this->post('/curriculum', $base + ['weeks' => 'x | bad'])->assertSessionHasErrors();
        $this->post('/curriculum', $base + ['weeks' => "1 | Nouns | Common, proper | Identify nouns | NERDC P1 | 3\n2 | Verbs | Action words | Use verbs | NERDC P2 | 3\n3 | Adjectives | | | | 2"])->assertSessionHasNoErrors();
        $central = DB::table('schemes')->where(['unit_id' => $hq, 'title' => 'QA English scheme'])->first();
        $this->post('/curriculum', ['action' => 'publish', 'scheme' => $central->id])->assertSessionHasNoErrors();
        $this->assertSame($central->id, \App\Curriculum::effective($a, $ac['level'], $english, $ac['term'])->id);
        // Teacher cannot author schemes.
        $this->as('teacher');
        $this->post('/curriculum', $base + ['unit' => $a, 'weeks' => '1 | X'])->assertForbidden();
        // School adapts locally.
        $this->as('school');
        $this->post('/curriculum', ['action' => 'adapt', 'scheme' => $central->id, 'unit' => $a])->assertRedirect();
        $local = DB::table('schemes')->where(['unit_id' => $a, 'parent_id' => $central->id])->first();
        $this->assertSame(3, DB::table('scheme_weeks')->where('scheme_id', $local->id)->count());
        $this->post('/curriculum', ['action' => 'publish', 'scheme' => $local->id])->assertSessionHasNoErrors();
        $this->assertSame($local->id, \App\Curriculum::effective($a, $ac['level'], $english, $ac['term'])->id);
        $this->assertSame($central->id, \App\Curriculum::effective($a2, $ac['level'], $english, $ac['term'])->id);
        $this->as('other');
        $this->post('/curriculum', ['action' => 'adapt', 'scheme' => $central->id, 'unit' => $a])->assertForbidden();

        // A mandatory custom lesson field configured in Configuration Centre.
        $this->as('platform');
        $this->post('/registry/configuration', ['type' => 'lesson_field', 'code' => 'qa-lesson-safety', 'name' => 'Safety notes', 'position' => 0, 'active' => 1, 'format' => 'text', 'mandatory' => 1])->assertRedirect()->assertSessionHasNoErrors();

        // Teacher prefilled note, return, resubmission, approval.
        $this->as('teacher');
        $query = "/lessons?unit=$a&class={$ac['class']}&subject=$english&term={$ac['term']}&week=1";
        $this->get($query)->assertOk()->assertSee('Prefilled from the scheme: Nouns', false);
        $note = ['action' => 'note', 'class' => $ac['class'], 'subject' => $english, 'term' => $ac['term'], 'week' => 1, 'topic' => 'Nouns', 'objectives' => 'Identify nouns', 'method' => 'Discussion'];
        $this->post('/lessons', $note)->assertSessionHasErrors();
        $this->post('/lessons', $note + ['x_qa-lesson-safety' => 'None'])->assertSessionHasNoErrors();
        $n = DB::table('lesson_notes')->where(['class_id' => $ac['class'], 'topic' => 'Nouns'])->first();
        $this->assertNotNull($n->scheme_week_id);
        file_put_contents($p1 = storage_path('app/private/qa-plan.pdf'), "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $pdf = new \Illuminate\Http\UploadedFile($p1, 'plan.pdf', null, null, true);
        $this->post('/lessons', ['action' => 'file', 'id' => $n->id, 'file' => $pdf])->assertSessionHasNoErrors();
        file_put_contents($p2 = storage_path('app/private/qa-fake.pdf'), "MZ\x90\x00\x03\x00\x00\x00 PE executable");
        $fake = new \Illuminate\Http\UploadedFile($p2, 'plan.pdf', null, null, true);
        $this->post('/lessons', ['action' => 'file', 'id' => $n->id, 'file' => $fake])->assertSessionHasErrors();
        $this->post('/lessons', ['action' => 'submit', 'id' => $n->id])->assertSessionHasNoErrors();
        $this->post('/lessons', ['action' => 'review', 'id' => $n->id, 'decision' => 'approved'])->assertForbidden();
        $this->post('/lessons', ['action' => 'note', 'id' => $n->id, 'topic' => 'Changed', 'x_qa-lesson-safety' => 'x'])->assertSessionHasErrors();
        $this->as('area');
        $this->get("/lessons?unit=$a&note=$n->id")->assertOk()->assertSee('Return for changes');
        $this->post('/lessons', ['action' => 'review', 'id' => $n->id, 'decision' => 'returned'])->assertSessionHasErrors();
        $this->post('/lessons', ['action' => 'review', 'id' => $n->id, 'decision' => 'returned', 'comment' => 'Add evaluation questions'])->assertSessionHasNoErrors();
        $this->as('teacher');
        $this->post('/lessons', ['action' => 'note', 'id' => $n->id, 'topic' => 'Nouns', 'evaluation' => 'Name five nouns', 'x_qa-lesson-safety' => 'None'])->assertSessionHasNoErrors();
        $this->post('/lessons', ['action' => 'submit', 'id' => $n->id])->assertSessionHasNoErrors();
        $this->as('area');
        $this->post('/lessons', ['action' => 'review', 'id' => $n->id, 'decision' => 'approved', 'comment' => 'Good'])->assertSessionHasNoErrors();
        $versions = DB::table('lesson_versions')->where('lesson_note_id', $n->id)->orderBy('version')->get();
        $this->assertSame(['returned', 'approved'], $versions->pluck('outcome')->all());
        $this->assertNull(json_decode($versions[0]->content)->evaluation);
        $this->assertSame('Name five nouns', json_decode($versions[1]->content)->evaluation);
        $this->assertNotNull($versions[0]->reviewed_at);
        $file = DB::table('lesson_files')->where('lesson_note_id', $n->id)->value('id');
        $this->get("/lessons/files/$file")->assertOk();
        $this->as('other');
        $this->get("/lessons/files/$file")->assertForbidden();
        $this->get("/lessons?unit=$a")->assertForbidden();

        // Diary linked to the note, supervisory comment and coverage.
        $this->as('teacher');
        $this->post('/lessons', ['action' => 'diary', 'class' => $ac['class'], 'subject' => $english, 'day' => today()->toDateString(), 'period' => 'Period 1', 'delivery' => 'delivery_status-delivered', 'note' => $n->id, 'progress' => 'Completed'])->assertSessionHasNoErrors();
        $this->post('/lessons', ['action' => 'diary', 'class' => $ac['class'], 'subject' => $english, 'day' => today()->addDay()->toDateString(), 'period' => 'Period 1', 'delivery' => 'delivery_status-delivered'])->assertSessionHasErrors();
        $entry = DB::table('diary_entries')->where('class_id', $ac['class'])->first();
        $this->assertSame($n->scheme_week_id, $entry->scheme_week_id);
        $this->as('area');
        $this->post('/lessons', ['action' => 'diary_review', 'entry' => $entry->id, 'comment' => 'Seen'])->assertSessionHasNoErrors();
        $this->as('teacher');
        $this->post('/lessons', ['action' => 'diary', 'class' => $ac['class'], 'subject' => $english, 'day' => today()->toDateString(), 'period' => 'Period 1', 'delivery' => 'delivery_status-postponed'])->assertSessionHasErrors();
        $this->as('area');
        $rows = collect($this->get("/lessons/coverage?unit=$a&term={$ac['term']}")->assertOk()->viewData('rows'));
        $row = $rows->first();
        $this->assertSame(3, $row['planned']);
        $this->assertSame(1, $row['covered']);
        $this->assertEquals(33.3, $row['coverage']);
        $this->assertSame([1, 1, 0], [$row['submitted'], $row['approved'], $row['pending']]);
        $lgea = collect($this->get('/lessons/coverage?unit='.$this->id('DEV-A')."&term={$ac['term']}")->assertOk()->viewData('rows'));
        $this->assertSame(1, $lgea->firstWhere('label', 'Demo School A1')['covered']);
        $this->get("/lessons/coverage?unit=$a&term={$ac['term']}&export=xlsx")->assertOk();
    }
}
