<?php

namespace App\Seeding;

use App\AcademicCalendar;
use App\Attempts;
use App\Cbt;
use App\Console\Commands\DemoSeed;
use App\Content;
use App\ContentPages;
use App\Education;
use App\Http\EducationAdmin;
use App\Learn;
use App\LearningItems;
use App\MarkBatches;
use App\Marks;
use App\MarksExcel;
use App\MarksScan;
use App\Models\User;
use App\PrivateFiles;
use App\Questions;
use App\Registry;
use App\Results;
use App\Standards;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sample marks and e-learning records, made through the same services the pages use. Called by nsubeb:demo-seed. Every
 * step looks first, so a second run changes nothing. It works in whatever session headquarters has made current.
 */
class LearningSeed
{
    // login => [first, middle, surname, gender, unit]: staff who write central content. They are ordinary teachers.
    const DEVELOPERS = ['dev.maths' => ['Bitrus', 'Danladi', 'Maku', 'gender-male', 'NS-LAF-002'], 'dev.english' => ['Salamatu', 'Idris', 'Obande', 'gender-female', 'NS-KEF-002']];

    const JSS = 'NS-KRU-003';

    // Ten learners of JSS 1A; the first two can sign in. [login, first, surname, gender, religion, Nigerian language]
    const LEARNERS = [['gjk.learner1', 'Hauwa', 'Yusuf', 'gender-female', 'religion-islam', 'subject-hausa'], ['gjk.learner2', 'Emeka', 'Okafor', 'gender-male', 'religion-christianity', 'subject-igbo'], [null, 'Asabe', 'Danladi', 'gender-female', 'religion-christianity', 'subject-hausa'],
        [null, 'Sani', 'Garba', 'gender-male', 'religion-islam', 'subject-hausa'], [null, 'Adaeze', 'Eze', 'gender-female', 'religion-christianity', 'subject-igbo'], [null, 'Segun', 'Adebayo', 'gender-male', 'religion-christianity', 'subject-yoruba'], [null, 'Rakiya', 'Bello', 'gender-female', 'religion-islam', 'subject-hausa'],
        [null, 'Daniel', 'Agbo', 'gender-male', 'religion-christianity', 'subject-hausa'], [null, 'Folake', 'Ogunleye', 'gender-female', 'religion-christianity', 'subject-yoruba'], [null, 'Ibrahim', 'Zakari', 'gender-male', 'religion-islam', 'subject-hausa']];

    protected object $session;

    protected object $term;

    protected int $p4;

    protected int $jss;

    public function __construct(protected User $hq, protected \Closure $as) {}

    public static function logins(): array
    {
        return array_merge(array_keys(self::DEVELOPERS), array_values(array_filter(array_column(self::LEARNERS, 0))));
    }

    public function run(): void
    {
        $this->session = AcademicCalendar::current('session');
        $term = AcademicCalendar::current('term');
        $this->term = $term && $term->parent_id === $this->session->id ? $term : DB::table('catalog')->where(['type' => 'term', 'parent_id' => $this->session->id])->orderBy('position')->first();
        $this->p4 = (int) DB::table('class_groups')->where(['unit_id' => $this->unit('NS-KRU-001'), 'session' => $this->session->id, 'name' => 'Primary 4A'])->value('id');
        $this->levelSubjects('NS-KRU-001', 'level-primary-4', false);
        $this->developers();
        $this->jss = $this->jssClass();
        if (AcademicCalendar::status($this->term) !== 'closed' && AcademicCalendar::status($this->session) !== 'closed') {
            $this->marks();
            $open = true;
        }
        $this->content();
        $this->practice();
        if ($open ?? false) {
            $this->assessed();
            $this->teaching();
        }
        $this->activity();
    }

    protected function unit(string $code): int
    {
        return (int) DB::table('units')->where('code', $code)->value('id');
    }

    protected function ref(string $code): int
    {
        return (int) DB::table('catalog')->where('code', $code)->value('id');
    }

    protected function user(string $login): User
    {
        return User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail();
    }

    protected function as(string|User $who): void
    {
        ($this->as)(is_string($who) ? $this->user($who) : $who);
    }

    /** A request the way the page sends it. Validation, access checks and audit all run. */
    protected function request(array $data, array $files = []): Request
    {
        $r = Request::create('/', 'POST', $data, [], $files);
        $r->setUserResolver(fn () => auth()->user());
        app()->instance('request', $r);

        return $r;
    }

    /** Subjects of a class level from the published curriculum: every choice option for JSS, the first one for Primary. */
    private function levelSubjects(string $school, string $level, bool $all): array
    {
        $body = json_decode(Standards::published('curriculum', 'nerdc-2025')->body, true);
        $out = [];
        foreach ($body['levels'][$level]['items'] as $item) {
            if ($item['status'] === 'optional') {
                continue;
            }
            $codes = [$item['code']];
            if ($item['status'] === 'choice') {
                $codes = json_decode(DB::table('catalog')->where(['type' => 'subject_choice', 'code' => $item['code']])->value('choices'), true)['subjects'];
                $codes = $all && $item['code'] !== 'choice-trade' ? $codes : [$codes[0]];
            }
            foreach ($codes as $code) {
                $out[] = $subject = $this->ref($code);
                DB::table('level_subjects')->insertOrIgnore(['unit_id' => $this->unit($school), 'level' => $this->ref($level), 'subject' => $subject, 'active' => 1]);
            }
        }

        return $out;
    }

