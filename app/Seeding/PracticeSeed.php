<?php

namespace App\Seeding;

use App\Cbt;
use App\ClassSubjects;
use App\Content;
use App\ContentPages;
use App\Http\EducationAdmin;
use App\Models\User;
use App\PrivateFiles;
use App\Questions;
use App\Registry;
use App\StaffLogin;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Sample CBT practice for every class of NSUBEB's real schools (owner request, 21 December 2026), made through the
 * same services the pages use. Called by nsubeb:demo-practice. Every step looks first, so a second run changes nothing.
 *
 *  - Each real school gets the core subjects of the published curriculum for the classes it has (ClassSubjects::apply).
 *  - Two sample teachers of one real school become subject developers. They write the scheme of work and the
 *    questions of resources/samples/practice, and another officer publishes them (writer and publisher differ).
 *  - Two central practice tests for each class and subject, in First Term of the session the learners' classes are in.
 */
class PracticeSeed
{
    // [level, subject, writer]: the files of resources/samples/practice, plus the earlier e-learning ones of Primary 1 and 4.
    const NEW = [
        ['level-early-childhood-1', 'subject-pre-numeracy', 0], ['level-early-childhood-1', 'subject-pre-literacy', 1],
        ['level-early-childhood-2', 'subject-pre-numeracy', 0], ['level-early-childhood-2', 'subject-pre-literacy', 1],
        ['level-primary-1', 'subject-basic-science', 0], ['level-primary-2', 'subject-basic-science', 0], ['level-primary-3', 'subject-basic-science', 0],
        ['level-primary-4', 'subject-basic-science-technology', 0], ['level-primary-5', 'subject-basic-science-technology', 0], ['level-primary-6', 'subject-basic-science-technology', 0],
        ['level-primary-2', 'subject-mathematics', 0], ['level-primary-3', 'subject-mathematics', 0], ['level-primary-5', 'subject-mathematics', 0], ['level-primary-6', 'subject-mathematics', 0],
        ['level-primary-2', 'subject-english', 1], ['level-primary-3', 'subject-english', 1], ['level-primary-5', 'subject-english', 1], ['level-primary-6', 'subject-english', 1],
    ];

    const EARLIER = [['level-primary-1', 'subject-mathematics', 0], ['level-primary-1', 'subject-english', 1], ['level-primary-4', 'subject-mathematics', 0], ['level-primary-4', 'subject-english', 1]];

    private object $session;

    private object $first;

    /** @var array<int, User> the two writers */
    private array $writers = [];

    private array $made = ['subjects' => 0, 'questions' => 0, 'tests' => 0];

    public function __construct(private User $hq, private User $reviewer, private \Closure $as) {}

    /** The school whose sample staff write the content and whose people sign in to try it. */
    public static function school(): ?object
    {
        return DB::table('units as u')->join('school_profiles as s', 's.unit_id', 'u.id')->where(['u.kind' => 'school', 'u.active' => 1])->where('s.extra', 'like', '%"list"%')
            ->whereExists(fn ($q) => $q->from('class_groups as c')->whereColumn('c.unit_id', 'u.id')->whereIn('c.level', DB::table('catalog')->where('code', 'level-primary-6')->select('id')))
            ->where('u.code', 'like', 'NSB-LAF-%')->orderBy('u.code')->select('u.*')->first();
    }

