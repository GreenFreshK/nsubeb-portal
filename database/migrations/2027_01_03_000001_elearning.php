<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Central e-learning (marks and e-learning phase). Central content is tied to a place in the curriculum (curriculum,
 * class level, subject, term number, week, day), never to a session, so it serves every session. Questions, tests and
 * attempts of the earlier CBT module are extended, not duplicated: one engine runs every test.
 */
return new class extends Migration
{
    private function place(B $t, bool $level = true): void
    {
        $t->string('curriculum', 60)->nullable();
        $level && $t->foreignId('level')->nullable()->constrained('catalog');
        $t->unsignedTinyInteger('term')->nullable();
        $t->unsignedTinyInteger('week')->nullable();
        $t->unsignedTinyInteger('day')->nullable();
        $t->string('topic', 200)->nullable();
        $t->foreignId('item_id')->nullable()->constrained('scheme_items');
    }

    private function flow(B $t): void
    {
        $t->unsignedSmallInteger('version')->default(1);
        $t->unsignedBigInteger('root_id')->nullable()->index();
        $t->foreignId('publisher')->nullable()->constrained('users');
        $t->dateTime('published_at')->nullable();
    }

    public function up(): void
    {
        Schema::create('subject_developers', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('subject')->constrained('catalog');
            $t->foreignId('level')->constrained('catalog');
            $t->date('starts');
            $t->date('ends')->nullable();
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('created_at');
            $t->dateTime('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable()->constrained('users');
            $t->string('reason', 240)->nullable();
            $t->index(['subject', 'level']);
        });
        Schema::create('scheme_items', function (B $t) {
            $t->id();
            $t->string('curriculum', 60);
            $t->foreignId('level')->constrained('catalog');
            $t->foreignId('subject')->constrained('catalog');
            $t->unsignedTinyInteger('term');
            $t->unsignedTinyInteger('week');
            $t->unsignedTinyInteger('day');
            $t->unsignedTinyInteger('position')->default(1);
            $t->string('topic', 200);
            $t->string('subtopic', 200)->nullable();
            $t->text('objectives')->nullable();
            $t->boolean('active')->default(true);
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('created_at');
            $t->dateTime('updated_at');
            $t->unique(['curriculum', 'level', 'subject', 'term', 'week', 'day', 'position'], 'scheme_items_place');
        });
        Schema::create('question_imports', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained('units');
            $t->string('scope', 8);
            $t->foreignId('subject')->constrained('catalog');
            $t->foreignId('level')->constrained('catalog');
            $t->string('method', 8);
            $t->string('name', 150);
            $t->string('state', 10)->default('preview');
            $t->longText('payload');
            $t->unsignedSmallInteger('found')->default(0);
            $t->unsignedSmallInteger('bad')->default(0);
            $t->unsignedSmallInteger('saved')->default(0);
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('created_at');
            $t->dateTime('closed_at')->nullable();
        });

        // Questions: types, pictures, place in the curriculum, scope and workflow.
        Schema::table('questions', function (B $t) {
            $t->string('scope', 8)->default('school')->after('unit_id');
            $t->string('type', 10)->default('single')->after('level');
            $t->json('answers')->nullable()->after('options');
            $t->text('explanation')->nullable();
            $t->string('difficulty', 8)->default('medium');
            $t->uuid('image')->nullable();
            $t->string('state', 10)->default('published');
            $t->char('hash', 64)->nullable();
            $t->foreignId('import_id')->nullable()->constrained('question_imports');
            $this->place($t, false);
            $this->flow($t);
            $t->index(['subject', 'level', 'scope', 'state'], 'questions_bank');
            $t->index('hash');
        });
        foreach (DB::table('questions')->get() as $q) {
            $options = array_map(fn ($o) => ['text' => e($o)], json_decode($q->options, true) ?: []);
            DB::table('questions')->where('id', $q->id)->update(['options' => json_encode($options), 'answers' => json_encode([(int) $q->answer]), 'body' => e($q->body), 'state' => $q->active ? 'published' : 'archived', 'root_id' => $q->id]);
        }
        Schema::table('questions', function (B $t) {
            $t->index('unit_id', 'questions_unit');
            $t->dropIndex('questions_unit_id_subject_active_index');
            $t->dropColumn(['answer', 'active']);
        });

        // Tests: practice and assessed, of a school or of SUBEB.
        Schema::create('cbt_targets', function (B $t) {
            $t->id();
            $t->foreignId('test_id')->constrained('cbt_tests');
            $t->foreignId('class_id')->nullable()->constrained('class_groups');
            $t->foreignId('unit_id')->nullable()->constrained('units');
            $t->unique(['test_id', 'class_id', 'unit_id']);
        });
        Schema::table('cbt_tests', function (B $t) {
            $t->string('kind', 10)->default('assessed')->after('id');
            $t->string('scope', 8)->default('school')->after('kind');
            $t->foreignId('unit_id')->nullable()->after('scope')->constrained('units');
            $t->foreignId('session')->nullable()->after('unit_id')->constrained('catalog');
            $t->string('mode', 10)->default('exam');
            $t->string('pick', 6)->default('fixed');
            $t->unsignedSmallInteger('draw')->nullable();
            $t->json('filter')->nullable();
            $t->unsignedTinyInteger('attempts')->default(1);
            $t->string('scoring', 7)->default('best');
            $t->boolean('shuffle_questions')->default(true);
            $t->boolean('shuffle_options')->default(true);
            $t->unsignedTinyInteger('pass_mark')->default(50);
            $t->string('show_score', 7)->default('now');
            $t->dateTime('released_at')->nullable();
            $t->string('instructions', 1000)->nullable();
            $t->foreignId('cloned_from')->nullable()->constrained('cbt_tests');
            $this->place($t);
            $this->flow($t);
            $t->index(['session', 'level', 'subject', 'state'], 'cbt_tests_find');
        });
        foreach (DB::table('cbt_tests as t')->join('class_groups as c', 'c.id', 't.class_id')->get(['t.id', 't.class_id', 't.questions', 'c.unit_id', 'c.session', 'c.level']) as $x) {
            $frozen = array_map(fn ($q) => ['id' => $q['id'], 'type' => 'single', 'body' => e($q['body']), 'options' => array_map(fn ($o) => ['text' => e($o)], $q['options']), 'answers' => [(int) $q['answer']], 'marks' => $q['marks'], 'explanation' => null, 'topic' => null, 'image' => null], json_decode($x->questions, true));
            DB::table('cbt_tests')->where('id', $x->id)->update(['unit_id' => $x->unit_id, 'session' => $x->session, 'level' => $x->level, 'root_id' => $x->id, 'questions' => json_encode($frozen)]);
            DB::table('cbt_targets')->insert(['test_id' => $x->id, 'class_id' => $x->class_id]);
        }
        Schema::table('cbt_tests', function (B $t) {
            $t->dropForeign('cbt_tests_class_id_foreign');
            $t->dropColumn('class_id');
            $t->dateTime('opens_at')->nullable()->change();
            $t->dateTime('closes_at')->nullable()->change();
            $t->unsignedSmallInteger('minutes')->nullable()->change();
        });
        Schema::table('cbt_attempts', function (B $t) {
            $t->string('open_key', 40)->nullable()->unique();
            $t->dateTime('deadline')->nullable()->change();
            $t->unsignedSmallInteger('attempt')->change();
            $t->boolean('automatic')->default(false);
            $t->unsignedSmallInteger('left_page')->default(0);
            $t->unsignedInteger('seconds')->nullable();
            $t->decimal('score', 7, 1)->nullable()->change();
            $t->decimal('maximum', 7, 1)->change();
            $t->index(['person_id', 'submitted_at']);
        });
        Schema::create('cbt_answers', function (B $t) {
            $t->id();
            $t->foreignId('attempt_id')->constrained('cbt_attempts');
            $t->unsignedSmallInteger('position');
            $t->unsignedSmallInteger('item');
            $t->foreignId('question_id')->nullable()->constrained('questions');
            $t->json('options')->nullable();
            $t->json('answer')->nullable();
            $t->boolean('flagged')->default(false);
            $t->decimal('maximum', 5, 1);
            $t->decimal('marks', 5, 1)->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->unique(['attempt_id', 'position']);
        });
        foreach (DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->get(['a.*', 't.questions']) as $a) {
            $questions = json_decode($a->questions, true);
            $given = json_decode($a->answers ?? '[]', true) ?: [];
            foreach (json_decode($a->order, true) as $n => $i) {
                $q = $questions[$i];
                $mine = isset($given[$i]) ? [(int) $given[$i]] : null;
                DB::table('cbt_answers')->insert(['attempt_id' => $a->id, 'position' => $n + 1, 'item' => $i, 'question_id' => $q['id'], 'options' => json_encode(array_keys($q['options'])), 'answer' => $mine ? json_encode($mine) : null,
                    'maximum' => $q['marks'], 'marks' => $a->submitted_at ? ($mine === $q['answers'] ? $q['marks'] : 0) : null, 'updated_at' => $a->submitted_at]);
            }
            $a->submitted_at || DB::table('cbt_attempts')->where('id', $a->id)->update(['open_key' => "$a->test_id-$a->person_id"]);
        }
        Schema::table('cbt_attempts', fn (B $t) => $t->dropColumn(['order', 'answers']));
        Schema::create('cbt_extra_time', function (B $t) {
            $t->foreignId('test_id')->constrained('cbt_tests');
            $t->foreignId('person_id')->constrained('people');
            $t->unsignedSmallInteger('minutes');
            $t->string('reason', 200);
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('created_at');
            $t->primary(['test_id', 'person_id']);
        });
        Schema::create('cbt_events', function (B $t) {
            $t->id();
            $t->foreignId('attempt_id')->constrained('cbt_attempts');
            $t->string('event', 12);
            $t->dateTime('created_at');
        });
        Schema::create('cbt_transfers', function (B $t) {
            $t->id();
            $t->foreignId('test_id')->constrained('cbt_tests');
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('sheet_id')->constrained('result_sheets');
            $t->string('component', 32);
            $t->unsignedSmallInteger('written');
            $t->unsignedSmallInteger('kept')->default(0);
            $t->unsignedSmallInteger('replaced')->default(0);
            $t->string('reason', 240)->nullable();
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('created_at');
            $t->unique(['test_id', 'class_id']);
        });

        // Lessons and videos.
        Schema::create('learning_items', function (B $t) {
            $t->id();
            $t->string('kind', 8);
            $t->foreignId('subject')->constrained('catalog');
            $t->string('title', 200);
            $t->text('objectives')->nullable();
            $t->longText('body')->nullable();
            $t->json('files')->nullable();
            $t->unsignedSmallInteger('minutes')->nullable();
            $t->string('video_id', 60)->nullable()->index();
            $t->string('video_state', 12)->nullable();
            $t->unsignedInteger('seconds')->nullable();
            $t->uuid('captions')->nullable();
            $t->longText('transcript')->nullable();
            $t->string('state', 10)->default('draft');
            $t->foreignId('author')->constrained('users');
            $this->place($t);
            $this->flow($t);
            $t->dateTime('created_at');
            $t->dateTime('updated_at');
            $t->index(['kind', 'level', 'subject', 'state'], 'learning_items_find');
        });
        Schema::create('item_supplements', function (B $t) {
            $t->id();
            $t->unsignedBigInteger('root_id')->index();
            $t->foreignId('unit_id')->constrained('units');
            $t->foreignId('class_id')->constrained('class_groups');
            $t->text('body')->nullable();
            $t->uuid('file_id')->nullable();
            $t->string('reason', 240);
            $t->foreignId('author')->constrained('users');
            $t->dateTime('created_at');
            $t->dateTime('removed_at')->nullable();
        });
        Schema::create('learning_progress', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->unsignedBigInteger('root_id');
            $t->boolean('bookmarked')->default(false);
            $t->unsignedTinyInteger('percent')->default(0);
            $t->char('watched', 100)->nullable();
            $t->dateTime('opened_at')->nullable();
            $t->dateTime('seen_at')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->unique(['person_id', 'root_id']);
            $t->index('root_id');
        });
        Schema::create('learning_activity', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->date('day');
            $t->string('kind', 8);
            $t->unsignedBigInteger('ref_id');
            $t->foreignId('subject')->nullable()->constrained('catalog');
            $t->dateTime('created_at');
            $t->unique(['person_id', 'kind', 'ref_id']);
            $t->index(['person_id', 'day']);
        });
        Schema::create('video_events', function (B $t) {
            $t->string('event_id', 80)->primary();
            $t->foreignId('item_id')->nullable()->constrained('learning_items');
            $t->unsignedTinyInteger('status');
            $t->dateTime('created_at');
        });
        Schema::table('diary_entries', function (B $t) {
            $t->foreignId('scheme_item_id')->nullable()->constrained('scheme_items');
            $t->unsignedBigInteger('lesson_root')->nullable();
            $t->uuid('evidence')->nullable();
            $t->index(['class_id', 'scheme_item_id']);
        });
        Schema::table('lesson_notes', fn (B $t) => $t->unsignedBigInteger('lesson_root')->nullable());
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the verified backup taken before this migration.');
    }
};