    private function account(string $login, string $name, int $person): User
    {
        $user = User::where('email', $login.DemoSeed::DOMAIN)->first();
        if (! $user) {
            $user = User::find(DB::table('people')->where('id', $person)->value('user_id')) ?? new User;
            $user->exists || $user->forceFill(['password' => Str::random(64)]);
            $user->forceFill(['name' => $name, 'email' => $login.DemoSeed::DOMAIN, 'active' => true])->save();
        }
        DB::table('people')->where('id', $person)->update(['user_id' => $user->id, 'extra' => json_encode(['sample' => true] + (json_decode(DB::table('people')->where('id', $person)->value('extra') ?? '{}', true) ?: []))]);

        return $user;
    }

    private function developers(): void
    {
        foreach (self::DEVELOPERS as $login => [$first, $middle, $surname, $gender, $unit]) {
            $official = 'NS-'.strtoupper(str_replace('.', '-', $login));
            $id = DB::table('people')->where('official', $official)->value('id');
            if (! $id) {
                $this->as($this->hq);
                $id = app(Education::class)->register('staff', $this->unit($unit), ['first_name' => $first, 'middle_name' => $middle, 'surname' => $surname, 'gender' => $gender, 'birth' => '1986-02-12', 'starts' => '2025-09-01', 'appointed' => '2025-08-01',
                    'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => 'category-permanent-teaching', 'employment' => 'employment-active', 'work' => 'work-teaching', 'designation' => 'designation-class-teacher', 'official' => $official]);
            }
            $user = $this->account($login, "$first $middle $surname", $id);
            $key = ['user_id' => $user->id, 'role_id' => DB::table('roles')->where('code', 'teacher')->value('id'), 'unit_id' => $this->unit($unit)];
            if (! DB::table('assignments')->where($key)->whereNull('revoked_at')->exists()) {
                DB::table('assignments')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
                Registry::audit('access.grant', $key + ['sample' => true]);
            }
        }
    }

    /** JSS 1A with ten learners, its subjects, the teacher and what each learner chose. */
    private function jssClass(): int
    {
        $unit = $this->unit(self::JSS);
        $level = DB::table('catalog')->where('code', 'level-junior-secondary-1')->first();
        $subjects = $this->levelSubjects(self::JSS, $level->code, true);
        $arm = ['unit_id' => $unit, 'level' => $level->id, 'arm' => 'A'];
        DB::table('school_arms')->insertOrIgnore($arm + ['created_at' => now(), 'updated_at' => now()]);
        $this->as($this->hq);
        $class = \App\ClassArms::group($unit, $level, DB::table('school_arms')->where($arm)->first(), (int) $this->session->id, true);
        $starts = $this->session->starts;
        foreach (self::LEARNERS as $i => [$login, $first, $surname, $gender, $religion, $language]) {
            $admission = self::JSS.'-J'.($i + 1);
            $id = DB::table('enrolments')->where(['unit_id' => $unit, 'admission' => $admission])->value('person_id');
            if (! $id) {
                $this->as($this->hq);
                $id = app(Education::class)->register('learner', $unit, ['first_name' => $first, 'surname' => $surname, 'gender' => $gender, 'religion' => $religion, 'birth' => sprintf('2014-%02d-%02d', $i + 1, 2 * $i + 3), 'starts' => $starts, 'admission' => $admission,
                    'enrolment' => 'enrolment-enrolled', 'class_id' => $class->id]);
                $login ? $this->account($login, "$first $surname", $id) : DB::table('people')->where('id', $id)->update(['extra' => json_encode(['sample' => true] + (json_decode(DB::table('people')->where('id', $id)->value('extra') ?? '{}', true) ?: []))]);
            }
            DB::table('learner_options')->insertOrIgnore(['person_id' => $id, 'session' => $this->session->id, 'choice' => 'choice-nigerian-language', 'subject' => $this->ref($language), 'officer' => $this->hq->id, 'created_at' => now()]);
        }
        $teacher = DB::table('people')->where('official', 'NS-GJK-TEACHER')->value('id');
        foreach ([null, $this->ref('subject-english'), $this->ref('subject-mathematics')] as $subject) {
            if (! DB::table('teaching')->where(['class_id' => $class->id, 'subject' => $subject])->whereNull('ended')->exists() && ($subject === null || in_array($subject, $subjects, true))) {
                $this->as($this->hq);
                app(EducationAdmin::class)->save(Request::create('/', 'POST', ['action' => 'teaching', 'class_id' => $class->id] + ($subject ? ['subject' => DB::table('catalog')->where('id', $subject)->value('code')] : [])), 'staff', $teacher);
            }
        }

        return (int) $class->id;
    }

    /** Primary 4A: Mathematics partly typed, English by one Excel file, and a paper mark sheet to look at. */
    private function marks(): void
    {
        $sheet = DB::table('result_sheets')->where(['class_id' => $this->p4, 'term_id' => $this->term->id])->first();
        if ($sheet && DB::table('scores')->where('sheet_id', $sheet->id)->exists()) {
            return;
        }
        $this->as('cpk.teacher');
        $class = DB::table('class_groups')->find($this->p4);
        $sheet ??= app(Results::class)->sheet($this->p4, $this->term->id, true);
        $people = Marks::roster($class, $this->term)->values();
        $maths = $this->ref('subject-mathematics');
        $english = $this->ref('subject-english');
        $typed = [];
        foreach ($people->take(8) as $i => $p) {
            $typed[$p->id] = ['ca1' => (string) [15, 12.5, 18, 9, 'A', 16, 14, 11][$i], 'ca2' => (string) [14, 13, 17.5, 10, 12, 15, 'X', 9][$i]] + ($i < 4 ? ['exam' => (string) [48, 39.5, 55, 28][$i]] : []);
        }
        Marks::write($class, $sheet, $maths, $typed, 'manual');
        $data = ['class' => $this->p4, 'term' => $this->term->id, 'subject' => $english];
        $file = app(MarksExcel::class)->template($this->request($data))->getFile()->getPathname();
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($file);
        foreach ($people as $i => $p) {
            $book->getSheetByName('Scores')->setCellValue('C'.(7 + $i), [17, 14, 12, 8.5, 19, 15, 'A', 13, 16, 11, 10, 18][$i % 12])->setCellValue('D'.(7 + $i), [16, 15, 11, 9, 18, 14, 12, 13.5, 15, 10, 12, 17][$i % 12]);
        }
        $filled = tempnam(sys_get_temp_dir(), 'dsm').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($filled);
        $before = (int) DB::table('mark_batches')->max('id');
        app(MarksExcel::class)->upload($this->request($data, ['file' => new UploadedFile($filled, 'English Studies marks.xlsx', null, null, true)]));
        $batch = (int) DB::table('mark_batches')->where('id', '>', $before)->value('id');
        app(MarkBatches::class)->save($this->request(['action' => 'confirm']), $batch);
        if (app()->environment('local')) {
            $subject = DB::table('catalog')->find($maths);
            file_put_contents(base_path('docs/samples/mark-sheet-primary-4-mathematics.pdf'), app(MarksScan::class)->pdf($class, $this->term, $subject, $sheet, Results::scheme($sheet)));
        }
    }

    // ---- Central content --------------------------------------------------------------------------------------

    /** Topics, questions and lessons of Primary 4 and JSS 1: written by the developers, published by hq.officer2. */
    private function content(): void
    {
        $pages = app(ContentPages::class);
        $starts = DB::table('catalog')->where('code', '2025-2026')->value('starts') ?? $this->session->starts;
        foreach (['dev.maths' => 'subject-mathematics', 'dev.english' => 'subject-english'] as $login => $subject) {
            $person = DB::table('people')->where('user_id', $this->user($login)->id)->value('id');
            $levels = array_map(fn ($f) => $this->ref($f[0]), array_filter(SampleContent::FILES, fn ($f) => $f[2] === $login));
            $levels = array_values(array_diff($levels, DB::table('subject_developers')->where(['person_id' => $person, 'subject' => $this->ref($subject)])->pluck('level')->all()));
            if ($levels) {
                $this->as($this->hq);
                $pages->developers($this->request(['action' => 'assign', 'person' => $person, 'subject' => $this->ref($subject), 'levels' => $levels, 'starts' => $starts]));
            }
        }
        foreach (SampleContent::FILES as [$level, $subject, $login]) {
            $days = SampleContent::read($level, $subject);
            $key = ['level' => $this->ref($level), 'subject' => $this->ref($subject), 'term' => 1];
            $this->as($login);
            $items = fn () => Content::items($key['level'], $key['subject'], 1)->keyBy(fn ($i) => "$i->week.$i->day");
            if ($items()->count() < count($days)) {
                $lines = array_map(fn ($d) => "{$d['week']} | {$d['day']} | {$d['topic']} | {$d['subtopic']} | ".str_replace("\n", ';', $d['objectives']), $days);
                $pages->scheme($this->request($key + ['action' => 'paste', 'lines' => implode("\n", $lines)]));
            }
            $items = $items();
            $new = ['question' => [], 'lesson' => []];
            foreach ($days as $d) {
                $item = $items["{$d['week']}.{$d['day']}"];
                $place = ['curriculum' => $item->curriculum, 'level' => $key['level'], 'subject' => $key['subject'], 'term' => 1, 'week' => $d['week'], 'day' => $d['day'], 'topic' => $d['topic'], 'item_id' => $item->id];
                foreach ($d['questions'] as $q) {
                    $id = $this->question($q, $place);
                    $id && $new['question'][] = $id;
                }
                if ($d['week'] <= 2) {
                    $new['lesson'][] = $this->item('lesson', $d, $place);
                }
                if ($d['week'] === 1) {
                    $this->item('video', $d, $place);
                }
            }
            $this->publish('question', $new['question'], $login);
            $this->publish('lesson', array_filter($new['lesson']), $login);
        }
    }

    private function question(array $q, array $place): ?int
    {
        [$row, $bad] = Questions::build($q);
        if ($bad) {
            throw new \RuntimeException($q['body'].' '.implode(' ', $bad));
        }
        if (DB::table('questions')->where(['scope' => 'central', 'item_id' => $place['item_id'], 'body' => $row['body'], 'explanation' => $row['explanation']])->exists()) {
            return null;
        }
        if ($q['picture']) {
            $file = Diagram::draw($q['picture'][0]);
            $q['image'] = PrivateFiles::image(new UploadedFile($file, 'diagram.png', null, null, true), 'question', Content::hq(), 'diagram.png', $q['picture'][1], 1200);
            [$row] = Questions::build($q);
        }
        $row['hash'] = Questions::hash($row, $place['subject']);

        return Questions::store(null, $row + $place, 'central', Content::hq());
    }

    /** A lesson, or a video that still waits for its file: no address is ever made up. */
    private function item(string $kind, array $d, array $place): ?int
    {
        if (DB::table('learning_items')->where(['kind' => $kind, 'item_id' => $place['item_id']])->exists()) {
            return null;
        }
        app(LearningItems::class)->save($this->request(['pair' => "{$place['level']}-{$place['subject']}", 'term' => 1, 'item_id' => $place['item_id'], 'title' => $d['subtopic'], 'objectives' => $d['objectives'], 'body' => $kind === 'lesson' ? $d['body'] : '']), $kind);

        return (int) DB::table('learning_items')->where(['kind' => $kind, 'item_id' => $place['item_id']])->value('id');
    }

    /** The writer sends the items for review and another officer publishes them. */
    private function publish(string $kind, array $ids, string $writer): void
    {
        foreach ([$writer => 'submit', 'hq.officer2' => 'publish'] as $who => $step) {
            $ids && $this->as($who);
            foreach ($ids as $id) {
                Content::move($kind, $id, $step);
            }
        }
    }

    private function newTest(array $data, array $questions, ?int $draw = null): int
    {
        $was = (int) DB::table('cbt_tests')->max('id');
        app(Cbt::class)->save($this->request($data));
        $id = (int) DB::table('cbt_tests')->where('id', '>', $was)->max('id');
        app(Cbt::class)->choose($this->request(['questions' => $questions, 'pick' => $draw ? 'random' : 'fixed', 'draw' => $draw]), $id);

        return $id;
    }

    /** Two practice tests for each class and subject, in First Term of the current session. */
    private function practice(): void
    {
        $first = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $this->session->id, 'position' => 1])->first();
        foreach (SampleContent::FILES as [$level, $subject, $login]) {
            $at = ['level' => $this->ref($level), 'subject' => $this->ref($subject)];
            $name = DB::table('catalog')->where('id', $at['subject'])->value('name');
            $bank = fn (array $weeks) => DB::table('questions')->where($at + ['scope' => 'central', 'state' => 'published', 'term' => 1])->whereIn('week', $weeks)->orderBy('week')->orderBy('day')->orderBy('id')->pluck('id')->all();
            foreach ([["$name: weeks 1 and 2", [1, 2], 12, null, null, 'Take your time. You can try again as often as you like.'], ["$name: quick practice", [1, 2, 3, 4], null, 10, 15, 'Ten questions, new ones each time, in 15 minutes.']] as [$title, $weeks, $take, $draw, $minutes, $words]) {
                if (DB::table('cbt_tests')->where($at + ['scope' => 'central', 'kind' => 'practice', 'session' => $this->session->id, 'title' => $title])->exists()) {
                    continue;
                }
                $this->as($login);
                $id = $this->newTest(['scope' => 'central', 'kind' => 'practice', 'pair' => "{$at['level']}-{$at['subject']}", 'term_id' => $first->id, 'title' => $title, 'instructions' => $words, 'minutes' => $minutes, 'attempts' => 0, 'pass_mark' => 50,
                    'shuffle_questions' => $draw ? 1 : 0, 'shuffle_options' => 1, 'topic' => null], $take ? array_merge(...array_map(fn ($w) => array_slice($bank([$w]), 0, intdiv($take, count($weeks))), $weeks)) : $bank($weeks), $draw);
                $this->publish('test', [$id], $login);
            }
        }
    }

