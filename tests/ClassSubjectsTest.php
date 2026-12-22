<?php

namespace Tests;

use App\AcademicCalendar;
use App\ClassSubjects;
use App\Console\Commands\DemoSeed;
use App\Models\User;
use App\Standards;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Owner requests of 18 December 2026: generated codes and short names, subject classifications and bulk add, class
// subjects assigned by schools (HQ and LGEA read-only unless impersonating), HQ auto-assign from the curriculum,
// and the pre-close checklist as a report with PDF and Excel downloads. Runs on nsubebtest inside the transaction.
class ClassSubjectsTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function cat(string $code): int
    {
        return (int) DB::table('catalog')->where('code', $code)->value('id');
    }

    private function pilotClass(): object
    {
        return DB::table('class_groups')->where('name', 'Primary 4A')->first();
    }

    public function test_codes_short_names_and_order_are_generated(): void
    {
        $this->login('hq.admin');
        $this->post('/standards/subjects', ['action' => 'subject', 'name' => 'Civic Education', 'parent_id' => $this->cat('subject-category-core')])->assertSessionHasNoErrors();
        $s = DB::table('catalog')->where(['type' => 'subject', 'name' => 'Civic Education'])->first();
        $this->assertSame(['subject-civic-education', 'CE', 'Core subject', 1], [$s->code, $s->short_name, $s->help, (int) $s->active]);
        $this->assertSame((int) DB::table('catalog')->where('type', 'subject')->max('position'), (int) $s->position);
        // A second subject with the same name gets a different code; editing keeps the code.
        $this->post('/standards/subjects', ['action' => 'subject', 'id' => $s->id, 'name' => 'Civic Education and Values', 'parent_id' => $this->cat('subject-category-optional'), 'active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['subject-civic-education', 'Optional subject'], array_values((array) DB::table('catalog')->where('id', $s->id)->first(['code', 'help'])));
        $this->assertSame(['MAT', 'ME'], [Standards::makeShort('Mathematics', 'level'), Standards::makeShort('Mathematics Extra', 'level')]);
        $this->assertSame('CE2', Standards::makeShort('Civic Education', 'subject'), 'CE is taken, so the next one is numbered.');
        $this->assertSame('JSS4', Standards::makeShort('JSS 4', 'level'));
        $this->post('/standards/levels', ['action' => 'education', 'name' => 'Senior Secondary'])->assertSessionHasNoErrors();
        $this->assertSame('education-senior-secondary', DB::table('catalog')->where(['type' => 'education', 'name' => 'Senior Secondary'])->value('code'));
        $this->post('/standards/school-types', ['name' => 'Model school', 'educations' => [$this->cat('education-primary')]])->assertSessionHasNoErrors();
        $this->assertSame('model-school', DB::table('classifications')->where('name', 'Model school')->value('code'));
        foreach (['subjects', 'levels', 'school-types', 'behaviour'] as $page) {
            $this->get("/standards/$page")->assertOk()->assertDontSee('<label>Code', false)->assertDontSee('<th>Code</th>', false);
        }
    }

    public function test_subjects_are_classified_and_added_in_bulk(): void
    {
        $this->assertSame(['Core', 'Optional'], DB::table('catalog')->where(['type' => 'subject_category', 'active' => 1])->orderBy('position')->pluck('name')->all());
        $this->assertSame($this->cat('subject-category-core'), (int) DB::table('catalog')->where('code', 'subject-english')->value('parent_id'));
        $this->assertSame($this->cat('subject-category-optional'), (int) DB::table('catalog')->where('code', 'subject-hausa')->value('parent_id'));
        $this->assertSame(0, DB::table('catalog')->where(['type' => 'subject', 'active' => 1])->whereNull('parent_id')->count(), 'Every seeded subject has a classification.');
        $this->login('hq.admin');
        $lines = "Agricultural Science\nHome Economics, Optional\n\nEnglish Studies\nBusiness Studies | optional";
        $this->post('/standards/subjects', ['action' => 'bulk', 'lines' => $lines, 'parent_id' => $this->cat('subject-category-core')])->assertSessionHasNoErrors()
            ->assertSessionHas('status', '3 subject(s) added. Already in the list, skipped: English Studies.');
        $rows = DB::table('catalog as s')->join('catalog as k', 'k.id', 's.parent_id')->whereIn('s.name', ['Agricultural Science', 'Home Economics', 'Business Studies'])->pluck('k.name as kind', 's.name as subject')->all();
        $this->assertSame(['Agricultural Science' => 'Core', 'Business Studies' => 'Optional', 'Home Economics' => 'Optional'], collect($rows)->sortKeys()->all());
        $this->assertSame(1, DB::table('catalog')->where(['type' => 'subject', 'name' => 'English Studies'])->count());
        // An unknown classification stops the whole paste, so nothing half-done is saved.
        $before = DB::table('catalog')->where('type', 'subject')->count();
        $this->post('/standards/subjects', ['action' => 'bulk', 'lines' => "Music\nDrama, Elective", 'parent_id' => $this->cat('subject-category-core')])->assertSessionHasErrors();
        $this->assertSame($before, DB::table('catalog')->where('type', 'subject')->count());
        $this->get('/standards/subjects')->assertOk()->assertSee('Add many subjects')->assertSee('Subject classifications');
    }

    public function test_school_assigns_subjects_once_per_class_for_every_arm_and_session(): void
    {
        $c = $this->pilotClass();
        $unit = (int) $c->unit_id;
        $level = (int) $c->level;
        $b = DB::table('class_groups')->insertGetId(['unit_id' => $unit, 'session' => $c->session, 'level' => $level, 'name' => 'Primary 4B']);
        $teacher = (int) DB::table('people')->where('user_id', User::where('email', 'cpk.teacher'.DemoSeed::DOMAIN)->value('id'))->value('id');
        $english = $this->cat('subject-english');
        $french = $this->cat('subject-french');
        DB::table('level_subjects')->where(['unit_id' => $unit, 'level' => $level])->delete();
        $englishBefore = DB::table('teaching')->whereIn('class_id', [$c->id, $b])->where('subject', $english)->whereNull('ended')->pluck('person_id', 'class_id')->all();
        // HQ and the LGEA see the school's class subjects but cannot change them.
        foreach (['hq.admin', 'karu.admin'] as $login) {
            $this->login($login);
            $this->get("/class-subjects?school=$unit")->assertOk()->assertSee('View only')->assertSee('Primary 4');
            $this->get("/class-subjects/level/$level?school=$unit")->assertOk()->assertSee('Arms and teachers')->assertDontSee('Set teachers');
            $this->get("/class-subjects/$c->id/assign")->assertForbidden();
            $this->post('/class-subjects', ['action' => 'deactivate', 'school' => $unit, 'level' => $level, 'subjects' => [$english]])->assertForbidden();
        }
        // The school assigns once to the class (level); both arms inherit, with the teacher where one was chosen.
        $this->login('cpk.head');
        $this->get('/class-subjects')->assertOk()->assertSee('You can assign subjects')->assertSee('kept across sessions');
        $this->post('/class-subjects', ['action' => 'bulk', 'school' => $unit, 'levels' => [$level], 'subject' => [$french, $english], 'teacher' => [$teacher, 'later']])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('level_subjects')->where(['unit_id' => $unit, 'level' => $level, 'active' => 1])->whereIn('subject', [$french, $english])->count());
        foreach ([$c->id, $b] as $arm) {
            $this->assertEqualsCanonicalizing([$french, $english], array_values(array_intersect(ClassSubjects::ofClass($arm), [$french, $english])));
            $this->assertSame($teacher, (int) DB::table('teaching')->where(['class_id' => $arm, 'subject' => $french])->whereNull('ended')->value('person_id'));
            $this->assertSame($englishBefore[$arm] ?? null, DB::table('teaching')->where(['class_id' => $arm, 'subject' => $english])->whereNull('ended')->value('person_id'), '"No teacher yet" keeps whatever teacher was there.');
        }
        // Not tied to a session: an arm of the same class in another session inherits the subjects without any new
        // assignment, and takes over the teachers of the same arm in the previous session.
        $next = DB::table('catalog')->insertGetId(['type' => 'session', 'code' => 'test-next-session', 'name' => '2098/2099', 'active' => 1, 'position' => 99, 'starts' => '2098-09-14', 'ends' => '2099-07-20']);
        $later = DB::table('class_groups')->insertGetId(['unit_id' => $unit, 'session' => $next, 'level' => $level, 'name' => 'Primary 4B']);
        $this->assertSame(1, ClassSubjects::inheritTeachers($later));
        $this->assertContains($french, ClassSubjects::ofClass($later));
        $this->assertSame($teacher, (int) DB::table('teaching')->where(['class_id' => $later, 'subject' => $french])->whereNull('ended')->value('person_id'));
        // One arm's teachers change on its own page; the other arm keeps its teacher.
        $other = (int) ClassSubjects::teachers($unit)->firstWhere('id', '!=', $teacher)->id;
        $this->get("/class-subjects/$b/assign")->assertOk()->assertSee('Teachers for Primary 4B')->assertSee('French');
        $rows = ClassSubjects::armRows(DB::table('class_groups')->find($b));
        $this->post('/class-subjects', ['action' => 'teachers', 'class_id' => $b, 'subject' => $rows->pluck('subject')->all(),
            'teacher' => $rows->map(fn ($r) => (int) $r->subject === $french ? $other : 'later')->all()])->assertSessionHasNoErrors();
        $this->assertSame($other, (int) DB::table('teaching')->where(['class_id' => $b, 'subject' => $french])->whereNull('ended')->value('person_id'));
        $this->assertSame(1, DB::table('teaching')->where(['class_id' => $b, 'subject' => $french])->whereNotNull('ended')->count(), 'The old teacher stays in the history.');
        $this->assertSame($teacher, (int) DB::table('teaching')->where(['class_id' => $c->id, 'subject' => $french])->whereNull('ended')->value('person_id'));
        // Deactivate and activate for the whole class; a subject with scores in any arm cannot be deleted.
        $this->get("/class-subjects/level/$level?school=$unit")->assertOk()->assertSee('Set teachers')->assertSee('Primary 4B');
        $this->post('/class-subjects', ['action' => 'deactivate', 'school' => $unit, 'level' => $level, 'subjects' => [$french, $english]])->assertSessionHasNoErrors();
        $this->assertNotContains($french, \App\Results::subjects($c->id)->pluck('id')->map(fn ($id) => (int) $id)->all(), 'An inactive subject is left out of results.');
        $this->post('/class-subjects', ['action' => 'activate', 'school' => $unit, 'level' => $level, 'subjects' => [$french, $english]])->assertSessionHasNoErrors();
        $sheet = DB::table('result_sheets')->insertGetId(['class_id' => $c->id, 'term_id' => $this->cat('2026-2027-t1'), 'scheme_id' => Standards::published('assessment_scheme')->first()->id, 'state' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('scores')->insert(['sheet_id' => $sheet, 'person_id' => DB::table('placements')->where(['class_id' => $c->id, 'current' => 1])->value('person_id'), 'subject' => $english, 'component' => 'ca1', 'score' => 7, 'entered_by' => User::where('email', 'cpk.head'.DemoSeed::DOMAIN)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/class-subjects', ['action' => 'delete', 'school' => $unit, 'level' => $level, 'subjects' => [$french, $english]])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($m) => str_contains($m, '1 subject(s) deleted') && str_contains($m, 'English Studies (1 score(s))'));
        $this->assertFalse(DB::table('level_subjects')->where(['unit_id' => $unit, 'level' => $level, 'subject' => $french])->exists());
        $this->assertFalse(DB::table('teaching')->whereIn('class_id', [$c->id, $b, $later])->where('subject', $french)->whereNull('ended')->exists(), 'Teachers of a deleted subject are ended.');
        // Another school's head cannot open or change this school.
        $this->login('lep.head');
        $this->get("/class-subjects/level/$level?school=$unit")->assertNotFound();
        $this->post('/class-subjects', ['action' => 'deactivate', 'school' => $unit, 'level' => $level, 'subjects' => [$english]])->assertNotFound();
    }

    public function test_hq_can_assign_for_a_school_by_impersonating_in_act_mode(): void
    {
        $c = $this->pilotClass();
        DB::table('level_subjects')->where(['unit_id' => $c->unit_id, 'level' => $c->level])->delete();
        $this->login('hq.admin');
        $this->post('/impersonation', ['target' => User::where('email', 'cpk.head'.DemoSeed::DOMAIN)->value('id'), 'mode' => 'act'])->assertRedirect();
        $this->get('/class-subjects')->assertOk()->assertSee('You can assign subjects');
        $this->post('/class-subjects', ['action' => 'curriculum', 'school' => $c->unit_id, 'level' => $c->level])->assertSessionHasNoErrors();
        $core = ClassSubjects::curriculum('level-primary-4');
        $this->assertSame(count($core), DB::table('level_subjects')->where(['unit_id' => $c->unit_id, 'level' => $c->level])->whereIn('subject', $core)->count());
        $event = DB::table('audit_events')->where('action', 'class_subjects.curriculum')->orderByDesc('id')->first();
        $this->assertNotNull($event->on_behalf_of, 'The change is recorded as made on the school user\'s behalf.');
    }

    public function test_hq_and_lgea_assign_subjects_to_classes_without_teachers(): void
    {
        $c = $this->pilotClass();
        $level = (int) $c->level;
        $english = $this->cat('subject-english');
        $french = $this->cat('subject-french');
        $hausa = $this->cat('subject-hausa');
        DB::table('level_subjects')->where('level', $level)->delete();
        DB::table('level_subjects')->insert(['unit_id' => $c->unit_id, 'level' => $level, 'subject' => $english, 'active' => 0]);
        $lafia = (int) DB::table('units')->where('code', 'NS-LAF-001')->value('id');
        $karu = (int) DB::table('units')->where('code', 'LGEA-KARU')->value('id');
        $this->login('hq.admin');
        $this->get('/standards/class-subjects')->assertOk()->assertSee('Auto-assign subjects')->assertSee('/class-subjects/bulk', false)
            ->assertDontSee('Curriculum versions')->assertDontSee('Bulk edit (saves a new draft version)')->assertDontSee('Minimum / maximum subjects');
        $this->get('/class-subjects')->assertOk()->assertSee('Assign subjects');
        $this->get('/class-subjects/bulk')->assertOk()->assertSee('Step 1: Choose the classes')->assertSee('Step 2: Choose the subjects')
            ->assertSee('btn-success', false)->assertDontSee('name="teacher[]"', false)->assertSee('data-check-all', false)
            ->assertSee('data-filter-by="bulk-lgea"', false)->assertSee('value="'.$c->unit_id.'" data-parent="'.$karu.'"', false);
        $this->post('/class-subjects', ['action' => 'bulk', 'subject' => [$english, $french]])->assertSessionHasErrors('levels');
        // A school outside the chosen LGEA is refused.
        $this->post('/class-subjects', ['action' => 'bulk', 'subject' => [$french], 'levels' => [$level], 'lgea' => $karu, 'target' => $lafia])->assertSessionHasErrors();
        $this->post('/class-subjects', ['action' => 'bulk', 'subject' => [$english, $french], 'levels' => [$level]])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('level_subjects')->where(['unit_id' => $c->unit_id, 'level' => $level, 'subject' => $french, 'active' => 1])->exists());
        $this->assertSame(0, (int) DB::table('level_subjects')->where(['unit_id' => $c->unit_id, 'level' => $level, 'subject' => $english])->value('active'), 'What a school deactivated stays deactivated.');
        $this->assertTrue(DB::table('level_subjects')->where(['unit_id' => $lafia, 'level' => $level, 'subject' => $french])->exists(), 'HQ reaches every school, with or without arms this session.');
        $this->assertFalse(DB::table('teaching')->where(['class_id' => $c->id, 'subject' => $french])->exists(), 'Offices set no teachers.');
        // Karu LGEA reaches Karu schools only.
        $this->login('karu.admin');
        $this->get('/class-subjects/bulk')->assertOk()->assertDontSee('Lafia East Pilot');
        $this->post('/class-subjects', ['action' => 'bulk', 'subject' => [$hausa], 'levels' => [$level]])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('level_subjects')->where(['unit_id' => $c->unit_id, 'level' => $level, 'subject' => $hausa])->exists());
        $this->assertFalse(DB::table('level_subjects')->where(['unit_id' => $lafia, 'level' => $level, 'subject' => $hausa])->exists());
        $this->post('/class-subjects', ['action' => 'bulk', 'subject' => [$hausa], 'levels' => [$level], 'target' => $lafia])->assertSessionHasErrors();
        $this->assertTrue(DB::table('audit_events')->where('action', 'class_subjects.bulk_assigned')->exists());
    }

    public function test_school_bulk_needs_classes_it_offers_and_a_teacher_choice(): void
    {
        $c = $this->pilotClass();
        $teacher = (int) DB::table('people')->where('user_id', User::where('email', 'cpk.teacher'.DemoSeed::DOMAIN)->value('id'))->value('id');
        $french = $this->cat('subject-french');
        $arabic = $this->cat('subject-arabic');
        $jss = $this->cat('level-jss-1');
        $this->login('cpk.head');
        $this->get('/class-subjects')->assertOk()->assertSee('/class-subjects/bulk?school='.$c->unit_id, false);
        $this->get('/class-subjects/bulk?level[]='.$c->level)->assertOk()->assertSee('Step 1: Choose the classes')->assertSee('value="'.$c->level.'" data-check-group', false)
            ->assertSee('name="teacher[]"', false)->assertSee('No teacher yet (add later)')->assertDontSee('JSS 1');
        $base = ['action' => 'bulk', 'school' => $c->unit_id, 'levels' => [$c->level], 'subject' => [$french, $arabic]];
        $this->post('/class-subjects', $base)->assertSessionHasErrors();
        $this->post('/class-subjects', $base + ['teacher' => [$teacher, '']])->assertSessionHasErrors();
        $this->post('/class-subjects', ['action' => 'bulk', 'school' => $c->unit_id, 'subject' => [$french], 'teacher' => [$teacher]])->assertSessionHasErrors('levels');
        $this->post('/class-subjects', ['action' => 'bulk', 'school' => $c->unit_id, 'levels' => [$jss], 'subject' => [$french], 'teacher' => ['later']])->assertSessionHasErrors();
        $this->post('/class-subjects', $base + ['teacher' => ['later', 'later']])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('level_subjects')->where(['unit_id' => $c->unit_id, 'level' => $c->level, 'subject' => $arabic])->exists());
        $this->assertTrue(ClassSubjects::officeSchools()->isEmpty());
        $this->login('cpk.teacher');
        $this->get('/class-subjects/bulk')->assertForbidden();
    }

    public function test_pre_close_checklist_is_a_report_with_pdf_and_excel(): void
    {
        $this->login('hq.admin');
        $term = $this->cat('2026-2027-t1');
        $page = $this->get("/standards/calendar?check=$term")->assertOk()->assertSee('Pre-close checklist')->assertSee('Classes without subjects')->assertSee('export=pdf', false);
        $result = (new \App\Reports\ChecklistReport)->result(\Illuminate\Http\Request::create('/', 'GET', ['check' => $term]));
        $this->assertSame(['section', 'lgea', 'school', 'detail', 'count'], array_keys($result->columns));
        $this->assertSame('First Term, 2026/2027', $result->filters['Period']);
        $this->assertNotEmpty($result->rows);
        $pdf = $this->get("/standards/calendar?check=$term&export=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $xlsx = $this->get("/standards/calendar?check=$term&export=xlsx")->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->getContent());
        $this->assertTrue(DB::table('audit_events')->where('action', 'report.export')->where('details', 'like', '%pre-close-checklist%')->exists());
        // Schools cannot open the checklist.
        $this->login('cpk.head');
        $this->get("/standards/calendar?check=$term")->assertForbidden();
    }

    public function test_optional_is_the_default_and_dropdowns_are_searchable(): void
    {
        $optional = $this->cat('subject-category-optional');
        $this->login('hq.admin');
        $page = $this->get('/standards/subjects')->assertOk()->getContent();
        // Add subject and Add many subjects both default to Optional.
        $editing = DB::table('catalog')->where(['type' => 'subject', 'parent_id' => $optional])->count();
        $this->assertSame(2 + $editing, substr_count($page, '<option value="'.$optional.'" selected>Optional</option>'), 'Each Optional subject edit form, plus the two add forms.');
        $this->post('/standards/subjects', ['action' => 'bulk', 'lines' => 'Music', 'parent_id' => $optional])->assertSessionHasNoErrors();
        $this->assertSame($optional, (int) DB::table('catalog')->where(['type' => 'subject', 'name' => 'Music'])->value('parent_id'));
        // One searchable dropdown everywhere instead of the old "Find an option" box.
        $this->assertStringNotContainsString('Find an option', file_get_contents(public_path('registry.js')));
        $this->assertStringContainsString('data-searchable', file_get_contents(public_path('select-search.js')));
        $c = $this->pilotClass();
        $this->get('/class-subjects?school='.$c->unit_id)->assertOk()->assertSee('/select-search.js', false)
            ->assertSee('id="school" name="school" data-searchable data-autosubmit', false)->assertSee('class="cs-class', false)->assertSee('cs-banner', false);
        $this->login('cpk.head');
        $this->get('/class-subjects/bulk')->assertOk()->assertSee('name="subject[]" required data-searchable', false)->assertSee('name="teacher[]" required data-searchable', false);
    }

    public function test_toasts_sit_top_right(): void
    {
        $css = file_get_contents(public_path('admin.css'));
        $this->assertMatchesRegularExpression('/\.toasts\{position:fixed;right:18px;top:76px/', $css);
        $this->login('hq.admin');
        $this->post('/standards/subjects', ['action' => 'subject', 'name' => 'Toast check', 'parent_id' => $this->cat('subject-category-core')]);
        $this->get('/standards/subjects')->assertSee('class="toasts"', false)->assertSee('Subject saved.');
    }
}
