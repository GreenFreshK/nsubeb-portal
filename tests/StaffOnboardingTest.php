<?php

namespace Tests;

use App\BulkStaff;
use App\Console\Commands\DemoSeed;
use App\LearnerLogin;
use App\Models\User;
use App\StaffLists;
use App\StaffLogin;
use App\StaffRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Staff added from a list, their logins, the record they fill in and the office checks, transfers and the lists of headquarters. */
class StaffOnboardingTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        Storage::fake('local');
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function signedIn(object $p)
    {
        return $this->flushSession()->actingAs(User::findOrFail($p->user_id)->fresh());
    }

    private function row(int $line, string $first, string $surname, string $birth = '05/11/1984', array $more = []): array
    {
        return $more + ['line' => $line, 'first_name' => $first, 'middle_name' => '', 'surname' => $surname, 'gender' => 'gender-female', 'religion' => 'religion-islam', 'birth' => $birth];
    }

    private function typed(string $school, array $rows, array $more = [])
    {
        return $this->from('/staff/bulk')->post('/staff/bulk', $more + ['method' => 'typed', 'school' => $this->id($school), 'work' => 'work-teaching', 'rows' => json_encode($rows)]);
    }

    private function person(string $surname): object
    {
        return DB::table('people')->where(['kind' => 'staff', 'surname' => $surname])->orderByDesc('id')->firstOrFail();
    }

    private function add(string $surname, string $school = 'NS-KRU-001', string $work = 'work-teaching'): object
    {
        $this->login('cpk.head');
        $this->typed($school, [$this->row(1, 'Zubaida', $surname)], ['work' => $work])->assertSessionHasNoErrors();

        return $this->person($surname);
    }

    private function cat(string $code): int
    {
        return (int) $this->id($code, 'catalog');
    }

    public function test_only_offices_and_school_officers_add_staff_and_only_in_their_own_schools(): void
    {
        foreach (['cpk.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            foreach (['/staff/bulk', '/staff/bulk/template', '/staff/bulk/sheet', '/staff/logins', '/staff/logins/cards', '/staff/transfers', '/staff-lists'] as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->typed('NS-KRU-001', [$this->row(1, 'Zubaida', 'Testcase')])->assertForbidden();
            $this->postJson('/staff/bulk/scan', ['school' => $this->id('NS-KRU-001')])->assertForbidden();
        }
        $this->login('cpk.head');
        $this->get('/staff/bulk')->assertOk()->assertSee('Central Pilot Primary School')->assertSee('Staff data entry')->assertSee('STF/'.date('Y').'/');
        $this->get('/staff/bulk?school='.$this->id('NS-KEF-001'))->assertForbidden();
        $this->typed('NS-KEF-001', [$this->row(1, 'Zubaida', 'Testcase')])->assertForbidden();
        $this->get('/staff-lists')->assertForbidden();
        $this->login('hq.admin');
        $this->get('/staff/bulk')->assertOk()->assertSee('Which school?');
        $this->typed('NS-KEF-001', [$this->row(1, 'Zubaida', 'Testcase')])->assertSessionHasNoErrors();
    }

    public function test_a_list_gives_every_person_a_user_id_and_a_password_that_works(): void
    {
        $this->login('cpk.head');
        $this->typed('NS-KRU-001', [$this->row(1, 'ZUBAIDA', 'TESTCASE', '1984-11-05'), $this->row(2, 'Tanko', 'Testlist', '5.11.1979', ['gender' => 'm', 'middle_name' => 'Audu', 'religion' => 'C'])])
            ->assertSessionHasNoErrors()->assertRedirect('/staff/bulk?school='.$this->id('NS-KRU-001'));
        $a = $this->person('Testcase');
        $b = $this->person('Testlist');
        $this->assertSame(['Zubaida', '1984-11-05', '1979-11-05', 'Audu'], [$a->first_name, $a->birth, $b->birth, $b->middle_name]);
        $this->assertSame([$this->cat('religion-islam'), $this->cat('religion-christianity'), $this->cat('gender-male')], [(int) $a->religion, (int) $b->religion, (int) $b->gender]);
        $this->assertMatchesRegularExpression('#^STF/'.date('Y').'/[A-Z]{3}-[A-Z]{3}/\d{5}$#D', $a->identifier);
        $this->assertSame((int) substr($a->identifier, -5) + 1, (int) substr($b->identifier, -5));
        $secret = LearnerLogin::reveal(DB::table('staff_logins')->where('person_id', $a->id)->value('secret'));
        $this->assertMatchesRegularExpression('/^[a-hjkmnp-z2-9]{8}$/D', $secret);
        $this->get('/staff/bulk?school='.$this->id('NS-KRU-001'))->assertOk();
        auth()->logout();
        $this->flushSession()->from('/login')->post('/login', ['email' => strtolower($a->identifier), 'password' => $secret])->assertRedirect('/dashboard');
        $this->assertSame((int) $a->user_id, auth()->id());
        $this->get('/dashboard')->assertOk()->assertSee('Finish your staff record');
        $this->get('/my-profile')->assertOk()->assertSee('Zubaida Testcase')->assertSee($a->identifier);
        $this->get('/staff/bulk')->assertForbidden();
        // Their own password: 8 characters are enough, and the card forgets the old one.
        $this->post('/account/password', ['current_password' => $secret, 'password' => 'mangos42', 'password_confirmation' => 'mangos42'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('staff_logins')->where('person_id', $a->id)->value('secret'));
        // Somebody who does not teach signs in too, without the teacher pages.
        $c = $this->add('Testclerk', 'NS-KRU-001', 'work-non-teaching');
        $this->assertSame(['staff-member'], DB::table('assignments as x')->join('roles as r', 'r.id', 'x.role_id')->where('x.user_id', $c->user_id)->pluck('r.code')->all());
        $this->signedIn($c)->get('/my-profile')->assertOk()->assertDontSee('Subjects taught in this school');
        $this->get('/dashboard')->assertOk();
    }

    public function test_dates_are_read_day_first(): void
    {
        foreach (['05/11/1984' => '1984-11-05', '5-11-1984' => '1984-11-05', '5.11.1984' => '1984-11-05', '1984-11-05' => '1984-11-05', '05111984' => '1984-11-05', '30991' => '1984-11-05', '5 Nov 1984' => '1984-11-05', '5th November, 1984' => '1984-11-05', '' => '',
            '31/02/1984' => null, '13/13/1984' => null, '5/11/84' => null, 'unknown' => null] as $written => $day) {
            $this->assertSame($day, BulkStaff::day($written), "Written as $written");
        }
    }

    public function test_one_bad_line_saves_nothing_and_the_same_person_is_not_added_twice(): void
    {
        $this->login('cpk.head');
        $before = DB::table('people')->count();
        $this->typed('NS-KRU-001', [$this->row(1, 'Good', 'Testcase'), $this->row(2, '', 'Testcase', ''), $this->row(3, 'Young', 'Testcase', today()->subYears(9)->format('d/m/Y')), $this->row(4, 'Odd', 'Testcase', '31/02/1980', ['gender' => 'x'])])
            ->assertSessionHasErrors(['line.2', 'line.3', 'line.4'])->assertSessionDoesntHaveErrors(['line.1']);
        $this->typed('NS-KRU-001', [$this->row(1, 'Good', 'Testcase')], ['work' => ''])->assertSessionHasErrors('work');
        $this->assertSame($before, DB::table('people')->count());
        $this->typed('NS-KRU-001', [$this->row(1, 'Good', 'Testcase')])->assertSessionHasNoErrors();
        $this->typed('NS-KRU-001', [$this->row(1, 'Good', 'Testcase')])->assertSessionHasErrors(['line.1', 'same_names']);
        // The same names and birth date in another school: the officer is told to transfer instead.
        $this->login('hq.admin');
        $this->typed('NS-KEF-001', [$this->row(1, 'Good', 'Testcase')])->assertSessionHasErrors(['line.1']);
        $this->assertStringContainsString('Transfer the person instead', session('errors')->first('line.1'));
        $this->typed('NS-KEF-001', [$this->row(1, 'Good', 'Testcase')], ['same_names' => 1])->assertSessionHasNoErrors();
        $this->assertSame($before + 2, DB::table('people')->count());
    }

    public function test_excel_template_and_paper_list(): void
    {
        $this->login('cpk.head');
        $school = $this->id('NS-KRU-001');
        $file = tempnam(sys_get_temp_dir(), 'staff').'.xlsx';
        try {
            file_put_contents($file, $this->get("/staff/bulk/template?school=$school&work=work-teaching")->assertOk()->streamedContent());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);
            $s = $book->getSheetByName('Staff');
            $this->assertSame('Date of birth *', $s->getCell('G6')->getValue());
            $this->assertStringContainsString('Teaching staff', $s->getCell('A3')->getValue());
            $s->fromArray(['Ladi', '', 'Testexcel', 'Female', 'Islam'], null, 'B7');
            $s->setCellValue('G7', 30991); // a date as Excel keeps it
            $s->fromArray(['Musa', '', 'Testexcel', 'Male', '', '17/03/1990'], null, 'B8');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);
            $send = fn ($to) => $this->from('/staff/bulk')->post('/staff/bulk', ['method' => 'excel', 'school' => $to, 'work' => 'work-teaching', 'file' => new UploadedFile($file, 'staff.xlsx', null, null, true)]);
            $send($school)->assertSessionHasNoErrors();
            $this->assertSame(['1984-11-05', '1990-03-17'], DB::table('people')->where('surname', 'Testexcel')->orderBy('id')->pluck('birth')->all());
            $this->login('hq.admin');
            $send($this->id('NS-KEF-001'))->assertSessionHasErrors('record');
        } finally {
            @unlink($file);
        }
        $this->assertStringStartsWith('%PDF', $this->get("/staff/bulk/sheet?school=$school&learners=20")->assertOk()->getContent());
    }

    public function test_a_photo_of_the_paper_list_fills_the_table(): void
    {
        $rows = ['rows' => [['first_name' => 'LADI', 'middle_name' => '', 'surname' => 'ODEH', 'gender' => 'F', 'religion' => 'C', 'birth' => '05/11/1984', 'unsure' => []], ['first_name' => 'Musa', 'middle_name' => '', 'surname' => 'Bello', 'gender' => 'M', 'religion' => '', 'birth' => '41/11/1984', 'unsure' => []]]];
        $answer = 'The number is 4827.';
        Http::fake(function ($request) use (&$answer) {
            return Http::response(str_ends_with($request->url(), '/models') ? ['data' => [['id' => 'reader-one']]] : ['choices' => [['message' => ['content' => $answer]]]]);
        });
        config(['ai.providers.groq.key' => 'test-only-not-a-key']);
        $this->login('kemis.lead');
        foreach ([['action' => 'save', 'code' => 'groq', 'model' => 'reader-one'], ['action' => 'test', 'code' => 'groq'], ['action' => 'use', 'code' => 'groq']] as $d) {
            $this->from('/configuration/ai')->post('/configuration/ai', $d)->assertSessionHasNoErrors();
        }
        $answer = json_encode($rows);
        $this->login('cpk.head');
        $out = $this->postJson('/staff/bulk/scan', ['school' => $this->id('NS-KRU-001'), 'photo' => UploadedFile::fake()->image('list.jpg', 900, 700)])->assertOk()->json('rows');
        $this->assertSame(['Ladi', '1984-11-05', []], [$out[0]['first_name'], $out[0]['birth'], $out[0]['unsure']]);
        $this->assertSame(['41/11/1984', ['birth']], [$out[1]['birth'], $out[1]['unsure']]);
    }

    public function test_a_teacher_completes_the_record_and_the_school_checks_it(): void
    {
        $p = $this->add('Testrecord');
        $this->signedIn($p);
        $save = fn (string $step, array $d) => $this->from('/my-profile')->post('/my-profile', ['step' => $step] + $d);
        // Personal details, with a photo. Names, gender and birth date are not the person's to change.
        $save('personal', ['phone' => '08031234567', 'address' => '4 Test Street, Lafia', 'state' => 'Benue', 'lga' => 'Lafia', 'religion' => 'religion-islam'])->assertSessionHasErrors('record');
        $save('personal', ['phone' => 'call me', 'religion' => 'religion-islam'])->assertSessionHasErrors('phone');
        $save('personal', ['phone' => '08031234567', 'address' => '4 Test Street, Lafia', 'state' => 'Nasarawa', 'lga' => 'Lafia', 'religion' => 'religion-islam', 'surname' => 'Changed', 'birth' => '1970-01-01', 'photo' => UploadedFile::fake()->image('me.jpg', 1600, 2000)])->assertSessionHasNoErrors();
        $now = $this->person('Testrecord');
        $this->assertSame(['1984-11-05', '08031234567', 'Lafia, Nasarawa'], [$now->birth, $now->phone, $now->origin]);
        $photo = $this->get("/staff/$p->id/photo")->assertOk();
        $this->assertSame('image/jpeg', $photo->headers->get('Content-Type'));
        // Qualifications. The answer decides what else is asked.
        $higher = $this->cat('staff_qualification-higher-degree-with-teaching-qualification');
        $save('qualifications', [])->assertSessionHasErrors('highest');
        $save('qualifications', ['highest' => $this->cat('employer-subeb')])->assertSessionHasErrors('record');
        $save('qualifications', ['highest' => $higher, 'higher_type' => $this->cat('higher_degree-masters'), 'teaching' => [$this->cat('teaching_qualification-pgde'), $this->cat('teaching_qualification-nce')], 'specialization' => $this->cat('specialization-mathematics')])->assertSessionHasNoErrors();
        $this->assertSame(['NCE', 'PGDE'], StaffRecord::load($p->id)->teaching->pluck('name')->sort()->values()->all());
        // NCE as the highest is the teaching qualification as well, and has no higher degree.
        $save('qualifications', ['highest' => $this->cat('staff_qualification-nce'), 'higher_type' => $this->cat('higher_degree-masters'), 'specialization' => $this->cat('specialization-mathematics')])->assertSessionHasNoErrors();
        $r = StaffRecord::load($p->id);
        $this->assertSame([['NCE'], null], [$r->teaching->pluck('name')->all(), $r->d->higher_type]);
        // Employment.
        $paid = ['employer' => $this->cat('employer-subeb'), 'official' => 'TST/001', 'first_place' => 'Test Primary School', 'grade' => $this->cat('grade_level-gl-08'), 'rank' => $this->cat('staff_rank-education-officer-ii')];
        $save('appointment', $paid + ['first_appointed' => '2010-02-01', 'confirmed_on' => '2009-02-01'])->assertSessionHasErrors('record');
        $save('appointment', $paid + ['first_appointed' => '1980-02-01'])->assertSessionHasErrors('record');
        $save('appointment', $paid + ['first_appointed' => today()->addDay()->toDateString()])->assertSessionHasErrors('first_appointed');
        $save('appointment', $paid + ['first_appointed' => '2010-02-01', 'confirmed_on' => '2012-02-01', 'promoted_on' => '2020-01-01'])->assertSessionHasNoErrors();
        $this->assertSame('2010-02-01', DB::table('appointments')->where(['person_id' => $p->id, 'current' => 1])->value('appointed'));
        // Work in school. Nobody makes themselves head teacher.
        $save('work', ['designation' => $this->cat(StaffLists::HEAD)])->assertSessionHasErrors('record');
        $this->assertSame(0, DB::table('staff_choices as c')->join('catalog as k', 'k.id', 'c.choice')->where(['c.person_id' => $p->id, 'k.type' => 'subject'])->count());
        $save('work', ['designation' => $this->cat('designation-class-teacher'), 'subjects' => [$this->cat('subject-mathematics')]])->assertSessionHasNoErrors();
        $this->assertSame(100, (int) DB::table('staff_details')->where('person_id', $p->id)->value('complete'));
        $this->assertSame(1, DB::table('appointments')->where('person_id', $p->id)->count(), 'Filling in the first designation is not a new appointment.');
        $save('check', [])->assertSessionHasErrors('step');
        $this->get('/my-profile')->assertOk()->assertSee('100%');
        // The school compares and closes it; the person can then no longer change those parts.
        $this->login('cpk.head');
        $this->get('/staff?record=complete')->assertOk()->assertSee('Testrecord');
        $this->get("/staff/$p->id")->assertOk()->assertSee('Mark as checked')->assertSee('TST/001');
        $this->post("/staff/$p->id", ['step' => 'check'])->assertSessionHasNoErrors();
        $this->signedIn($p);
        $save('appointment', $paid + ['first_appointed' => '2001-02-01'])->assertSessionHasErrors('record');
        $save('work', ['designation' => $this->cat('designation-form-master'), 'subjects' => [$this->cat('subject-mathematics')]])->assertSessionHasNoErrors();
        $this->assertSame('Class Teacher', StaffRecord::load($p->id)->names[StaffRecord::load($p->id)->designation]->name);
        $this->login('cpk.head');
        $this->post("/staff/$p->id", ['step' => 'open'])->assertSessionHasNoErrors();
        // The office may correct a name, and may make somebody head teacher.
        $this->post("/staff/$p->id", ['step' => 'personal', 'first_name' => 'Zubaida', 'surname' => 'Testrecord', 'middle_name' => 'Audu', 'gender' => 'gender-female', 'birth' => '1985-11-05', 'religion' => 'religion-islam'])->assertSessionHasNoErrors();
        $this->assertSame('1985-11-05', $this->person('Testrecord')->birth);
        $this->post("/staff/$p->id", ['step' => 'work', 'work' => $this->cat('work-teaching'), 'designation' => $this->cat(StaffLists::HEAD), 'subjects' => [$this->cat('subject-mathematics')]])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('appointments')->where('person_id', $p->id)->count());
    }

    public function test_a_volunteer_is_not_asked_for_a_file_number_and_counts_as_a_volunteer(): void
    {
        $p = $this->add('Testhelper');
        $this->signedIn($p)->post('/my-profile', ['step' => 'appointment', 'employer' => $this->cat('employer-volunteer'), 'first_appointed' => '2024-01-10', 'first_place' => 'Here'])->assertSessionHasNoErrors();
        $r = StaffRecord::load($p->id);
        $this->assertNotContains('File number', array_keys(StaffRecord::asked($r)['appointment']));
        $this->assertSame($this->cat('category-volunteer'), (int) $r->category);
    }

    public function test_records_stay_private(): void
    {
        $p = $this->add('Testprivate');
        $this->login('khp.head');
        $this->get("/staff/$p->id")->assertForbidden();
        $this->post("/staff/$p->id", ['step' => 'check'])->assertForbidden();
        $this->login('cpk.teacher');
        $this->get("/staff/$p->id")->assertForbidden();
        $this->get("/staff/$p->id/photo")->assertNotFound();
        $this->login('cpk.learner1');
        $this->get('/my-profile')->assertForbidden();
    }

    public function test_logins_are_printed_and_only_headquarters_changes_passwords_until_it_says_otherwise(): void
    {
        $p = $this->add('Testlogin');
        $school = $this->id('NS-KRU-001');
        $secret = LearnerLogin::reveal(DB::table('staff_logins')->where('person_id', $p->id)->value('secret'));
        $this->get('/staff/logins')->assertOk()->assertSee($p->identifier)->assertSee($secret)->assertDontSee('New password');
        $this->assertStringStartsWith('%PDF', $this->get("/staff/logins/cards?school=$school&person=$p->id")->assertOk()->getContent());
        $this->post('/staff/logins', ['action' => 'change', 'person' => $p->id])->assertForbidden();
        $this->post('/staff/logins', ['action' => 'policy', 'open' => 1])->assertForbidden();
        $this->login('hq.admin');
        $this->post('/staff/logins', ['action' => 'policy', 'open' => 1])->assertSessionHasNoErrors();
        $this->login('cpk.head');
        $this->post('/staff/logins', ['action' => 'change', 'person' => $p->id])->assertSessionHasNoErrors();
        $this->assertNotSame($secret, LearnerLogin::reveal(DB::table('staff_logins')->where('person_id', $p->id)->value('secret')));
        // Staff who were there before get a user ID too. Those with an email account keep its password.
        $teacher = User::where('email', 'cpk.teacher'.DemoSeed::DOMAIN)->first();
        $before = $teacher->username;
        $this->assertStringStartsWith('STF/', $before);
        DB::table('users')->where('id', $teacher->id)->update(['username' => null]);
        $this->post('/staff/logins', ['action' => 'make', 'school' => $school])->assertSessionHasNoErrors();
        $after = $teacher->fresh();
        $this->assertSame($teacher->password, $after->password);
        $this->assertSame($before, $after->username);
        $this->assertSame(0, StaffLogin::backfill($school));
        // Staff with a user ID can still be given a role; learners are not listed.
        $page = fn () => $this->get('/access')->assertOk();
        $this->flushSession()->actingAs(User::where('email', 'platform@example.invalid')->firstOrFail());
        $page()->assertSee('value="'.$teacher->id.'"', false)->assertDontSee('value="'.User::where('email', 'cpk.learner1'.DemoSeed::DOMAIN)->value('id').'">', false);
        $this->login('cpk.head');
        // An officer's account is never shown to, or changed by, a school.
        $head = DB::table('people')->where('user_id', User::where('email', 'cpk.head'.DemoSeed::DOMAIN)->value('id'))->value('id');
        $this->post('/staff/logins', ['action' => 'change', 'person' => $head])->assertForbidden();
        $this->get('/staff/logins')->assertOk()->assertSee('Officer, not shown');
    }

    public function test_transfers_keep_the_record_and_the_login(): void
    {
        $p = $this->add('Testmove');
        [$from, $to] = [$this->id('NS-KRU-001'), $this->id('NS-KEF-001')];
        $reason = $this->cat('reason-relocation');
        $hash = DB::table('users')->where('id', $p->user_id)->value('password');
        $this->signedIn($p)->post('/my-profile', ['step' => 'work', 'designation' => $this->cat('designation-class-teacher'), 'subjects' => [$this->cat('subject-mathematics')]])->assertSessionHasNoErrors();
        $this->login('cpk.head');
        $this->get('/staff/transfers')->assertOk()->assertSee('Testmove');
        $this->post('/staff/transfers', ['action' => 'send', 'school' => $from, 'people' => [$p->id], 'to' => $to, 'reason' => $reason])->assertSessionHasNoErrors();
        $move = DB::table('movements')->where(['person_id' => $p->id, 'pending' => 1])->first();
        $this->assertSame('acknowledge', $move->stage);
        $this->assertSame($from, DB::table('postings')->where(['person_id' => $p->id, 'current' => 1])->value('unit_id'));
        $this->post('/staff/transfers', ['action' => 'accept', 'school' => $from, 'moves' => [$move->id]])->assertSessionHasErrors('record');
        $this->post('/staff/transfers', ['action' => 'accept', 'school' => $to, 'moves' => [$move->id]])->assertForbidden();
        $this->login('khp.head');
        $this->get('/staff/transfers')->assertOk()->assertSee('Coming to this school');
        $this->post('/staff/transfers', ['action' => 'accept', 'school' => $to, 'moves' => [$move->id]])->assertSessionHasNoErrors();
        $now = $this->person('Testmove');
        $this->assertSame([$p->identifier, $hash], [$now->identifier, DB::table('users')->where('id', $p->user_id)->value('password')]);
        $this->assertSame([$to], DB::table('assignments')->where('user_id', $p->user_id)->whereNull('revoked_at')->pluck('unit_id')->all());
        $this->assertCount(0, StaffRecord::load($p->id)->subjects);
        $this->get("/staff/$p->id")->assertOk()->assertSee('Transfer: Relocation');
        $this->login('cpk.head');
        $this->get("/staff/$p->id")->assertForbidden();
        // Headquarters stands over both schools, so it moves people at once.
        $this->login('hq.admin');
        $this->post('/staff/transfers', ['action' => 'send', 'school' => $to, 'people' => [$p->id], 'to' => $from, 'reason' => $reason])->assertSessionHasNoErrors();
        $this->assertSame($from, DB::table('postings')->where(['person_id' => $p->id, 'current' => 1])->value('unit_id'));
        // With the policy on, headquarters approves first, and a transfer can be taken back.
        \App\Ops::setPolicy(LearnerLogin::headquarters(), 'staff_transfer_approval', 1, false, today()->toDateString());
        $this->login('cpk.head');
        $this->post('/staff/transfers', ['action' => 'send', 'school' => $from, 'people' => [$p->id], 'to' => $to, 'reason' => $reason])->assertSessionHasNoErrors();
        $move = DB::table('movements')->where(['person_id' => $p->id, 'pending' => 1])->first();
        $this->assertSame('approve', $move->stage);
        $this->post('/staff/transfers', ['action' => 'approve', 'moves' => [$move->id]])->assertForbidden();
        $this->login('hq.admin');
        $this->post('/staff/transfers', ['action' => 'approve', 'moves' => [$move->id]])->assertSessionHasNoErrors();
        $this->login('cpk.head');
        $this->post('/staff/transfers', ['action' => 'cancel', 'school' => $from, 'moves' => [$move->id]])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('movements')->where('id', $move->id)->value('pending'));
    }

    public function test_headquarters_keeps_the_lists_staff_choose_from(): void
    {
        $p = $this->add('Testlists');
        $this->login('hq.admin');
        $this->get('/staff-lists')->assertOk()->assertSee('Areas of specialization')->assertSee('Head Teacher');
        $this->post('/staff-lists', ['action' => 'add', 'list' => 'specialization', 'names' => 'Fine Arts, Adult Education'])->assertSessionHasNoErrors();
        $this->post('/staff-lists', ['action' => 'add', 'list' => 'highest', 'names' => 'PGD with teaching', 'higher' => 1, 'qualified' => 1])->assertSessionHasNoErrors();
        $new = DB::table('catalog')->where(['type' => 'staff_qualification', 'name' => 'PGD with teaching'])->first();
        $this->assertSame(['higher', 1, 1], [$new->section, (int) $new->eligible, (int) $new->mandatory]);
        $art = DB::table('catalog')->where(['type' => 'specialization', 'name' => 'Fine Arts'])->value('id');
        $this->signedIn($p)->get('/my-profile')->assertOk()->assertSee('Fine Arts')->assertSee('PGD with teaching');
        $this->post('/my-profile', ['step' => 'qualifications', 'highest' => $this->cat('staff_qualification-nd'), 'specialization' => $art])->assertSessionHasNoErrors();
        // Removed: no longer offered, but still on the record that has it.
        $this->login('hq.admin');
        $this->post('/staff-lists', ['action' => 'remove', 'list' => 'specialization', 'id' => $art])->assertSessionHasNoErrors();
        $this->post('/staff-lists', ['action' => 'remove', 'list' => 'designation', 'id' => $this->cat(StaffLists::HEAD)])->assertSessionHasErrors('record');
        $this->signedIn($p)->get('/my-profile')->assertOk()->assertSee('Fine Arts');
        $q = $this->add('Testother');
        $this->signedIn($q)->get('/my-profile')->assertOk()->assertDontSee('Fine Arts');
    }

    public function test_sample_staff_have_logins_and_records_in_every_state(): void
    {
        $staff = fn () => DB::table('people as p')->leftJoin('users as u', 'u.id', 'p.user_id')->leftJoin('staff_details as d', 'd.person_id', 'p.id')->where('p.kind', 'staff')->where('p.extra', 'like', '%"sample":true%')->whereNull('p.archived_at');
        $this->assertSame(0, $staff()->whereNull('u.username')->count());
        $this->assertGreaterThan(0, $staff()->whereNull('d.updated_at')->count());
        $this->assertGreaterThan(0, $staff()->where('d.complete', '<', 60)->count());
        $this->assertGreaterThan(0, $staff()->where('d.complete', '>', 90)->count());
        $this->assertSame(0, \App\Console\Commands\StaffLogins::sample(), 'A second run changes nothing.');
    }

    public function test_staff_add_their_earlier_schools_and_the_office_confirms_them(): void
    {
        $a = $this->add('Testservice');
        $first = DB::table('postings')->where('person_id', $a->id)->min('starts');
        $entry = ['person' => $a->id, 'do' => 'add', 'place' => 'LEA Primary School Keffi', 'role' => 'Class teacher', 'starts' => '2010-01-04', 'ends' => '2015-07-31', 'reason' => 'Transfer'];
        $this->signedIn($a)->get('/my-profile')->assertOk()->assertSee('Add an earlier school or office');
        $this->post('/staff-service', $entry)->assertSessionHasNoErrors()->assertRedirect('/my-profile#service');
        // Not past the start of the history in the portal, and not ending before it starts.
        $this->post('/staff-service', ['starts' => '2016-01-01', 'ends' => date('Y-m-d', strtotime("$first +1 day"))] + $entry)->assertSessionHasErrors();
        $this->post('/staff-service', ['starts' => '2015-01-01', 'ends' => '2014-01-01'] + $entry)->assertSessionHasErrors();
        $row = DB::table('service_history')->where('person_id', $a->id)->sole();
        $this->assertSame([null, (int) $a->user_id, 'Class teacher'], [$row->confirmed_at, (int) $row->added_by, $row->role]);
        $this->get('/my-profile')->assertSee('LEA Primary School Keffi')->assertSee('Not confirmed yet');
        // Nobody confirms their own; another teacher cannot touch it; the postings stay as they were.
        $this->post('/staff-service', ['person' => $a->id, 'do' => 'confirm', 'entry' => $row->id])->assertForbidden();
        $this->login('cpk.teacher')->post('/staff-service', $entry)->assertForbidden();
        $this->assertSame(1, DB::table('postings')->where('person_id', $a->id)->count());
        // The school confirms it; then the person can no longer take it back, the school can.
        $this->login('cpk.head')->get("/staff/$a->id")->assertOk()->assertSee('LEA Primary School Keffi')->assertSee('Confirm');
        $this->post('/staff-service', ['person' => $a->id, 'do' => 'confirm', 'entry' => $row->id])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('service_history')->find($row->id)->confirmed_at);
        $this->signedIn($a)->post('/staff-service', ['person' => $a->id, 'do' => 'remove', 'entry' => $row->id])->assertForbidden();
        $this->login('cpk.head')->post('/staff-service', ['person' => $a->id, 'do' => 'remove', 'entry' => $row->id])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('service_history')->where('person_id', $a->id)->count());
        // What the school adds is confirmed at once.
        $this->post('/staff-service', $entry)->assertSessionHasNoErrors()->assertRedirect("/staff/$a->id#service");
        $this->assertNotNull(DB::table('service_history')->where('person_id', $a->id)->value('confirmed_at'));
        // A change by the person waits for the school again; a change by the school counts at once.
        $id = DB::table('service_history')->where('person_id', $a->id)->value('id');
        $this->signedIn($a)->get('/my-profile')->assertSee('data-sv-edit', false)->assertSee('sv-dialog', false);
        $this->post('/staff-service', ['do' => 'edit', 'entry' => $id, 'role' => 'Head teacher'] + $entry)->assertSessionHasNoErrors()->assertRedirect('/my-profile#service');
        $x = DB::table('service_history')->find($id);
        $this->assertSame(['Head teacher', null], [$x->role, $x->confirmed_at]);
        $this->post('/staff-service', ['do' => 'edit', 'entry' => $id, 'ends' => date('Y-m-d', strtotime("$first +1 day"))] + $entry)->assertSessionHasErrors();
        $this->login('cpk.head')->post('/staff-service', ['do' => 'edit', 'entry' => $id, 'place' => 'LEA Primary School Keffi Town'] + $entry)->assertSessionHasNoErrors();
        $x = DB::table('service_history')->find($id);
        $this->assertSame('LEA Primary School Keffi Town', $x->place);
        $this->assertNotNull($x->confirmed_at);
    }
}