    // ---- Assessed tests ---------------------------------------------------------------------------------------

    /** The result column for a test: the assignment column if the format has one, or the continuous assessment given. */
    private function column(int $level, string $school, int $ca): ?string
    {
        $all = array_keys(array_filter(Cbt::components($this->ref($level === 4 ? 'level-primary-4' : 'level-junior-secondary-1'), $this->term, $this->unit($school)), fn ($c) => ! preg_match('/exam/i', $c[0])));
        foreach ($level === 4 ? $all : [] as $code) {
            if (str_contains($code, 'assign')) {
                return $code;
            }
        }

        return $all[min($ca, count($all)) - 1] ?? null;
    }

    private function assessed(): void
    {
        $service = app(Cbt::class);
        $pool = fn (string $level, string $subject, int $week, int $n) => DB::table('questions')->where(['scope' => 'central', 'state' => 'published', 'level' => $this->ref($level), 'subject' => $this->ref($subject)])->where('week', '<=', $week)->orderByDesc('week')->orderBy('day')->orderBy('id')->limit($n)->pluck('id')->all();
        $made = fn (string $title) => DB::table('cbt_tests')->where(['session' => $this->session->id, 'title' => $title])->exists();

        // A teacher's assignment for Primary 4A, left open so that it can be taken.
        $title = 'Mathematics assignment: whole numbers';
        if (! $made($title) && $column = $this->column(4, 'NS-KRU-001', 2)) {
            $this->as('cpk.teacher');
            $id = $this->newTest(['scope' => 'school', 'unit' => $this->unit('NS-KRU-001'), 'pair' => $this->ref('level-primary-4').'-'.$this->ref('subject-mathematics'), 'term_id' => $this->term->id, 'title' => $title, 'instructions' => 'Do this at home. You have two attempts and the better one counts.', 'mode' => 'assignment',
                'opens_at' => now()->subHour()->format('Y-m-d H:i'), 'closes_at' => now()->addDays(30)->format('Y-m-d H:i'), 'attempts' => 2, 'scoring' => 'best', 'pass_mark' => 50, 'show_score' => 'now', 'component' => $column, 'classes' => [$this->p4], 'shuffle_options' => 1], $pool('level-primary-4', 'subject-mathematics', 2, 10));
            $service->act($this->request(['action' => 'open']), $id);
            foreach (['cpk.learner2' => 70, 'cpk.learner3' => 50] as $login => $level) {
                $this->sit($this->user($login), $id, $level);
            }
        }

        // SUBEB's test for JSS 1 in the whole state: eight of ten learners sat it, and the teacher moved the scores.
        $title = 'English Studies test: words and sentences';
        if (! $made($title) && $column = $this->column(7, self::JSS, 1)) {
            $this->as('dev.english');
            $id = $this->newTest(['scope' => 'central', 'kind' => 'assessed', 'pair' => $this->ref('level-junior-secondary-1').'-'.$this->ref('subject-english'), 'term_id' => $this->term->id, 'title' => $title, 'instructions' => 'Answer all questions. Read each one twice.', 'mode' => 'exam',
                'opens_at' => now()->subMinutes(5)->format('Y-m-d H:i'), 'closes_at' => now()->addHours(2)->format('Y-m-d H:i'), 'minutes' => 30, 'attempts' => 1, 'pass_mark' => 50, 'show_score' => 'now', 'component' => $column, 'shuffle_questions' => 1, 'shuffle_options' => 1], $pool('level-junior-secondary-1', 'subject-english', 4, 20));
            $this->publish('test', [$id], 'dev.english');
            $people = DB::table('enrolments as e')->join('people as p', 'p.id', 'e.person_id')->where('e.admission', 'like', self::JSS.'-J%')->whereNotNull('p.user_id')->orderBy('p.id')->limit(8)->pluck('p.user_id');
            foreach ($people as $i => $user) {
                $this->sit(User::findOrFail($user), $id, [85, 70, 60, 45, 90, 55, 35, 75][$i]);
            }
            $this->as('hq.officer2');
            $service->act($this->request(['action' => 'close']), $id);
            $this->as('gjk.teacher');
            $service->transfer($this->request([]), $id, $this->jss);
        }
    }

