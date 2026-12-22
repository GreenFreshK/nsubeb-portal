<?php

namespace Tests;

use App\Behaviour;
use App\Console\Commands\DemoSeed;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Behaviour and comments: skills, ratings and bank comments added one or many at a time, and used on results. */
class BehaviourTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        $this->login('hq.officer2');
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function send(array $data)
    {
        return $this->from('/standards/behaviour')->post('/standards/behaviour', $data);
    }

    private function skills(string $domain): array
    {
        return DB::table('catalog')->where(['type' => 'behaviour', 'parent_id' => $this->id("behaviour_domain-$domain", 'catalog')])->orderBy('position')->pluck('name')->all();
    }

    public function test_skills_are_added_many_at_a_time_edited_and_deleted(): void
    {
        $affective = $this->id('behaviour_domain-affective', 'catalog');
        $psychomotor = $this->id('behaviour_domain-psychomotor', 'catalog');
        $this->get('/standards/behaviour')->assertOk()->assertSee('Affective skills')->assertSee('Psychomotor skills')->assertSee('Rating key')->assertSee('Comment bank')
            ->assertSee("<dialog id=\"modal-add-$affective\"", false)->assertSee("<dialog id=\"modal-add-$psychomotor\"", false)->assertSee('Add another skill')->assertSee('Add another comment')
            ->assertDontSee('Effective')->assertDontSee('Publish')->assertDontSee('One band per line')->assertDontSee('data-auto-open', false)->assertDontSee('&amp;amp;', false);
        $this->send(['action' => 'traits', 'parent_id' => $affective, 'name' => ['Politeness', '', ' Neatness ', 'Cooperation']])->assertSessionHasNoErrors()->assertSessionHas('status', '3 affective skills added.');
        $this->send(['action' => 'traits', 'parent_id' => $psychomotor, 'name' => ['Sports and Games']])->assertSessionHas('status', '1 psychomotor skill added.');
        $this->assertSame(['Politeness', 'Neatness', 'Cooperation'], array_slice($this->skills('affective'), -3));
        $this->assertSame('Sports and Games', last($this->skills('psychomotor')));
        // Nothing is saved when one row is wrong, and the modal opens again with what was typed.
        $before = $this->skills('affective');
        foreach ([['Courage', 'politeness'], ['Courage', 'Courage'], ['', ' '], [str_repeat('x', 61)]] as $names) {
            $this->send(['action' => 'traits', 'parent_id' => $affective, 'name' => $names])->assertSessionHasErrors();
        }
        $this->assertSame($before, $this->skills('affective'));
        $this->followingRedirects()->send(['action' => 'traits', 'parent_id' => $affective, 'name' => ['Courage', 'politeness']])->assertOk()->assertSee('data-auto-open', false)->assertSee('value="Courage"', false)->assertSee('already in Affective skills');
        $this->followRedirects = false;
        // Edit: name, group, place and status.
        $id = $this->id('behaviour-neatness', 'catalog');
        $this->send(['action' => 'trait', 'id' => $id, 'name' => 'Tidiness', 'parent_id' => $psychomotor, 'position' => 2, 'active' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('catalog', ['id' => $id, 'name' => 'Tidiness', 'parent_id' => $psychomotor, 'position' => 2, 'active' => 0, 'code' => 'behaviour-neatness']);
        // Several are deleted together, or none when one is already on a result.
        $this->rate($this->id('behaviour-politeness', 'catalog'), 4)->assertSessionHasNoErrors();
        $this->login('hq.officer2');
        $two = [$this->id('behaviour-politeness', 'catalog'), $this->id('behaviour-cooperation', 'catalog')];
        $this->send(['action' => 'traits-delete', 'ids' => $two])->assertSessionHasErrors();
        $this->assertDatabaseHas('catalog', ['code' => 'behaviour-cooperation']);
        $this->send(['action' => 'traits-delete', 'ids' => [$two[1], $id]])->assertSessionHas('status', '2 skills deleted.');
        $this->assertDatabaseMissing('catalog', ['id' => $two[1]]);
        // The sample data does not undo what HQ changed or deleted.
        $this->send(['action' => 'trait', 'id' => $this->id('behaviour-honesty', 'catalog'), 'name' => 'Truthfulness', 'parent_id' => $affective, 'position' => 2, 'active' => 1])->assertSessionHasNoErrors();
        $this->send(['action' => 'traits-delete', 'ids' => [$this->id('behaviour-creativity', 'catalog')]])->assertSessionHasNoErrors();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'));
        $this->assertDatabaseHas('catalog', ['code' => 'behaviour-honesty', 'name' => 'Truthfulness']);
        $this->assertDatabaseMissing('catalog', ['code' => 'behaviour-creativity']);
        $this->login('cpk.head');
        $this->get('/standards/behaviour')->assertForbidden();
        $this->send(['action' => 'traits', 'parent_id' => $affective, 'name' => ['Courage']])->assertForbidden();
    }

    /** Rates a Primary 4A learner as the class teacher. */
    private function rate(int $skill, int $value)
    {
        $class = (int) DB::table('class_groups')->where('name', 'Primary 4A')->value('id');
        $person = DB::table('placements')->where(['class_id' => $class, 'current' => 1])->orderBy('person_id')->value('person_id');
        $this->login('cpk.teacher');

        return $this->post('/results', ['action' => 'behaviour', 'kind' => 'teacher', 'class' => $class, 'term' => $this->id('2026-2027-t1', 'catalog'), 'rating' => [$person => [$skill => $value]]]);
    }

    public function test_ratings_are_added_many_at_a_time_and_set_the_scale(): void
    {
        $skill = $this->id('behaviour-punctuality', 'catalog');
        $this->assertSame(5, Behaviour::scale());
        $this->rate($skill, 7)->assertSessionHasErrors();
        $this->login('hq.officer2');
        foreach ([[['6', '5'], ['Outstanding', 'Again']], [['6'], ['']], [['11'], ['Too high']], [[''], ['']]] as [$values, $labels]) {
            $this->send(['action' => 'ratings', 'value' => $values, 'label' => $labels])->assertSessionHasErrors();
        }
        $this->assertSame(5, Behaviour::scale(), 'A refused save adds nothing.');
        $this->send(['action' => 'ratings', 'value' => ['6', '', '7'], 'label' => ['Outstanding', '', 'Exceptional']])->assertSessionHas('status', '2 ratings added.');
        $this->send(['action' => 'rating', 'id' => $this->id('rating-3', 'catalog'), 'name' => 'Fair'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('catalog', ['code' => 'rating-3', 'name' => 'Fair', 'position' => 3]);
        $this->rate($skill, 7)->assertSessionHasNoErrors();
        // A rating given to a learner stays; an unused one can go.
        $this->login('hq.officer2');
        $this->send(['action' => 'delete', 'id' => $this->id('rating-7', 'catalog')])->assertSessionHasErrors();
        $this->send(['action' => 'delete', 'id' => $this->id('rating-6', 'catalog')])->assertSessionHasNoErrors();
    }

    public function test_comment_bank_comments_reach_teachers_and_head_teachers(): void
    {
        $base = fn () => Behaviour::bank()->id;
        $count = count(Behaviour::comments());
        $this->assertSame(6, $count);
        $add = fn (array $rows, array $more = []) => $this->send($more + ['action' => 'comments', 'min' => array_column($rows, 0), 'max' => array_column($rows, 1), 'teacher' => array_column($rows, 2), 'head' => array_column($rows, 3)]);
        foreach ([[['80', '', 'Good', '']], [['90', '80', 'Good', '']], [['80', '90', '', '']], [['0', '101', 'Good', '']], [['', '', '', '']], [['', '', 'Fine', ''], ['80', '90', '', '']]] as $rows) {
            $add($rows)->assertSessionHasErrors();
        }
        $this->assertCount($count, Behaviour::comments());
        $old = $base();
        $add([['80', '100', 'A star this term.', 'Simply brilliant.'], ['', '', '', ''], ['', '', 'Always ready to learn.', ''], ['0', '39.99', 'Let us work together.', '']], ['base' => $old])->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, '3 comments added'));
        $this->assertCount($count + 3, Behaviour::comments());
        // A page opened before that change cannot overwrite it.
        $add([['', '', 'Late page.', '']], ['base' => $old])->assertSessionHasErrors();
        $key = collect(Behaviour::comments())->firstWhere('teacher', 'A star this term.')['key'];
        $this->send(['action' => 'comment', 'key' => $key, 'min' => '85', 'max' => '100', 'teacher' => 'A star all term.', 'head' => 'Simply brilliant.', 'base' => $base()])->assertSessionHasNoErrors();
        $this->get('/standards/behaviour')->assertOk()->assertSee('A star all term.')->assertSee('85 – 100%')->assertSee('Any average');
        // On the results page each learner gets the comments for their average.
        $class = DB::table('class_groups')->where('name', 'Primary 4A')->first();
        $person = DB::table('placements')->where(['class_id' => $class->id, 'current' => 1])->orderBy('person_id')->value('person_id');
        $url = ['class' => $class->id, 'term' => $this->id('2026-2027-t1', 'catalog')];
        $others = DB::table('placements')->where(['class_id' => $class->id, 'current' => 1])->where('person_id', '!=', $person)->pluck('person_id');
        $this->login('cpk.teacher');
        $marks = ['ca1' => '18', 'ca2' => '18', 'exam' => '55'];
        $this->post('/results', ['action' => 'scores', 'subject' => $this->id('subject-english', 'catalog'), 'score' => collect([$person])->concat($others)->mapWithKeys(fn ($p) => [$p => $marks])->all()] + $url)->assertSessionHasNoErrors();
        $page = "/results?unit=$class->unit_id&class=$class->id&term={$url['term']}";
        $this->get("/marks/remarks?class=$class->id&term={$url['term']}")->assertOk()->assertSee('Use a ready comment')->assertSee('A star all term.')->assertSee('Always ready to learn.')->assertDontSee('Let us work together.')->assertDontSee('Simply brilliant.');
        $this->post('/results', ['action' => 'submit'] + $url)->assertSessionHasNoErrors();
        $this->login('cpk.head');
        $this->get($page)->assertOk()->assertSee('Simply brilliant.')->assertDontSee('Let us work together.');
        $this->login('hq.officer2');
        $keys = collect(Behaviour::comments())->whereIn('teacher', ['A star all term.', 'Let us work together.'])->pluck('key')->all();
        $this->send(['action' => 'comments-delete', 'keys' => $keys])->assertSessionHas('status', fn ($m) => str_contains($m, '2 comments deleted'));
        $this->assertCount($count + 1, Behaviour::comments());
        // Average boundaries: 79.9 and 80.0 fall in different ranges.
        $this->assertNotSame(Behaviour::suggestions(Behaviour::comments(), 'head', 799), Behaviour::suggestions(Behaviour::comments(), 'head', 800));
        $this->assertCount(1, Behaviour::suggestions(Behaviour::comments(), 'head', 800));
    }
}
