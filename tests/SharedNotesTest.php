<?php

namespace Tests;

use App\Models\User;
use App\SharedNotes;
use Illuminate\Support\Facades\DB;

/** Lesson notes teachers share with the state: three people decide, others rate and use, the best one is official. */
class SharedNotesTest extends OperationsTestCase
{
    private array $x;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $a = (int) $this->id('DEV-A1');
        $ac = $this->academic($a, 'sn');
        $english = (int) $this->id('subject-english', 'catalog');
        DB::table('level_subjects')->insertOrIgnore(['unit_id' => $a, 'level' => $ac['level'], 'subject' => $english]);
        $teacher = $this->staff($a, 'NoteTeacher');
        $user = $this->user('teacher');
        DB::table('people')->where('user_id', $user->id)->update(['user_id' => null]);
        DB::table('people')->where('id', $teacher)->update(['user_id' => $user->id]);
        DB::table('teaching')->insert(['class_id' => $ac['class'], 'person_id' => $teacher, 'subject' => $english, 'slot' => null]);
        $head = User::create(['name' => 'QA Head', 'email' => 'qa-sn-head@example.invalid', 'password' => bin2hex(random_bytes(8))])->fresh();
        DB::table('assignments')->insert(['user_id' => $head->id, 'role_id' => $this->id('head-teacher', 'roles'), 'unit_id' => $a, 'created_at' => now(), 'updated_at' => now()]);
        $this->x = ['head' => $head, 'school' => $a, 'english' => $english, 'teacher' => $teacher] + array_map('intval', $ac);
    }

    /** A teacher of a school with a class of the same level and the same term. */
    private function other(string $unit = 'DEV-B1'): User
    {
        $u = (int) $this->id($unit);
        $person = $this->staff($u, 'Other'.++$this->n);
        $class = DB::table('class_groups')->insertGetId(['unit_id' => $u, 'session' => $this->x['session'], 'level' => $this->x['level'], 'name' => "SN $this->n"]);
        DB::table('level_subjects')->insertOrIgnore(['unit_id' => $u, 'level' => $this->x['level'], 'subject' => $this->x['english']]);
        DB::table('teaching')->insert(['class_id' => $class, 'person_id' => $person, 'subject' => $this->x['english'], 'slot' => null]);
        $user = User::create(['name' => "QA Other $this->n", 'email' => "qa-sn-$this->n@example.invalid", 'password' => bin2hex(random_bytes(8))])->fresh();
        DB::table('people')->where('id', $person)->update(['user_id' => $user->id]);
        DB::table('assignments')->insert(['user_id' => $user->id, 'role_id' => $this->id('teacher', 'roles'), 'unit_id' => $u, 'created_at' => now(), 'updated_at' => now()]);
        $user->class = $class;

        return $user;
    }

    private function on(User $u)
    {
        return $this->flushSession()->actingAs(User::find($u->id));
    }

    private function note(string $topic = 'Nouns', string $state = 'approved', array $more = []): int
    {
        return DB::table('lesson_notes')->insertGetId($more + ['topic' => $topic, 'unit_id' => $this->x['school'], 'class_id' => $this->x['class'], 'subject' => $this->x['english'], 'term_id' => $this->x['term'], 'week' => 1, 'teacher' => $this->x['teacher'], 'author' => $this->user('teacher')->id,
            'objectives' => 'Name things', 'presentation' => 'Point at things and name them', 'extra' => '{}', 'state' => $state, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function act(int $id, string $action, array $more = [])
    {
        return $this->post("/shared-notes/$id", ['action' => $action] + $more);
    }

    private function published(string $topic = 'Nouns'): int
    {
        $this->as('teacher')->post('/shared-notes', ['note' => $this->note($topic), 'agree' => 1])->assertSessionHasNoErrors();
        $id = (int) DB::table('shared_notes')->max('id');
        $this->on($this->x['head']);
        $this->act($id, 'recommend')->assertSessionHasNoErrors();
        $this->as('hq');
        $this->act($id, 'publish')->assertSessionHasNoErrors();

        return $id;
    }

    private function state(int $id): array
    {
        $n = DB::table('shared_notes')->find($id);

        return [$n->state, (int) $n->official];
    }

    private function policy(array $set): void
    {
        $this->as('platform');
        foreach ($set as $k => $v) {
            \App\Ops::setPolicy(\App\Content::hq(), $k, $v, false, today()->toDateString());
        }
    }

    public function test_three_people_decide_before_the_state_sees_a_note()
    {
        $draft = $this->note('Verbs', 'draft');
        $note = $this->note();
        $this->as('teacher');
        $this->get("/lessons?unit={$this->x['school']}&note=$note")->assertOk()->assertSee('Share with the State');
        $this->post('/shared-notes', ['note' => $draft, 'agree' => 1])->assertSessionHasErrors();
        $this->post('/shared-notes', ['note' => $note])->assertSessionHasErrors('agree');
        $this->post('/shared-notes', ['note' => $note, 'agree' => 1])->assertSessionHasNoErrors();
        $id = (int) DB::table('shared_notes')->max('id');
        $this->post('/shared-notes', ['note' => $note, 'agree' => 1])->assertSessionHasErrors();
        $this->act($id, 'recommend')->assertForbidden();
        $this->act($id, 'publish')->assertForbidden();
        // Nobody else sees it yet, and it is no one else's note to share.
        $other = $this->other();
        $this->on($other)->get("/shared-notes/$id")->assertNotFound();
        $this->post('/shared-notes', ['note' => $note, 'agree' => 1])->assertForbidden();
        $this->as('other');
        $this->act($id, 'recommend')->assertNotFound();
        // SUBEB cannot pass over the school.
        $this->as('hq');
        $this->act($id, 'publish')->assertSessionHasErrors();
        // Returned with a reason, corrected, and sent through the school again.
        $this->on($this->x['head'])->get('/shared-notes?view=school')->assertOk()->assertSee('Nouns');
        $this->act($id, 'return')->assertSessionHasErrors('comment');
        $this->act($id, 'return', ['comment' => 'Add an evaluation'])->assertSessionHasNoErrors();
        $this->as('teacher')->get("/shared-notes/$id/edit")->assertOk()->assertSee('Add an evaluation');
        $this->act($id, 'save', ['topic' => 'Nouns we see', 'objectives' => 'Name things', 'evaluation' => 'Name five'])->assertSessionHasNoErrors();
        $this->assertSame('Nouns', DB::table('lesson_notes')->where('id', $note)->value('topic'));
        $this->on($this->x['head']);
        $this->act($id, 'recommend')->assertSessionHasNoErrors();
        $this->as('hq')->get('/shared-notes?view=subeb')->assertOk()->assertSee('Nouns we see');
        $this->act($id, 'publish')->assertSessionHasNoErrors();
        $this->on($other)->get("/shared-notes/$id")->assertOk()->assertSee('Name five')->assertSee('NoteTeacher');
        $this->get('/shared-notes')->assertOk()->assertSee('Nouns we see');
    }

    public function test_the_person_who_recommended_cannot_publish()
    {
        $id = $this->published();
        DB::table('shared_notes')->where('id', $id)->update(['state' => 'recommended', 'school_officer' => $this->user('hq')->id]);
        $this->as('hq');
        $this->act($id, 'publish')->assertForbidden();
    }

    public function test_one_rating_each_and_never_for_an_own_note()
    {
        $id = $this->published();
        $this->as('teacher');
        $this->act($id, 'rate', ['stars' => 5])->assertForbidden();
        $this->on($this->other());
        $this->act($id, 'rate', ['stars' => 6])->assertSessionHasErrors();
        $this->act($id, 'rate', ['stars' => 2])->assertSessionHasNoErrors();
        $this->act($id, 'rate', ['stars' => 4, 'words' => 'Clear'])->assertSessionHasNoErrors();
        $this->assertSame([4], DB::table('shared_note_ratings')->where('shared_id', $id)->pluck('stars')->map(fn ($s) => (int) $s)->all());
        // A colleague's rating is kept, but only other schools count for the score.
        $this->on($this->other('DEV-A1'));
        $this->act($id, 'rate', ['stars' => 5])->assertSessionHasNoErrors();
        $score = SharedNotes::scores(DB::table('shared_notes')->where('id', $id)->value('spot'))[$id];
        $this->assertSame([1, 4.0], [$score['ratings'], $score['stars']]);
    }

    public function test_using_a_note_starts_a_draft_and_counts_once()
    {
        $id = $this->published();
        $o = $this->other();
        $this->on($o);
        $this->act($id, 'use', ['class' => $this->x['class']])->assertForbidden();
        $this->act($id, 'use', ['class' => $o->class])->assertSessionHasNoErrors();
        $this->act($id, 'use', ['class' => $o->class, 'week' => 2])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('shared_note_uses')->where('shared_id', $id)->count());
        $mine = DB::table('lesson_notes')->where(['shared_id' => $id, 'week' => 1])->first();
        $this->assertSame(['draft', 'Point at things and name them', $o->id], [$mine->state, $mine->presentation, (int) $mine->author]);
        // A copy of somebody else's note is never shared as one's own.
        DB::table('lesson_notes')->where('id', $mine->id)->update(['state' => 'approved']);
        $this->post('/shared-notes', ['note' => $mine->id, 'agree' => 1])->assertSessionHasErrors();
        // A closed term takes no new note.
        DB::table('catalog')->where('id', $this->x['term'])->update(['status' => 'closed']);
        $before = DB::table('lesson_notes')->count();
        $this->act($id, 'use', ['class' => $o->class]);
        $this->assertSame($before, DB::table('lesson_notes')->count());
    }

    public function test_the_best_note_becomes_official_and_keeps_its_place_until_clearly_beaten()
    {
        $this->policy(['shared_note_ratings' => 2, 'shared_note_uses' => 1, 'shared_note_weight' => 70, 'shared_note_lead' => 5, 'shared_note_auto' => 1]);
        [$a, $b] = [$this->published('Nouns one'), $this->published('Nouns two')];
        $this->assertSame(DB::table('shared_notes')->where('id', $a)->value('spot'), DB::table('shared_notes')->where('id', $b)->value('spot'));
        $o = [$this->other(), $this->other(), $this->other()];
        $rate = function (User $u, int $id, int $stars) {
            $this->on($u);
            $this->act($id, 'rate', ['stars' => $stars])->assertSessionHasNoErrors();
        };
        $rate($o[0], $a, 4);
        $rate($o[1], $a, 4);
        $this->assertSame(['published', 0], $this->state($a), 'Stars alone are not enough.');
        $this->act($a, 'use', ['class' => $o[1]->class])->assertSessionHasNoErrors();
        $this->assertSame(['published', 1], $this->state($a));
        // The other note has as much use and the same stars: no change.
        $rate($o[0], $b, 4);
        $rate($o[1], $b, 4);
        $this->act($b, 'use', ['class' => $o[1]->class])->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [$this->state($a)[1], $this->state($b)[1]]);
        // Clearly better: it takes the place, and there is only one.
        foreach ([0, 1, 2] as $i) {
            $rate($o[$i], $b, 5);
        }
        $this->assertSame([0, 1], [$this->state($a)[1], $this->state($b)[1]]);
        $this->get('/shared-notes?view=official')->assertOk()->assertSee('Nouns two')->assertDontSee('Nouns one');
        // Removed by SUBEB, with a reason: the next best follows.
        $this->as('hq');
        $this->act($b, 'remove')->assertSessionHasErrors('comment');
        $this->act($b, 'remove', ['comment' => 'Copied from a book'])->assertSessionHasNoErrors();
        $this->assertSame([['published', 1], ['removed', 0]], [$this->state($a), $this->state($b)]);
        $this->on($o[0])->get("/shared-notes/$b")->assertNotFound();
        // Switched to manual, SUBEB chooses.
        $c = $this->published('Nouns three');
        $this->policy(['shared_note_auto' => 0]);
        $this->as('hq');
        $this->act($c, 'official')->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [$this->state($a)[1], $this->state($c)[1]]);
        $this->as('teacher');
        $this->act($c, 'withdraw')->assertSessionHasNoErrors();
        $this->assertSame(['withdrawn', 0], $this->state($c));
    }

    public function test_learners_never_reach_teachers_notes()
    {
        $id = $this->published();
        $this->as('learner')->get('/shared-notes')->assertForbidden();
        $this->get("/shared-notes/$id")->assertForbidden();
        $this->act($id, 'rate', ['stars' => 5])->assertForbidden();
    }
}