    /** One attempt through the learner's own pages. The share of right answers follows the number given. */
    private function sit(User $user, int $test, int $level): void
    {
        $this->as($user);
        $service = app(Attempts::class);
        $this->request([]);
        $service->start($test);
        $a = DB::table('cbt_attempts')->where('test_id', $test)->where('person_id', DB::table('people')->where('user_id', $user->id)->value('id'))->orderByDesc('id')->first();
        $questions = json_decode(DB::table('cbt_tests')->where('id', $test)->value('questions'), true);
        $answers = [];
        foreach (DB::table('cbt_answers')->where('attempt_id', $a->id)->orderBy('position')->get() as $x) {
            $q = $questions[$x->item];
            $right = crc32("$user->name/{$q['body']}") % 100 < $level;
            $answers[$x->position] = match ($q['type']) {
                'short' => $right ? $q['answers'][0] : 'not sure',
                'numeric' => (string) ($right ? $q['answers']['value'] : $q['answers']['value'] + 3),
                'multiple' => $right ? $q['answers'] : [array_values(array_diff(array_keys($q['options']), $q['answers']))[0]],
                default => $right ? $q['answers'][0] : array_values(array_diff(array_keys($q['options']), $q['answers']))[0],
            };
        }
        $service->submit($this->request(['answer' => $answers]), $a->id);
    }

