<?php

namespace Tests;

use App\AcademicCalendar;
use App\Console\Commands\DemoSeed;
use App\Models\User;
use App\Standards;
use App\Ops;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Phase 4A: HQ academic standards, calendar control and the Nasarawa sample data. Runs on nsubebtest inside the
// base-class transaction; the sample data is seeded inside that transaction and rolled back afterwards.
class Phase4ATest extends OperationsTestCase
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

    private function close(string $code, string $reason = 'End of term (test)')
    {
        $this->login('hq.admin');

        return $this->post('/standards/calendar', ['action' => 'status', 'id' => $this->cat($code), 'to' => 'closed', 'reason' => $reason, 'confirm' => 1]);
    }

    private function sheet(): array
    {
        $class = (int) DB::table('class_groups')->where('name', 'Primary 4A')->value('id');
        $people = DB::table('placements')->where(['class_id' => $class, 'current' => 1])->orderBy('person_id')->pluck('person_id')->all();

        return [['class' => $class, 'term' => $this->cat('2026-2027-t1')], $people, $this->cat('subject-english')];
    }

    private function day(): string
    {
        // A weekday inside First Term 2026/2027 that is not in the future.
        $day = min(today()->toDateString(), '2026-12-18');
        $d = \Carbon\Carbon::parse($day);
        while ($d->isWeekend()) {
            $d->subDay();
        }

        return $d->toDateString();
    }

    public function test_term_close_blocks_score_entry_but_publication_still_works(): void
    {
        [$url, $people, $english] = $this->sheet();
        $this->assertCount(12, $people);
        $this->login('cpk.teacher');
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => [$people[0] => ['ca1' => '8', 'exam' => '41']]] + $url)->assertSessionHasNoErrors();
        $sheet = DB::table('result_sheets')->where(['class_id' => $url['class'], 'term_id' => $url['term']])->first();
        $this->assertSame('result-format.education-primary', DB::table('definitions')->where('id', $sheet->scheme_id)->value('code'), 'The result format of the level is the scheme.');
        $this->post('/results', ['action' => 'submit'] + $url)->assertSessionHasNoErrors();
        $this->login('cpk.head');
        $this->post('/results', ['action' => 'approve'] + $url)->assertSessionHasNoErrors();

        $this->close('2026-2027-t1')->assertSessionHasNoErrors();
        $this->assertSame('closed', AcademicCalendar::status(DB::table('catalog')->find($url['term'])));
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => [$people[1] => ['ca1' => '7']]] + $url)->assertSessionHasErrors('calendar');
        // Publication, printing and viewing are still allowed after the term is closed.
        $this->post('/results', ['action' => 'release'] + $url)->assertSessionHasNoErrors();
        $this->assertSame('released', DB::table('result_sheets')->find($sheet->id)->state);
        $this->get('/results/card?sheet='.$sheet->id.'&person='.$people[0].'&format=html')->assertOk();
    }

    public function test_term_close_blocks_cbt_transfer(): void
    {
        [$url, , $english] = $this->sheet();
        $this->login('cpk.teacher');
        $level = $this->cat('level-primary-4');
        $unit = $this->id('NS-KRU-001');
        $this->post('/questions', ['scope' => 'school', 'unit' => $unit, 'pair' => "$level-$english", 'term' => 1, 'type' => 'single', 'body' => 'Plural of child', 'option' => ['children', 'childs'], 'correct' => [0], 'marks' => 1, 'difficulty' => 'easy'])->assertSessionHasNoErrors();
        $q = DB::table('questions')->where('body', 'Plural of child')->value('id');
        $new = ['scope' => 'school', 'unit' => $unit, 'pair' => "$level-$english", 'term_id' => $url['term'], 'title' => 'Sample CBT', 'mode' => 'exam', 'component' => 'ca1', 'minutes' => 10, 'attempts' => 1, 'pass_mark' => 50,
            'opens_at' => now()->subHour()->toDateTimeString(), 'closes_at' => now()->addHour()->toDateTimeString(), 'classes' => [$url['class']]];
        $tests = [];
        foreach (['Sample CBT', 'Sample CBT 2'] as $title) {
            $this->post('/cbt/tests', ['title' => $title] + $new)->assertSessionHasNoErrors();
            $tests[] = $id = DB::table('cbt_tests')->where('title', $title)->value('id');
            $this->post("/cbt/tests/$id/questions", ['questions' => [$q], 'pick' => 'fixed'])->assertSessionHasNoErrors();
        }
        $this->post("/cbt/tests/$tests[0]", ['action' => 'open'])->assertSessionHasNoErrors();
        $this->post("/cbt/tests/$tests[0]", ['action' => 'close'])->assertSessionHasNoErrors();
        $this->close('2026-2027-t1')->assertSessionHasNoErrors();
        $this->login('cpk.teacher');
        $this->post("/cbt/tests/$tests[0]/transfer/{$url['class']}")->assertSessionHasErrors('calendar');
        $this->post("/cbt/tests/$tests[1]", ['action' => 'open'])->assertSessionHasErrors('calendar');
    }

    public function test_term_close_blocks_attendance(): void
    {
        [$url, $people] = $this->sheet();
        $this->close('2026-2027-t1')->assertSessionHasNoErrors();
        $this->login('cpk.teacher');
        $this->post('/attendance', ['action' => 'mark', 'unit' => $this->id('NS-KRU-001'), 'kind' => 'learner', 'class' => $url['class'], 'day' => $this->day(),
            'status' => array_fill_keys($people, 'attendance_status-present')])->assertSessionHasErrors('calendar');
        $this->assertSame(0, DB::table('attendance_registers')->where('class_id', $url['class'])->count());
    }

    public function test_term_close_blocks_lesson_notes(): void
    {
        [$url, , $english] = $this->sheet();
        $this->close('2026-2027-t1')->assertSessionHasNoErrors();
        $this->login('cpk.teacher');
        $this->post('/lessons', ['action' => 'note', 'class' => $url['class'], 'subject' => $english, 'term' => $url['term'], 'week' => 1, 'topic' => 'Nouns', 'objectives' => 'Identify nouns', 'method' => 'Discussion'])
            ->assertSessionHasErrors('calendar');
        $this->assertSame(0, DB::table('lesson_notes')->where('class_id', $url['class'])->count());
    }

    public function test_session_close_blocks_enrolment_and_placement_and_reopen_rules(): void
    {
        $cpk = $this->id('NS-KRU-001');
        $this->close('2026-2027', 'No')->assertSessionHasErrors();
        $this->close('2026-2027')->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('catalog')->where(['type' => 'term', 'parent_id' => $this->cat('2026-2027')])->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'closed'))->count(), 'Closing a session closes its terms.');
        // Enrolment refused.
        try {
            app(\App\Education::class)->register('learner', $cpk, ['first_name' => 'Hauwa', 'surname' => 'Odeh', 'gender' => 'gender-female', 'birth' => '2017-01-05', 'starts' => $this->day(), 'admission' => 'NS-KRU-001-L99', 'enrolment' => 'enrolment-enrolled']);
            $this->fail('Enrolment in a closed session must be refused.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('calendar', $e->errors());
        }
        // Placement refused: an enrolled learner who is not yet placed.
        $unplaced = DB::table('enrolments as e')->where(['e.unit_id' => $cpk, 'e.current' => 1])->whereNull('e.closed_on')->whereNotExists(fn ($q) => $q->from('placements as p')->whereColumn('p.person_id', 'e.person_id')->where('p.current', 1))->value('person_id');
        $this->post("/registry/learner/$unplaced", ['action' => 'placement', 'class_id' => DB::table('class_groups')->where('name', 'Primary 4A')->value('id'), 'starts' => $this->day(), 'reason' => 'Class placement'])
            ->assertSessionHasErrors('calendar');
        // Reopen: needs calendar.reopen and a reason.
        $this->login('hq.officer2');
        $this->post('/standards/calendar', ['action' => 'status', 'id' => $this->cat('2026-2027'), 'to' => 'open', 'reason' => 'Correction window'])->assertForbidden();
        $this->login('hq.admin');
        $this->post('/standards/calendar', ['action' => 'status', 'id' => $this->cat('2026-2027'), 'to' => 'open'])->assertSessionHasErrors();
        $this->post('/standards/calendar', ['action' => 'status', 'id' => $this->cat('2026-2027'), 'to' => 'open', 'reason' => 'Correction window'])->assertSessionHasNoErrors();
        $this->assertSame('open', AcademicCalendar::status(DB::table('catalog')->find($this->cat('2026-2027'))));
        $this->assertSame(1, DB::table('audit_events')->where('action', 'calendar.closed')->where('details', 'like', '%"period":'.$this->cat('2026-2027').',%')->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'calendar.reopened')->where('details', 'like', '%Correction window%')->count());
        // Both are refused while impersonating.
        $this->post('/impersonation', ['target' => User::where('email', 'cpk.head'.DemoSeed::DOMAIN)->value('id'), 'mode' => 'act'])->assertRedirect();
        $this->post('/standards/calendar', ['action' => 'status', 'id' => $this->cat('2026-2027'), 'to' => 'closed', 'reason' => 'Impersonated close', 'confirm' => 1])->assertForbidden();
        $this->post('/standards/calendar', ['action' => 'status', 'id' => $this->cat('2025-2026'), 'to' => 'open', 'reason' => 'Impersonated reopen'])->assertForbidden();
        $this->assertSame('closed', AcademicCalendar::status(DB::table('catalog')->find($this->cat('2025-2026'))));
        $this->assertSame('open', AcademicCalendar::status(DB::table('catalog')->find($this->cat('2026-2027'))));
        foreach (['calendar.close', 'calendar.reopen'] as $blocked) {
            $this->assertSame(1, DB::table('audit_events')->where('action', 'impersonation.blocked')->where('details', 'like', '%"action":"'.$blocked.'"%')->count());
        }
    }

    public function test_sessions_are_names_only_and_terms_carry_the_dates(): void
    {
        $this->login('hq.admin');
        $this->post('/standards/calendar', ['action' => 'session', 'name' => '2027/2029'])->assertSessionHasErrors();
        $this->post('/standards/calendar', ['action' => 'session', 'name' => '2026/2027'])->assertSessionHasErrors();
        $this->post('/standards/calendar', ['action' => 'session', 'name' => '2027/2028'])->assertSessionHasNoErrors();
        $s = DB::table('catalog')->where(['type' => 'session', 'code' => '2027-2028'])->first();
        $this->assertSame(['2027/2028', 'planned', null, null], [$s->name, $s->status, $s->starts, $s->ends]);
        $term = ['action' => 'term', 'parent_id' => $s->id, 'position' => 1, 'resumption' => '2028-01-10'];
        // A term only has vacation, resumption and times school opened; it must follow the term before it.
        $this->post('/standards/calendar', $term + ['vacation' => '2027-07-01'])->assertSessionHasErrors();
        $this->post('/standards/calendar', $term + ['vacation' => '2028-01-20'])->assertSessionHasErrors();
        // Times school opened cannot exceed the working days from the previous resumption (13 Sep 2027) to vacation.
        $this->post('/standards/calendar', $term + ['vacation' => '2027-12-17', 'days' => 150])->assertSessionHasErrors();
        $this->post('/standards/calendar', $term + ['vacation' => '2027-12-17', 'days' => 62])->assertSessionHasNoErrors();
        $t = DB::table('catalog')->where('code', '2027-2028-t1')->first();
        $this->assertSame(['First Term', '2027-09-13', '2027-12-17', 62], [$t->name, $t->starts, $t->ends, AcademicCalendar::timesOpened($t, $this->id('HQ'))]);
        $this->assertSame(['2027-09-13', '2027-12-17'], array_values((array) DB::table('catalog')->where('id', $s->id)->first(['starts', 'ends'])), 'The session span follows its terms.');
        // Changing the previous term's resumption moves this term's derived start.
        $prev = DB::table('catalog')->where('code', '2026-2027-t3')->first();
        $this->post('/standards/calendar', ['action' => 'term', 'parent_id' => $prev->parent_id, 'id' => $prev->id, 'position' => 3, 'vacation' => $prev->vacation, 'resumption' => '2027-09-20'])->assertSessionHasNoErrors();
        $this->assertSame('2027-09-20', DB::table('catalog')->where('id', $t->id)->value('starts'));
        $this->get('/standards/calendar')->assertOk()->assertSee('Times school opened')->assertDontSee('Mid-term')->assertDontSee('name="starts"', false)->assertDontSee('name="code"', false);
    }

    public function test_a_session_added_by_mistake_can_be_deleted_only_while_unused(): void
    {
        $this->login('hq.admin');
        $this->post('/standards/calendar', ['action' => 'session', 'name' => '2027/2028'])->assertSessionHasNoErrors();
        $s = DB::table('catalog')->where(['type' => 'session', 'code' => '2027-2028'])->first();
        $this->post('/standards/calendar', ['action' => 'term', 'parent_id' => $s->id, 'position' => 1, 'vacation' => '2027-12-17'])->assertSessionHasNoErrors();
        // In use: a class in the session (learners are placed through classes) blocks deletion.
        $level = DB::table('catalog')->where(['type' => 'level', 'code' => 'level-primary-1'])->value('id');
        $class = DB::table('class_groups')->insertGetId(['unit_id' => $this->id('NS-KRU-001'), 'session' => $s->id, 'level' => $level, 'name' => 'Mistake class']);
        $this->assertNotEmpty(AcademicCalendar::deleteBlockers($s->id));
        $this->post('/standards/calendar', ['action' => 'delete', 'id' => $s->id, 'reason' => 'Added by mistake'])->assertSessionHasErrors();
        DB::table('class_groups')->where('id', $class)->delete();
        // Only records block a delete (owner rule): sessions with classes or standards keep, status does not matter.
        $current = DB::table('catalog')->where(['type' => 'session', 'code' => '2026-2027'])->first();
        $this->assertNotContains('It is the current session.', AcademicCalendar::deleteBlockers($current));
        $this->assertTrue(collect(AcademicCalendar::deleteBlockers($current))->contains(fn ($w) => str_contains($w, 'class(es) are set up')));
        $this->assertNotEmpty(AcademicCalendar::deleteBlockers(DB::table('catalog')->where(['type' => 'session', 'code' => '2025-2026'])->value('id')));
        // An empty session is deletable even while it is open and current.
        AcademicCalendar::setStatus($s->id, 'open');
        AcademicCalendar::makeCurrent($s->id);
        $this->get('/standards/calendar')->assertOk()->assertSee('It is the current session, so afterwards no session is current');
        // Unused: no reason is asked; the session and its terms go, and the audit keeps them.
        $this->assertSame([], AcademicCalendar::deleteBlockers($s->id));
        $this->get('/standards/calendar')->assertOk()->assertDontSee('minlength="5" maxlength="240"></label><button class="danger">Delete session', false);
        $this->post('/standards/calendar', ['action' => 'delete', 'id' => $s->id])->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('catalog')->where('id', $s->id)->orWhere('parent_id', $s->id)->exists());
        $this->assertTrue(DB::table('audit_events')->where('action', 'calendar.session.deleted')->where('details', 'like', '%2027-2028%')->exists());
        $this->get('/standards/calendar')->assertOk()->assertDontSee('<h3>2027/2028</h3>', false)->assertDontSee('QA session');
    }

    public function test_sessions_are_paged_newest_first_and_saving_stays_on_the_page(): void
    {
        $this->login('hq.admin');
        for ($y = 2027; $y < 2033; $y++) {
            $this->post('/standards/calendar', ['action' => 'session', 'name' => $y.'/'.($y + 1)])->assertSessionHasNoErrors()->assertRedirect('/standards/calendar');
        }
        $names = DB::table('catalog')->where(['type' => 'session', 'active' => 1])->orderByDesc('code')->pluck('name');
        $last = (int) ceil($names->count() / 5);
        $this->assertGreaterThan(1, $last);
        $first = $this->get('/standards/calendar')->assertOk()->assertSee('page=2', false)->assertSee('Showing 1 to 5 of '.$names->count());
        $second = $this->get('/standards/calendar?page=2')->assertOk();
        foreach ($names as $i => $name) {
            $i < 5 ? $first->assertSee("<h3>$name</h3>", false) : $first->assertDontSee("<h3>$name</h3>", false);
            intdiv($i, 5) === 1 ? $second->assertSee("<h3>$name</h3>", false) : $second->assertDontSee("<h3>$name</h3>", false);
        }
        // A page past the end shows the last one; a change made on page 2 returns to page 2.
        $this->get('/standards/calendar?page=99')->assertOk()->assertSee('<h3>'.$names->last().'</h3>', false);
        $this->post('/standards/calendar?page=2', ['action' => 'current', 'id' => $this->cat('2026-2027-t2')])->assertSessionHasNoErrors()->assertRedirect('/standards/calendar?page=2');
        // An older session opens on the page that lists it.
        $this->post('/standards/calendar', ['action' => 'session', 'name' => '2019/2020'])->assertSessionHasNoErrors()->assertRedirect('/standards/calendar?page='.(intdiv($names->count(), 5) + 1));
    }

    public function test_a_refused_form_returns_to_its_page_not_to_the_stylesheet(): void
    {
        $this->login('hq.admin');
        $current = DB::table('catalog')->where(['type' => 'session', 'code' => '2026-2027'])->value('id');
        // The browser loads /brand.css (and branding images) after each page; they must not become the page a refused form returns to.
        $this->get('/standards/calendar')->assertOk()->assertSee('session-block', false)->assertSee('term-actions', false)->assertSee('New session');
        $this->get('/brand.css')->assertOk();
        $this->post('/standards/calendar', ['action' => 'delete', 'id' => $current, 'reason' => 'Added by mistake'])->assertRedirect(url('/standards/calendar'))->assertSessionHasErrors();
        $this->get('/standards/subjects')->assertOk();
        $this->get('/brand.css')->assertOk();
        $this->post('/standards/subjects', ['action' => 'delete', 'id' => DB::table('catalog')->where('code', 'subject-english')->value('id')])->assertRedirect(url('/standards/subjects'));
    }

    public function test_exactly_one_current_session_and_term(): void
    {
        $count = fn ($type) => DB::table('catalog')->where(['type' => $type, 'eligible' => 1, 'active' => 1])->count();
        $this->assertSame([1, 1], [$count('session'), $count('term')]);
        $this->assertSame('2026-2027-t1', AcademicCalendar::current('term')->code);
        $this->login('hq.admin');
        $this->post('/standards/calendar', ['action' => 'current', 'id' => $this->cat('2026-2027-t2')])->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [$count('session'), $count('term')]);
        $this->assertSame('2026-2027-t2', AcademicCalendar::current('term')->code);
        $this->post('/standards/calendar', ['action' => 'current', 'id' => $this->cat('2025-2026')])->assertSessionHasErrors();
        $this->post('/standards/calendar', ['action' => 'current', 'id' => $this->cat('2025-2026-t1')])->assertSessionHasErrors();
        $this->assertSame('2026-2027', AcademicCalendar::current('session')->code);
    }

    public function test_standards_items_added_by_mistake_can_be_deleted_only_while_unused(): void
    {
        $start = (int) DB::table('audit_events')->max('id');
        $this->login('hq.admin');
        // A subject added by mistake and not used anywhere is deleted; one in the curriculum is refused with the reason.
        $this->post('/standards/subjects', ['action' => 'subject', 'code' => 'subject-mistake', 'name' => 'Mistake', 'position' => 99, 'active' => 1])->assertSessionHasNoErrors();
        $mistake = DB::table('catalog')->where('code', 'subject-mistake')->value('id');
        $this->post('/standards/subjects', ['action' => 'delete', 'id' => $mistake])->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('catalog')->where('id', $mistake)->exists());
        $english = DB::table('catalog')->where('code', 'subject-english')->value('id');
        $this->post('/standards/subjects', ['action' => 'delete', 'id' => $english])->assertSessionHasErrors();
        $this->assertTrue(DB::table('catalog')->where('id', $english)->exists());
        $this->assertNotEmpty(Standards::usage('catalog', DB::table('catalog')->find($english)));
        // A class level with classes is refused; an education level with class levels is refused.
        $this->post('/standards/levels', ['action' => 'delete', 'id' => DB::table('catalog')->where('code', 'level-primary-4')->value('id')])->assertSessionHasErrors();
        $this->post('/standards/levels', ['action' => 'delete', 'id' => DB::table('catalog')->where('code', 'education-primary')->value('id')])->assertSessionHasErrors();
        // Items of another page cannot be deleted through this one.
        $this->post('/standards/levels', ['action' => 'delete', 'id' => $english])->assertNotFound();
        // School types: an unused type goes with its level mapping; a type used by schools stays.
        $this->post('/standards/school-types', ['code' => 'mistake-type', 'name' => 'Mistake type', 'position' => 9, 'active' => 1, 'educations' => [DB::table('catalog')->where('code', 'education-primary')->value('id')]])->assertSessionHasNoErrors();
        $type = DB::table('classifications')->where('code', 'mistake-type')->value('id');
        $this->post('/standards/school-types', ['action' => 'delete', 'id' => $type])->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('classification_levels')->where('classification_id', $type)->exists());
        $this->post('/standards/school-types', ['action' => 'delete', 'id' => DB::table('classifications')->where('code', 'junior-secondary')->value('id')])->assertSessionHasErrors();
        // A behaviour trait added by mistake is deleted; a domain with traits is refused.
        $domain = DB::table('catalog')->where('type', 'behaviour_domain')->first();
        $this->post('/standards/behaviour', ['action' => 'traits', 'parent_id' => $domain->id, 'name' => ['Mistake']])->assertSessionHasNoErrors();
        $this->post('/standards/behaviour', ['action' => 'delete', 'id' => DB::table('catalog')->where('code', 'behaviour-mistake')->value('id')])->assertSessionHasNoErrors();
        $this->post('/standards/behaviour', ['action' => 'delete', 'id' => $domain->id])->assertSessionHasErrors();
        // A draft version can be deleted; a published version cannot.
        $published = DB::table('definitions')->where(['family' => 'curriculum', 'state' => 'published', 'unit_id' => $this->id('HQ')])->first();
        $this->post('/standards/class-subjects', ['action' => 'delete-version', 'id' => $published->id])->assertSessionHasErrors();
        $draft = Ops::draft('curriculum', 'subjects.manage', $this->id('HQ'), 'mistake', 'Mistake curriculum', json_decode($published->body, true), today()->toDateString());
        $this->post('/standards/class-subjects', ['action' => 'delete-version', 'id' => $draft])->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('definitions')->where('id', $draft)->exists());
        $this->assertSame(4, DB::table('audit_events')->whereIn('action', ['standards.deleted', 'standards.version.deleted'])->where('id', '>', $start)->count());
        $this->get('/standards/subjects')->assertOk()->assertSee('data-confirm="Delete only English Studies?', false)->assertSee('data-open="modal-', false)->assertSee('Edit English Studies')->assertDontSee('<summary>Edit', false);
        foreach (['calendar', 'levels', 'school-types', 'behaviour'] as $p) {
            $this->get("/standards/$p")->assertOk()->assertSee('data-open="modal-', false)->assertDontSee('<summary>Edit', false);
        }
    }

    public function test_school_sees_only_class_levels_of_its_type(): void
    {
        $codes = fn ($school) => Standards::classLevels($this->id($school))->pluck('code')->all();
        $this->assertSame(['level-junior-secondary-1', 'level-junior-secondary-2', 'level-junior-secondary-3'], $codes('NS-KRU-003'));
        $this->assertSame(['level-early-childhood-1', 'level-early-childhood-2', 'level-primary-1', 'level-primary-2', 'level-primary-3', 'level-primary-4', 'level-primary-5', 'level-primary-6'], $codes('NS-KRU-001'));
        $this->assertCount(8, $codes('NS-LAF-001'), 'Every primary school has ECCE (owner list of school types).');
        $this->login('cpk.head');
        $this->post('/registry/school/'.$this->id('NS-KRU-001'), ['action' => 'class', 'name' => 'JSS 1A', 'session' => '2026-2027', 'level' => 'level-junior-secondary-1'])->assertSessionHasErrors();
        $this->assertFalse(DB::table('class_groups')->where('name', 'JSS 1A')->exists());
    }

    public function test_school_and_lgea_users_cannot_manage_standards(): void
    {
        $this->login('cpk.head');
        foreach (['subjects', 'class-subjects', 'grading', 'formats', 'calendar', 'behaviour'] as $page) {
            $this->get("/standards/$page")->assertForbidden();
        }
        $this->post('/standards/subjects', ['action' => 'subject', 'code' => 'subject-school-made', 'name' => 'School made', 'position' => 1, 'active' => 1])->assertForbidden();
        $this->post('/registry/configuration', ['type' => 'subject', 'code' => 'subject-school-made', 'name' => 'School made', 'position' => 1, 'active' => 1])->assertForbidden();
        $this->assertFalse(DB::table('catalog')->where('code', 'subject-school-made')->exists());
        $this->login('lafia.admin');
        $this->get('/standards/grading')->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee('/standards/calendar');
        $this->login('hq.officer2');
        foreach (array_keys(Standards::PAGES) as $page) {
            $this->get("/standards/$page")->assertOk();
        }
        $this->get('/dashboard')->assertOk()->assertSee('Academic standards')->assertSee('/standards/formats');
    }

    public function test_seeded_standards_match_the_brief(): void
    {
        $body = json_decode(Standards::published('curriculum', 'nerdc-2025')->body, true);
        $shape = collect($body['levels'])->map(fn ($l) => [$l['min'], $l['max'], count($l['items'])])->all();
        $this->assertSame([7, 7, 7], $shape['level-early-childhood-1']);
        foreach (['level-primary-1', 'level-primary-2', 'level-primary-3'] as $l) {
            $this->assertSame([9, 10, 10], $shape[$l]);
        }
        foreach (['level-primary-4', 'level-primary-5', 'level-primary-6'] as $l) {
            $this->assertSame([11, 13, 13], $shape[$l]);
        }
        foreach (['level-junior-secondary-1', 'level-junior-secondary-2', 'level-junior-secondary-3'] as $l) {
            $this->assertSame([12, 14, 13], $shape[$l]);
        }
        $this->assertCount(11, $shape);
        $this->assertSame(['level-early-childhood-1', 'level-early-childhood-2'], $body['provisional']);
        $this->assertSame(['choose' => 1, 'subjects' => ['subject-hausa', 'subject-yoruba', 'subject-igbo']], json_decode(DB::table('catalog')->where('code', 'choice-nigerian-language')->value('choices'), true));
        $this->assertCount(6, json_decode(DB::table('catalog')->where('code', 'choice-trade')->value('choices'), true)['subjects']);
        $grading = json_decode(Standards::gradingFor('education-primary')->body, true);
        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F'], array_column($grading['bands'], 'grade'));
        $this->assertSame([80, 70, 60, 50, 40, 0], array_map('intval', array_column($grading['bands'], 'min')));
        $this->assertTrue(\App\ResultFormat::levels()['education-early-childhood']->comments, 'ECCE starts with comment results.');
        $this->assertEquals(['education-early-childhood' => [null], 'education-primary' => [20, 20, 60], 'education-junior-secondary' => [10, 10, 20, 60]],
            \App\ResultFormat::levels()->map(fn ($l) => [...$l->cas, $l->exam])->all());
        $this->assertSame(8, DB::table('catalog')->where(['type' => 'behaviour', 'active' => 1])->whereIn('code', array_map(fn ($n) => 'behaviour-'.\Illuminate\Support\Str::slug($n), array_merge(...array_values(\App\Seeding\AcademicStandards::TRAITS))))->count());
        $this->assertSame([5, 4, 3, 2, 1], DB::table('catalog')->where('type', 'behaviour_rating')->orderByDesc('position')->pluck('position')->map(fn ($v) => (int) $v)->all());
        $types = DB::table('classifications as c')->join('classification_levels as m', 'm.classification_id', 'c.id')->where('c.active', 1)->groupBy('c.code')->selectRaw('c.code, count(*) n')->pluck('n', 'code')->map(fn ($v) => (int) $v)->all();
        $this->assertSame(['early-childhood' => 1, 'junior-secondary' => 1, 'primary' => 1, 'primary-eccde' => 2], collect($types)->sortKeys()->all());
        $this->assertSame(['ECCE', 'Primary school without ECCE', 'Primary school with ECCE', 'Junior Secondary School'], DB::table('classifications')->where('active', 1)->orderBy('position')->pluck('name')->all());
        $this->assertSame(0, DB::table('units as u')->join('classifications as c', 'c.id', 'u.classification_id')->where(['u.kind' => 'school', 'u.active' => 1, 'c.active' => 0])->count(), 'Every active school has one of the four types.');
        // A type used by active schools cannot be set inactive.
        $this->login('hq.admin');
        $jss = DB::table('classifications')->where('code', 'junior-secondary')->first();
        $this->post('/standards/school-types', ['id' => $jss->id, 'code' => $jss->code, 'name' => $jss->name, 'position' => $jss->position, 'active' => 0])->assertSessionHasErrors();
        $this->get('/standards/school-types')->assertOk()->assertSee('Primary school with ECCE')->assertSee('Primary school without ECCE')->assertDontSee('Basic school')->assertDontSee('Practice combined');
    }

    public function test_sample_counts_match_the_document_and_retired_units_are_hidden(): void
    {
        preg_match_all('/^\| `([a-z_]+)` \| (\d+) \|/m', file_get_contents(base_path('docs/SAMPLE_DATA_EXPECTED.md')), $m);
        $expected = array_map('intval', array_combine($m[1], $m[2]));
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, collect(DemoSeed::counts())->except('retired_units')->all());
        $first = DemoSeed::counts();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'));
        $this->assertSame($first, DemoSeed::counts(), 'A second run must not create or change any sample record.');
        $this->assertSame(0, DB::table('units')->where('code', 'like', 'DEV-%')->where('active', 1)->count());
        $this->login('hq.admin');
        $this->get('/schools')->assertOk()->assertSee('Central Pilot Primary School, New Karu')->assertDontSee('Demo School A1');
        $this->get('/lgeas')->assertOk()->assertSee('Lafia LGEA')->assertSee('Toto LGEA')->assertDontSee('Demo Authority A');
        // The sample note is in the bell, not on the dashboard (owner, 21 December 2026).
        $this->get('/dashboard')->assertOk()->assertDontSee('SAMPLE DATA')->assertSee('Sample records');
        $this->get('/learners')->assertOk()->assertSee('Sample data');
        $this->assertFalse(User::where('email', 'area@example.invalid')->value('active') ? true : false, 'Users of retired fixture units are inactive.');
    }

    public function test_sample_purge_retires_only_sample_people(): void
    {
        $real = $this->staff($this->id('NS-KRU-001'), 'NotSample');
        $this->assertSame(0, Artisan::call('nsubeb:sample-purge'));
        $this->assertSame(0, DemoSeed::counts()['people']);
        $this->assertNull(DB::table('people')->find($real)->archived_at);
        $this->assertSame(0, (int) User::where('email', 'cpk.learner1'.DemoSeed::DOMAIN)->value('active'));
        $this->assertSame(1, (int) User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->value('active'), 'Office accounts without a sample person stay active.');
    }
}