    public function run(): array
    {
        $this->session = DB::table('catalog as s')->where(['s.type' => 'session', 's.active' => 1])
            ->whereIn('s.id', DB::table('class_groups as c')->join('units as u', 'u.id', 'c.unit_id')->where('u.code', 'like', 'NSB-%')->select('c.session'))->orderByDesc('s.starts')->first()
            ?? throw new \RuntimeException('The real schools have no classes yet. Run nsubeb:demo-fill --real first.');
        $this->first = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $this->session->id, 'position' => 1])->first();
        $school = self::school() ?? throw new \RuntimeException('No real school in Lafia has a Primary 6 class.');
        $this->subjects();
        $this->developers($school);
        foreach (self::NEW as [$level, $subject, $w]) {
            $this->content($level, $subject, $this->writers[$w]);
        }
        foreach (array_merge(self::NEW, self::EARLIER) as [$level, $subject, $w]) {
            $this->tests($level, $subject, $this->writers[$w]);
        }

        return $this->made + ['session' => $this->session->name, 'term' => $this->first->name];
    }

    private function ref(string $code): int
    {
        return (int) DB::table('catalog')->where('code', $code)->value('id');
    }

    private function as(User $u): void
    {
        ($this->as)($u);
    }

    private function request(array $data): Request
    {
        $r = Request::create('/', 'POST', $data);
        $r->setUserResolver(fn () => auth()->user());
        app()->instance('request', $r);

        return $r;
    }

    /** The core subjects of the curriculum for every class level each real school has. Existing ones are kept. */
    private function subjects(): void
    {
        $this->as($this->hq);
        $levels = DB::table('class_groups as c')->join('units as u', 'u.id', 'c.unit_id')->join('school_profiles as s', 's.unit_id', 'u.id')->join('catalog as l', 'l.id', 'c.level')
            ->where('u.active', 1)->where('s.extra', 'like', '%"list"%')->distinct()->get(['c.unit_id', 'c.level', 'l.code'])->groupBy('code');
        foreach ($levels as $code => $rows) {
            $subjects = ClassSubjects::curriculum($code);
            foreach ($rows->chunk(500) as $chunk) {
                $this->made['subjects'] += ClassSubjects::apply($chunk->map(fn ($r) => [(int) $r->unit_id, (int) $r->level])->all(), $subjects);
            }
        }
        $this->made['subjects'] && Registry::audit('subjects.assigned', ['count' => $this->made['subjects'], 'sample' => true, 'source' => 'curriculum core']);
    }

    /** Two sample teachers of the school: one writes numbers and science, the other reading and English. */
    private function developers(object $school): void
    {
        $staff = DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->join('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))
            ->join('catalog as w', 'w.id', 'a.work')->where(['h.unit_id' => $school->id, 'p.kind' => 'staff', 'w.eligible' => 1])->whereNull('p.archived_at')->where('p.extra', 'like', '%"sample":true%')
            ->orderBy('p.id')->limit(3)->pluck('p.id')->all();
        if (count($staff) < 3) {
            throw new \RuntimeException("$school->name needs three sample teachers.");
        }
        $this->as($this->hq);
        // The first teacher stays a class teacher and the head is chosen elsewhere; writers are the second and third.
        foreach ([1, 2] as $w => $i) {
            StaffLogin::open($staff[$i], (int) $school->id);
            $this->writers[$w] = User::findOrFail(DB::table('people')->where('id', $staff[$i])->value('user_id'));
        }
        $pairs = [];
        foreach (array_merge(self::NEW, self::EARLIER) as [$level, $subject, $w]) {
            $pairs[$w][$subject][] = $this->ref($level);
        }
        foreach ($pairs as $w => $bySubject) {
            $person = (int) DB::table('people')->where('user_id', $this->writers[$w]->id)->value('id');
            foreach ($bySubject as $subject => $levels) {
                $have = DB::table('subject_developers')->where(['person_id' => $person, 'subject' => $this->ref($subject)])->whereNull('revoked_at')->pluck('level')->map(fn ($l) => (int) $l)->all();
                if ($levels = array_values(array_diff($levels, $have))) {
                    app(ContentPages::class)->developers($this->request(['action' => 'assign', 'person' => $person, 'subject' => $this->ref($subject), 'levels' => $levels, 'starts' => '2026-09-01']));
                }
            }
        }
    }

    /** The scheme of work for First Term, then the questions, sent for review and published by another officer. */
    private function content(string $level, string $subject, User $writer): void
    {
        $days = SampleContent::read($level, $subject, 'practice');
        $key = ['level' => $this->ref($level), 'subject' => $this->ref($subject), 'term' => 1];
        $this->as($writer);
        $items = fn () => Content::items($key['level'], $key['subject'], 1)->keyBy(fn ($i) => "$i->week.$i->day");
        if ($items()->count() < count($days)) {
            $lines = array_map(fn ($d) => "{$d['week']} | {$d['day']} | {$d['topic']} | {$d['subtopic']} | ".str_replace("\n", ';', $d['objectives']), $days);
            app(ContentPages::class)->scheme($this->request($key + ['action' => 'paste', 'lines' => implode("\n", $lines)]));
        }
        $items = $items();
        $new = [];
        foreach ($days as $d) {
            $item = $items["{$d['week']}.{$d['day']}"] ?? throw new \RuntimeException("$level $subject: no scheme item for week {$d['week']} day {$d['day']}.");
            $place = ['curriculum' => $item->curriculum, 'level' => $key['level'], 'subject' => $key['subject'], 'term' => 1, 'week' => $d['week'], 'day' => $d['day'], 'topic' => $d['topic'], 'item_id' => $item->id];
            foreach ($d['questions'] as $q) {
                [$row, $bad] = Questions::build($q);
                if ($bad) {
                    throw new \RuntimeException($q['body'].' '.implode(' ', $bad));
                }
                if (DB::table('questions')->where(['scope' => 'central', 'item_id' => $item->id, 'body' => $row['body'], 'explanation' => $row['explanation']])->exists()) {
                    continue;
                }
                if ($q['picture']) {
                    $file = Diagram::draw($q['picture'][0]);
                    $q['image'] = PrivateFiles::image(new UploadedFile($file, 'diagram.png', null, null, true), 'question', Content::hq(), 'diagram.png', $q['picture'][1], 1200);
                    [$row] = Questions::build($q);
                }
                $row['hash'] = Questions::hash($row, $key['subject']);
                $new[] = Questions::store(null, $row + $place, 'central', Content::hq());
            }
        }
        $this->publish('question', $new, $writer);
        $this->made['questions'] += count($new);
    }

    private function publish(string $kind, array $ids, User $writer): void
    {
        foreach ([[$writer, 'submit'], [$this->reviewer, 'publish']] as [$who, $step]) {
            $ids && $this->as($who);
            foreach ($ids as $id) {
                Content::move($kind, $id, $step);
            }
        }
    }

    /** All the questions of the four weeks, and ten drawn at random each time in fifteen minutes. */
    private function tests(string $level, string $subject, User $writer): void
    {
        $at = ['level' => $this->ref($level), 'subject' => $this->ref($subject)];
        $name = DB::table('catalog')->where('id', $at['subject'])->value('name');
        $bank = DB::table('questions')->where($at + ['scope' => 'central', 'state' => 'published', 'term' => 1])->whereBetween('week', [1, 4])->orderBy('week')->orderBy('day')->orderBy('id')->pluck('id')->all();
        if (! $bank) {
            return;
        }
        foreach ([["$name: weeks 1 to 4", null, null, 'Take your time. You can try again as often as you like.'], ["$name: quick practice", 10, 15, 'Ten questions, new ones each time, in 15 minutes.']] as [$title, $draw, $minutes, $words]) {
            if (DB::table('cbt_tests')->where($at + ['scope' => 'central', 'kind' => 'practice', 'session' => $this->session->id, 'title' => $title])->exists()) {
                continue;
            }
            $this->as($writer);
            $was = (int) DB::table('cbt_tests')->max('id');
            app(Cbt::class)->save($this->request(['scope' => 'central', 'kind' => 'practice', 'pair' => "{$at['level']}-{$at['subject']}", 'term_id' => $this->first->id, 'title' => $title, 'instructions' => $words, 'minutes' => $minutes,
                'attempts' => 0, 'pass_mark' => 50, 'shuffle_questions' => $draw ? 1 : 0, 'shuffle_options' => 1, 'topic' => null]));
            $id = (int) DB::table('cbt_tests')->where('id', '>', $was)->max('id');
            if (! $id) {
                throw new \RuntimeException("$title for $level was not saved.");
            }
            app(Cbt::class)->choose($this->request(['questions' => $bank, 'pick' => $draw ? 'random' : 'fixed', 'draw' => $draw]), $id);
            $this->publish('test', [$id], $writer);
            $this->made['tests']++;
        }
    }

    /**
     * People of the school who can sign in to try each level: a head teacher, a class teacher of Primary 4 and a
     * learner of that class. They are sample people; the head gets the head teacher role and the teacher the class.
     */
    public function people(object $school): array
    {
        $this->as($this->hq);
        $staff = DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->join('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))
            ->join('catalog as w', 'w.id', 'a.work')->where(['h.unit_id' => $school->id, 'p.kind' => 'staff', 'w.eligible' => 1])->whereNull('p.archived_at')->where('p.extra', 'like', '%"sample":true%')
            ->orderBy('p.id')->pluck('p.id')->all();
        $class = DB::table('class_groups as c')->join('catalog as l', 'l.id', 'c.level')->where(['c.unit_id' => $school->id, 'c.session' => $this->session->id, 'l.code' => 'level-primary-4'])->orderBy('c.name')->select('c.*')->first()
            ?? throw new \RuntimeException("$school->name has no Primary 4 class.");
        [$teacher, $head] = [$staff[0], $staff[count($staff) - 1]];
        foreach ([$teacher, $head] as $p) {
            StaffLogin::open($p, (int) $school->id);
        }
        if (! DB::table('teaching')->where('class_id', $class->id)->whereNull('subject')->whereNull('ended')->exists()) {
            app(EducationAdmin::class)->save($this->request(['action' => 'teaching', 'class_id' => $class->id]), 'staff', $teacher);
        }
        $headUser = (int) DB::table('people')->where('id', $head)->value('user_id');
        $role = (int) DB::table('roles')->where('code', 'head-teacher')->value('id');
        if (! DB::table('assignments')->where(['user_id' => $headUser, 'role_id' => $role, 'unit_id' => $school->id])->whereNull('revoked_at')->exists()) {
            app(Registry::class)->access($this->hq, ['user_id' => $headUser, 'role_id' => $role, 'unit_id' => $school->id, 'operation' => 'grant']);
        }
        $learner = DB::table('placements as pl')->join('people as p', 'p.id', 'pl.person_id')->join('users as u', 'u.id', 'p.user_id')->where(['pl.class_id' => $class->id, 'pl.current' => 1, 'u.active' => 1])->whereNull('pl.ends')
            ->orderBy('p.id')->value('p.id');

        return ['head' => $head, 'teacher' => $teacher, 'learner' => (int) $learner, 'class' => $class->name];
    }
}