    // ---- Teachers and learners --------------------------------------------------------------------------------

    /** The first topic in Primary 4A: the teacher's own note and the record that it was taught, with a PDF. */
    private function teaching(): void
    {
        $item = Content::items($this->ref('level-primary-4'), $this->ref('subject-mathematics'), 1)->first();
        $root = DB::table('learning_items')->where(['item_id' => $item->id, 'kind' => 'lesson', 'state' => 'published'])->value('root_id');
        $service = app(LearningItems::class);
        if (! DB::table('item_supplements')->where(['root_id' => $root, 'class_id' => $this->p4])->exists()) {
            $this->as('cpk.teacher');
            $service->act($this->request(['action' => 'supplement', 'body' => '<p>Bring ten bottle tops tomorrow. We will tie them in tens and count to one thousand together.</p>', 'reason' => 'Counting real things helps my class.']), $this->p4, $item->id);
        }
        $day = Carbon::parse($this->term->starts);
        $day = $day->isFuture() ? null : $day->toDateString();
        if ($day && ! DB::table('diary_entries')->where(['class_id' => $this->p4, 'scheme_item_id' => $item->id])->exists()) {
            $this->as('cpk.teacher');
            $file = tempnam(sys_get_temp_dir(), 'evd').'.pdf';
            file_put_contents($file, \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<h1>Sample class work</h1><p>Primary 4A, Mathematics: '.e($item->subtopic).'</p><p>Learners counted bottle tops in hundreds and wrote 1,000 to 5,000 in their books. This page is sample data.</p>')->output());
            $service->act($this->request(['action' => 'taught', 'day' => $day, 'period' => 'Period 2', 'delivery' => 'delivery_status-delivered'], ['evidence' => new UploadedFile($file, 'Class work.pdf', null, null, true)]), $this->p4, $item->id);
        }
    }

    /** cpk.learner1 learned on each of the last six days; today is free, so the first activity makes a seven-day streak. */
    private function activity(): void
    {
        $one = DB::table('people')->where('user_id', $this->user('cpk.learner1')->id)->value('id');
        if (DB::table('learning_activity')->where('person_id', $one)->exists()) {
            return;
        }
        $maths = $this->ref('subject-mathematics');
        $lessons = DB::table('learning_items')->where(['kind' => 'lesson', 'state' => 'published', 'level' => $this->ref('level-primary-4'), 'subject' => $maths])->orderBy('week')->orderBy('day')->limit(6)->pluck('root_id');
        $test = fn (string $level) => DB::table('cbt_tests')->where(['kind' => 'practice', 'state' => 'published', 'session' => $this->session->id, 'level' => $this->ref($level), 'subject' => $maths])->orderBy('id')->value('id');
        $now = now();
        try {
            foreach ($lessons as $i => $root) {
                Carbon::setTestNow($now->copy()->subDays(6 - $i));
                $this->as('cpk.learner1');
                app(Learn::class)->mark($this->request(['action' => 'complete']), 'lesson', $root);
            }
            foreach ([4 => 40, 1 => 75] as $ago => $level) {
                Carbon::setTestNow($now->copy()->subDays($ago));
                $this->sit($this->user('cpk.learner1'), $test('level-primary-4'), $level);
            }
        } finally {
            Carbon::setTestNow();
        }
        $this->sit($this->user('cpk.learner2'), $test('level-primary-4'), 65);
        $this->sit($this->user('gjk.learner1'), $test('level-junior-secondary-1'), 80);
        $this->sit($this->user('gjk.learner2'), $test('level-junior-secondary-1'), 55);
    }

    // ---- One learner to try everything with -------------------------------------------------------------------

    /**
     * Everything needed to try practice, a graded examination and the report sheet as one learner: the subjects of the
     * class, a class teacher and a head, marks in every subject, and examinations in Mathematics and English Studies
     * left open. Called by nsubeb:demo-learner.
     */
    public function learner(object $person): array
    {
        $this->run();
        $class = DB::table('placements as pl')->join('class_groups as c', 'c.id', 'pl.class_id')->where(['pl.person_id' => $person->id, 'pl.current' => 1, 'c.session' => $this->session->id])->select('c.*')->first()
            ?? throw new \RuntimeException('This learner has no class in the current session.');
        $school = DB::table('units')->find($class->unit_id);
        $level = DB::table('catalog')->find($class->level);
        DB::table('level_subjects')->where(['unit_id' => $school->id, 'level' => $level->id, 'active' => 1])->exists() || $this->levelSubjects($school->code, $level->code, true);
        $faith = DB::table('catalog')->where('id', $person->religion)->value('code') === 'religion-islam' ? 'subject-irs' : 'subject-crs';
        foreach (['choice-nigerian-language' => fn ($c) => $c === 'subject-hausa', 'choice-religious-studies' => fn ($c) => $c === $faith] as $choice => $wanted) {
            $codes = json_decode(DB::table('catalog')->where(['type' => 'subject_choice', 'code' => $choice])->value('choices'), true)['subjects'];
            $key = ['person_id' => $person->id, 'session' => $this->session->id, 'choice' => $choice];
            DB::table('learner_options')->where($key)->exists() || DB::table('learner_options')->insert($key + ['subject' => $this->ref(collect($codes)->first($wanted) ?? $codes[0]), 'officer' => $this->hq->id, 'created_at' => now()]);
        }

        [$teacher, $head] = $this->staffOf($class);
        $this->as($teacher);
        $sheet = app(Results::class)->sheet($class->id, $this->term->id, true);
        $parts = collect(Results::scheme($sheet)['components'])->keyBy('code');
        $exam = $parts->firstWhere('type', 'exam')['code'];
        $open = [$this->ref('subject-mathematics'), $this->ref('subject-english')];
        if (! DB::table('scores')->where(['sheet_id' => $sheet->id, 'person_id' => $person->id])->exists()) {
            foreach (\App\LearnerOptions::offered($class, [$person->id])[$person->id] as $subject) {
                // A steady share of each maximum; the two examinations are left for the learner to sit.
                $marks = $parts->reject(fn ($c) => $c['code'] === $exam && in_array($subject, $open, true))->map(fn ($c) => (string) round($c['max'] * (58 + crc32("$person->id-$subject-{$c['code']}") % 36) / 100))->all();
                Marks::write($class, $sheet, $subject, [$person->id => $marks], 'manual');
            }
            $rating = DB::table('catalog')->where(['type' => 'behaviour', 'active' => 1])->pluck('id')->mapWithKeys(fn ($b) => [$b => 3 + crc32("$person->id/$b") % 3])->all();
            $say = fn (string $kind, string $words, array $more = []) => app(Results::class)->save($this->request(['action' => 'behaviour', 'kind' => $kind, 'class' => $class->id, 'term' => $this->term->id, 'comment' => [$person->id => $words]] + $more));
            $say('teacher', "$person->first_name listens well and is eager to learn.", ['rating' => [$person->id => $rating]]);
            $this->as($head);
            $say('head', 'A good result. Keep reading at home.');
        }
        $tests = [];
        foreach ($open as $subject) {
            $title = DB::table('catalog')->where('id', $subject)->value('name').' examination';
            $bank = DB::table('questions')->where(['scope' => 'central', 'state' => 'published', 'level' => $level->id, 'subject' => $subject])->orderBy('week')->orderBy('day')->orderBy('id')->pluck('id')->all();
            $id = DB::table('cbt_tests as t')->join('cbt_targets as g', 'g.test_id', 't.id')->where(['g.class_id' => $class->id, 't.term_id' => $this->term->id, 't.title' => $title])->value('t.id');
            if (! $id && $bank) {
                $this->as($teacher);
                // Every second question, so that the examination covers all four weeks.
                $pick = array_slice(array_values(array_filter($bank, fn ($i) => $i % 2 === 0, ARRAY_FILTER_USE_KEY)), 0, 20);
                $id = $this->newTest(['scope' => 'school', 'unit' => $school->id, 'pair' => "$level->id-$subject", 'term_id' => $this->term->id, 'title' => $title, 'instructions' => 'Answer all the questions. You can go back and change an answer before you hand in.', 'mode' => 'exam', 'opens_at' => now()->subHour()->format('Y-m-d H:i'),
                    'closes_at' => now()->addDays(14)->format('Y-m-d H:i'), 'minutes' => 30, 'attempts' => 2, 'scoring' => 'best', 'pass_mark' => 40, 'show_score' => 'now', 'component' => $exam, 'classes' => [$class->id], 'shuffle_questions' => 1, 'shuffle_options' => 1], $pick);
                app(Cbt::class)->act($this->request(['action' => 'open']), $id);
            }
            $id && $tests[$id] = $title;
        }

        return ['class' => $class, 'sheet' => $sheet->id, 'teacher' => $teacher, 'head' => $head, 'tests' => $tests];
    }

    /** The class teacher and the head of the learner's school. Missing ones are chosen from its sample staff. */
    private function staffOf(object $class): array
    {
        $staff = DB::table('postings as o')->join('people as p', 'p.id', 'o.person_id')->join('users as u', 'u.id', 'p.user_id')->where(['o.unit_id' => $class->unit_id, 'o.current' => 1, 'u.active' => 1])->whereNull('p.archived_at')->where('p.extra', 'like', '%"sample":true%')->orderBy('p.id')->get(['p.id', 'p.user_id']);
        $holds = fn (string $role) => DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->where(['a.unit_id' => $class->unit_id, 'r.code' => $role])->whereNull('a.revoked_at')->pluck('a.user_id')->all();
        $posted = DB::table('teaching')->where('class_id', $class->id)->whereNull('subject')->whereNull('ended')->value('person_id');
        $teacher = $staff->firstWhere('id', $posted) ?? $staff->first(fn ($p) => in_array($p->user_id, $holds('teacher'), true));
        $head = $staff->first(fn ($p) => in_array($p->user_id, $holds('head-teacher'), true)) ?? $staff->first(fn ($p) => $teacher && $p->id !== $teacher->id);
        if (! $teacher || ! $head) {
            throw new \RuntimeException('The school needs two sample members of staff with logins.');
        }
        if (! $posted) {
            $this->as($this->hq);
            app(EducationAdmin::class)->save(Request::create('/', 'POST', ['action' => 'teaching', 'class_id' => $class->id]), 'staff', $teacher->id);
        }
        if (! in_array($head->user_id, $holds('head-teacher'), true)) {
            $key = ['user_id' => $head->user_id, 'role_id' => DB::table('roles')->where('code', 'head-teacher')->value('id'), 'unit_id' => $class->unit_id];
            DB::table('assignments')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
            Registry::audit('access.grant', $key + ['sample' => true]);
        }

        return [User::findOrFail($teacher->user_id), User::findOrFail($head->user_id)];
    }

    /** Exact numbers for docs/SAMPLE_DATA_EXPECTED.md and the tests. */
    public static function counts(): array
    {
        $scores = DB::table('scores as x')->join('result_sheets as s', 's.id', 'x.sheet_id')->join('class_groups as c', 'c.id', 's.class_id')->join('units as u', 'u.id', 'c.unit_id')->where('u.code', 'NS-KRU-001');

        return ['developer_accounts' => User::whereIn('email', array_map(fn ($l) => $l.DemoSeed::DOMAIN, array_keys(self::DEVELOPERS)))->count(),
            'jss1_learners' => DB::table('enrolments')->where('admission', 'like', self::JSS.'-J%')->count(), 'learner_options' => DB::table('learner_options')->count(),
            'scores_typed' => (clone $scores)->where('x.source', 'manual')->count(), 'scores_excel' => (clone $scores)->where('x.source', 'excel')->count(), 'excel_batches' => DB::table('mark_batches')->where('method', 'excel')->count()] + self::learningCounts();
    }

    private static function learningCounts(): array
    {
        $writers = User::whereIn('email', array_map(fn ($l) => $l.DemoSeed::DOMAIN, array_keys(self::DEVELOPERS)))->pluck('id');
        $q = fn () => DB::table('questions')->where(['scope' => 'central', 'state' => 'published'])->whereIn('author', $writers);
        $items = fn (string $kind) => DB::table('learning_items')->where('kind', $kind)->whereIn('author', $writers);
        $out = ['developer_assignments' => DB::table('subject_developers')->whereNull('revoked_at')->count(), 'scheme_days' => DB::table('scheme_items')->whereIn('officer', $writers)->count()];
        foreach (SampleContent::FILES as [$level, $subject]) {
            $at = fn () => $q()->where(['level' => DB::table('catalog')->where('code', $level)->value('id'), 'subject' => DB::table('catalog')->where('code', $subject)->value('id')]);
            $name = str_replace(['level-', 'subject-', 'junior-secondary-', 'primary-'], ['', '', 'jss', 'p'], "$level $subject");
            $out["questions $name"] = $at()->count();
            $out["questions $name with maths"] = $at()->where(fn ($w) => $w->where('body', 'like', '%$%')->orWhere('options', 'like', '%$%'))->count();
            $out["questions $name with a picture"] = $at()->whereNotNull('image')->count();
            $out["questions $name types"] = $at()->distinct()->count('type');
        }

        return $out + ['lessons_published' => $items('lesson')->where('state', 'published')->count(), 'videos_awaiting' => $items('video')->where('video_state', 'awaiting')->whereNull('video_id')->count(),
            'practice_tests' => DB::table('cbt_tests')->where(['kind' => 'practice', 'state' => 'published'])->count(), 'assessed_tests' => DB::table('cbt_tests')->where('kind', 'assessed')->count(),
            'practice_attempts' => DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->where('t.kind', 'practice')->whereNotNull('a.submitted_at')->count(), 'assessed_attempts' => DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->where('t.kind', 'assessed')->whereNotNull('a.submitted_at')->count(),
            'transfers' => DB::table('cbt_transfers')->count(), 'scores_from_tests' => DB::table('scores')->where('source', 'cbt')->count(), 'supplements' => DB::table('item_supplements')->whereNull('removed_at')->count(), 'taught_with_evidence' => DB::table('diary_entries')->whereNotNull('scheme_item_id')->whereNotNull('evidence')->count(),
            'activity_days_learner1' => DB::table('learning_activity')->where('person_id', DB::table('people')->where('user_id', User::where('email', 'cpk.learner1'.DemoSeed::DOMAIN)->value('id'))->value('id'))->distinct()->count('day')];
    }
}
