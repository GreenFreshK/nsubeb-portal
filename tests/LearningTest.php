<?php

namespace Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class LearningTest extends OperationsTestCase
{
    private function pdf(string $name): UploadedFile
    {
        file_put_contents($path = storage_path("app/private/$name"), "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        return new UploadedFile($path, 'book.pdf', null, null, true);
    }

    private function item(array $over)
    {
        $this->post('/elibrary', $over + ['action' => 'create', 'unit' => $this->id('HQ'), 'category' => $this->id('library_category-textbooks', 'catalog'), 'title' => 'QA item', 'format' => 'text',
            'body' => 'Once upon a time', 'audience' => 'all', 'licence' => 'read'])->assertSessionHasNoErrors();

        return DB::table('library_items')->where('title', $over['title'])->value('id');
    }

    private function learnerUser($person, $unit)
    {
        $u = \App\Models\User::create(['name' => 'QA Lib Learner', 'email' => 'qa-lib@example.invalid', 'password' => bin2hex(random_bytes(8))])->fresh();
        DB::table('people')->where('id', $person)->update(['user_id' => $u->id]);
        DB::table('assignments')->insert(['user_id' => $u->id, 'role_id' => $this->id('learner', 'roles'), 'unit_id' => $unit, 'created_at' => now(), 'updated_at' => now()]);

        return $u;
    }

    public function test_library_licences_audience_scope_and_usage()
    {
        $this->as('platform');
        $text = $this->item(['title' => 'QA Reader']);
        $book = $this->item(['title' => 'QA Download', 'format' => 'pdf', 'licence' => 'download', 'licence_expires' => today()->addMonth()->toDateString(), 'file' => $this->pdf('qa-book.pdf')]);
        $readonly = $this->item(['title' => 'QA Read only', 'format' => 'pdf', 'file' => $this->pdf('qa-ro.pdf')]);
        $learnerOnly = $this->item(['title' => 'QA Learner only', 'audience' => 'learner']);
        $local = $this->item(['title' => 'QA Area A', 'unit' => $this->id('DEV-A')]);
        // A disguised file is refused.
        file_put_contents($p = storage_path('app/private/qa-bad.pdf'), "MZ\x90\x00 executable");
        $this->post('/elibrary', ['action' => 'create', 'unit' => $this->id('HQ'), 'category' => $this->id('library_category-textbooks', 'catalog'), 'title' => 'QA Bad', 'format' => 'pdf', 'audience' => 'all', 'licence' => 'read',
            'file' => new UploadedFile($p, 'bad.pdf', null, null, true)])->assertSessionHasErrors();
        // The author cannot publish their own item. A second officer approves.
        $this->post('/elibrary', ['action' => 'publish', 'item' => $text])->assertForbidden();
        $this->as('hq');
        foreach ([$text, $book, $readonly, $learnerOnly, $local] as $id) {
            $this->post('/elibrary', ['action' => 'publish', 'item' => $id])->assertSessionHasNoErrors();
        }
        $this->as('teacher');
        $page = $this->get('/elibrary?q=QA')->assertOk()->assertSee('QA Reader')->assertSee('QA Download')->assertSee('QA Area A')->assertDontSee('QA Learner only');
        $this->get("/elibrary?item=$text")->assertOk()->assertSee('Once upon a time');
        $this->get("/elibrary?item=$learnerOnly")->assertForbidden();
        $this->get("/elibrary/$book/read")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/elibrary/$book/download")->assertOk();
        $this->get("/elibrary/$readonly/read")->assertOk();
        $this->get("/elibrary/$readonly/download")->assertForbidden();
        // Expired licence and withdrawal stop old links.
        DB::table('library_items')->where('id', $book)->update(['licence_expires' => today()->subDay()]);
        $this->get("/elibrary/$book/read")->assertForbidden();
        $this->as('hq');
        $this->post('/elibrary', ['action' => 'withdraw', 'item' => $readonly])->assertSessionHasNoErrors();
        $this->as('teacher');
        $this->get("/elibrary/$readonly/read")->assertForbidden();
        // Another authority cannot see an LGEA item.
        $this->as('other');
        $this->get('/elibrary?q=QA')->assertOk()->assertSee('QA Reader')->assertDontSee('QA Area A');
        $this->get("/elibrary?item=$local")->assertForbidden();
        $counts = DB::table('library_access')->whereIn('item_id', [$book, $readonly, $text])->selectRaw('action, count(*) n')->groupBy('action')->pluck('n', 'action');
        $this->assertSame([3, 1, 3], [(int) $counts['read'], (int) $counts['download'], (int) $counts['denied']]);
    }

    public function test_library_officers_preview_change_and_approve_a_draft()
    {
        $this->as('platform');
        $id = $this->item(['title' => 'QA Draft', 'format' => 'pdf', 'file' => $this->pdf('qa-draft.pdf')]);
        $this->get('/elibrary/new')->assertOk();
        $this->get("/elibrary/$id/edit")->assertOk()->assertSee('QA Draft');
        $this->post('/elibrary', ['action' => 'update', 'item' => $id, 'unit' => $this->id('HQ'), 'category' => $this->id('library_category-textbooks', 'catalog'), 'title' => 'QA Draft two', 'format' => 'pdf', 'audience' => 'all', 'licence' => 'read'])->assertRedirect("/elibrary/$id")->assertSessionHasNoErrors();
        $row = DB::table('library_items')->find($id);
        $this->assertSame(['QA Draft two', 'draft'], [$row->title, $row->state]);
        $this->assertNotNull($row->file_id);
        // Readers cannot open a draft. The second officer can, and that is not counted as reading.
        $this->as('teacher');
        $this->get("/elibrary/$id")->assertForbidden();
        $this->get("/elibrary/$id/read")->assertForbidden();
        $this->get('/elibrary/manage')->assertForbidden();
        $this->get('/elibrary/new')->assertForbidden();
        $this->as('hq');
        $this->get('/elibrary/manage')->assertOk()->assertSee('Waiting for your approval')->assertSee('QA Draft two');
        $this->get("/elibrary/$id")->assertOk()->assertSee('Approve and publish');
        $this->get("/elibrary/$id/read")->assertOk();
        $this->get("/elibrary/$id/edit")->assertForbidden();
        $this->assertSame(0, DB::table('library_access')->where(['item_id' => $id, 'action' => 'read'])->count());
        // A role at a retired office does not lock a reader out.
        $old = DB::table('units')->insertGetId(['code' => 'QA-OLD', 'name' => 'QA Old office', 'kind' => 'hq', 'active' => 0]);
        DB::table('assignments')->insert(['user_id' => auth()->id(), 'role_id' => $this->id('subeb-administrator', 'roles'), 'unit_id' => $old, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/elibrary')->assertOk();
        $this->post('/elibrary', ['action' => 'publish', 'item' => $id])->assertRedirect('/elibrary/manage');
        $this->post('/elibrary', ['action' => 'update', 'item' => $id])->assertForbidden();
        $this->as('teacher');
        $this->get('/elibrary')->assertOk()->assertSee('QA Draft two');
        $this->get("/elibrary/$id")->assertOk()->assertSee('Read now');
        $this->get('/elibrary')->assertOk()->assertSee('Read again');
    }

    public function test_course_moderation_assignment_progress_and_submission()
    {
        $a = $this->id('DEV-A1');
        $ac = $this->academic($a, 'lms');
        $learners = [$this->learner($a, 'LmsOne', 'QALms1', $ac['class']), $this->learner($a, 'LmsTwo', 'QALms2', $ac['class'])];
        $teacher = $this->staff($a, 'LmsTeacher');
        $tu = $this->user('teacher');
        DB::table('people')->where('user_id', $tu->id)->update(['user_id' => null]);
        DB::table('people')->where('id', $teacher)->update(['user_id' => $tu->id]);
        DB::table('teaching')->insert(['class_id' => $ac['class'], 'person_id' => $teacher, 'subject' => null, 'slot' => null]);
        $this->as('platform');
        $resource = $this->item(['title' => 'QA Course text']);
        $this->as('hq');
        $this->post('/elibrary', ['action' => 'publish', 'item' => $resource]);
        $english = $this->id('subject-english', 'catalog');

        $this->as('teacher');
        $this->post('/elearning', ['action' => 'course', 'unit' => $a, 'subject' => $english, 'title' => 'QA Phonics'])->assertRedirect();
        $course = DB::table('courses')->where('title', 'QA Phonics')->first();
        $this->post('/elearning', ['action' => 'submit', 'course' => $course->id])->assertSessionHasErrors();
        $this->post('/elearning', ['action' => 'lesson', 'course' => $course->id, 'title' => 'Sounds', 'body' => 'A says a'])->assertSessionHasNoErrors();
        $this->post('/elearning', ['action' => 'lesson', 'course' => $course->id, 'title' => 'Reading', 'library_item_id' => $resource])->assertSessionHasNoErrors();
        $this->post('/elearning', ['action' => 'submit', 'course' => $course->id])->assertSessionHasNoErrors();
        $this->post('/elearning', ['action' => 'approve', 'course' => $course->id])->assertForbidden();
        $learner = $this->learnerUser($learners[0], $a);
        $this->flushSession()->actingAs($learner);
        $this->get("/elearning/course/$course->id")->assertForbidden();
        $this->as('hq');
        $this->post('/elearning', ['action' => 'return', 'course' => $course->id])->assertSessionHasErrors();
        $this->post('/elearning', ['action' => 'approve', 'course' => $course->id])->assertSessionHasNoErrors();
        // Approved but not yet assigned: still hidden from the learner.
        $this->flushSession()->actingAs($learner);
        $this->get("/elearning/course/$course->id")->assertForbidden();
        $this->as('teacher');
        $this->post('/elearning', ['action' => 'assign', 'course' => $course->id, 'class' => $ac['class']])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/elearning', ['action' => 'assignment', 'course' => $course->id, 'class' => $ac['class'], 'title' => 'Write ten words', 'instructions' => 'Use the sounds', 'due' => today()->addWeek()->toDateString(), 'maximum' => 10])->assertRedirect()->assertSessionHasNoErrors();
        $assignment = DB::table('course_assignments')->where('course_id', $course->id)->first();

        $lessons = DB::table('course_lessons')->where('course_id', $course->id)->orderBy('position')->pluck('id');
        $this->flushSession()->actingAs($learner);
        $this->get('/elearning')->assertOk()->assertSee('QA Phonics');
        $this->get("/elearning/course/$course->id")->assertOk()->assertSee('A says a');
        $this->post('/elearning', ['action' => 'complete', 'course' => $course->id, 'lesson' => $lessons[0]])->assertRedirect();
        // Resume opens the first unfinished lesson and the shared library resource.
        $this->get("/elearning/course/$course->id")->assertOk()->assertSee('Open the linked e-library resource');
        $this->assertSame(50, (int) $this->get('/elearning')->viewData('courses')->first()->progress);
        $this->post('/elearning', ['action' => 'work', 'course' => $course->id, 'assignment' => $assignment->id, 'body' => 'cat bat hat'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/elearning', ['action' => 'work', 'course' => $course->id, 'assignment' => $assignment->id, 'body' => 'again'])->assertSessionHasErrors();
        $submission = DB::table('submissions')->where('assignment_id', $assignment->id)->first();
        $this->post('/elearning', ['action' => 'mark', 'course' => $course->id, 'submission' => $submission->id, 'score' => 8])->assertForbidden();
        $this->as('teacher');
        $this->post('/elearning', ['action' => 'mark', 'course' => $course->id, 'submission' => $submission->id, 'score' => 11])->assertSessionHasErrors();
        $this->post('/elearning', ['action' => 'mark', 'course' => $course->id, 'submission' => $submission->id, 'score' => 8.5, 'feedback' => 'Good work'])->assertSessionHasNoErrors();
        $this->flushSession()->actingAs($learner);
        $this->get("/elearning/course/$course->id")->assertSee('Good work');
        $this->as('teacher');
        $this->get("/elearning/course/$course->id/progress?class={$ac['class']}&export=xlsx")->assertOk();
        $pdf = $this->get("/elearning/course/$course->id/progress?class={$ac['class']}")->assertOk()->getContent();
        $this->assertStringContainsString('1 of 2', $this->pdfText($pdf, 'qa-course'));
        // Another school cannot read the course draft or progress.
        $this->as('other');
        $this->get("/elearning/course/$course->id")->assertForbidden();
    }
}
