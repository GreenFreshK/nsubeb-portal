<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Which subjects each learner offers. A class may have several subjects of one choice group (Hausa, Yoruba and Igbo;
 * CRS and IRS); a learner takes the number HQ set for the group. Where the class has only one subject of a group,
 * everybody takes it. A choice belongs to a session, so the next session starts with a fresh one.
 * Every list of "this learner's subjects" (marks, tests, lessons, videos) is read from here.
 */
class LearnerOptions
{
    /** Choice groups as [code => [name, choose, subject ids]]. */
    public static function groups(): array
    {
        $ids = DB::table('catalog')->where('type', 'subject')->pluck('id', 'code');

        return DB::table('catalog')->where(['type' => 'subject_choice', 'active' => 1])->orderBy('position')->orderBy('name')->get()->mapWithKeys(function ($g) use ($ids) {
            $c = json_decode($g->choices ?? '{}', true) ?: [];

            return [$g->code => (object) ['name' => $g->name, 'choose' => max(1, (int) ($c['choose'] ?? 1)), 'subjects' => collect($c['subjects'] ?? [])->map(fn ($s) => (int) ($ids[$s] ?? 0))->filter()->values()->all()]];
        })->all();
    }

    /** The groups a class really chooses in: those with more subjects in the class than a learner takes. */
    public static function choices(array $subjects): array
    {
        $out = [];
        foreach (self::groups() as $code => $g) {
            $here = array_values(array_intersect($g->subjects, $subjects));
            if (count($here) > $g->choose) {
                $out[$code] = (object) ['name' => $g->name, 'choose' => $g->choose, 'subjects' => $here];
            }
        }

        return $out;
    }

    /**
     * Subjects each learner offers: [person => [subject ids]]. A learner without a recorded choice offers no subject of
     * the group, except religious studies, which follows the religion in the learner's record.
     */
    public static function offered(object $class, $people, ?array $subjects = null): array
    {
        $people = collect($people)->map(fn ($p) => (int) (is_object($p) ? $p->id : $p))->all();
        $subjects = array_map('intval', $subjects ?? Results::subjects($class->id)->pluck('id')->all());
        $choices = self::choices($subjects);
        $optional = array_merge([], ...array_values(array_map(fn ($c) => $c->subjects, $choices)));
        $always = array_values(array_diff($subjects, $optional));
        $taken = $choices && $people ? self::taken((int) $class->session, $people, $choices) : [];

        return collect($people)->mapWithKeys(fn ($p) => [$p => array_merge($always, $taken[$p] ?? [])])->all();
    }

    private static function taken(int $session, array $people, array $choices): array
    {
        $rows = DB::table('learner_options')->where('session', $session)->whereIn('person_id', $people)->get()->groupBy('person_id');
        $faith = [];
        if (isset($choices['choice-religious-studies'])) {
            $codes = DB::table('catalog')->whereIn('code', ['subject-crs', 'subject-irs'])->pluck('id', 'code');
            $map = ['religion-christianity' => $codes['subject-crs'] ?? 0, 'religion-islam' => $codes['subject-irs'] ?? 0];
            foreach (DB::table('people as p')->join('catalog as r', 'r.id', 'p.religion')->whereIn('p.id', $people)->pluck('r.code', 'p.id') as $id => $code) {
                $faith[$id] = (int) ($map[$code] ?? 0);
            }
        }
        $out = [];
        foreach ($people as $p) {
            $out[$p] = [];
            foreach ($choices as $code => $c) {
                $mine = ($rows[$p] ?? collect())->where('choice', $code)->pluck('subject')->map(fn ($s) => (int) $s)->intersect($c->subjects)->values()->all();
                if (! $mine && $code === 'choice-religious-studies' && in_array($faith[$p] ?? 0, $c->subjects, true)) {
                    $mine = [$faith[$p]];
                }
                $out[$p] = array_merge($out[$p], $mine);
            }
        }

        return $out;
    }

    /** The current class and offered subjects of the signed-in learner, or null without a class. */
    public static function mine(): ?object
    {
        $me = Ops::me();
        if (! $me || $me->kind !== 'learner') {
            return null;
        }
        $class = DB::table('placements as pl')->join('enrolments as en', fn ($j) => $j->on('en.id', 'pl.enrolment_id')->where('en.current', 1)->whereNull('en.closed_on'))->join('class_groups as c', 'c.id', 'pl.class_id')
            ->where(['pl.person_id' => $me->id, 'pl.current' => 1])->whereNull('pl.ends')->select('c.*')->first();

        return $class ? (object) ['person' => $me, 'class' => $class, 'subjects' => self::offered($class, [$me->id])[$me->id]] : null;
    }

    // ---- Page: choices of one class ---------------------------------------------------------------------------

    public function page(Request $r)
    {
        $d = $r->validate(['class' => 'required|integer']);
        $class = Ops::classAllowed('results.enter', $d['class']);
        abort_unless(self::canSet($class), 403);
        $subjects = Results::subjects($class->id)->keyBy('id');
        $choices = self::choices($subjects->keys()->all());
        $roster = Ops::roster($class->id, Marks::day(DB::table('catalog')->find($class->session)));
        if ($r->isMethod('post')) {
            return $this->save($r, $class, $choices, $roster);
        }

        return view('marks.options', compact('class', 'subjects', 'choices', 'roster') + ['offered' => self::offered($class, $roster)]);
    }

    /** The class teacher, or an officer with every class of the school. */
    public static function canSet(object $class): bool
    {
        if (Ops::can('classes.all', $class->unit_id)) {
            return true;
        }

        return DB::table('teaching')->where(['class_id' => $class->id, 'person_id' => Ops::me()?->id ?? 0])->whereNull('subject')->whereNull('ended')->exists();
    }

    private function save(Request $r, object $class, array $choices, $roster)
    {
        AcademicCalendar::assertWritable((int) $class->session, 'class_subjects');
        $d = $r->validate(['take' => 'required|array', 'take.*' => 'array', 'take.*.*' => 'array', 'take.*.*.*' => 'nullable|integer']);
        $e = app(Education::class);
        $n = DB::transaction(function () use ($d, $class, $choices, $roster, $e) {
            $n = 0;
            foreach ($d['take'] as $person => $groups) {
                $p = $roster->firstWhere('id', (int) $person);
                $e->check((bool) $p, 'A learner on the list is not in this class.');
                foreach ($groups as $code => $want) {
                    $want = array_values(array_unique(array_map('intval', array_filter($want))));
                    $e->check(isset($choices[$code]) && ! array_diff($want, $choices[$code]->subjects), 'Choose a subject the class offers.');
                    $e->check(count($want) <= $choices[$code]->choose, "$p->surname: choose at most {$choices[$code]->choose} of {$choices[$code]->name}.");
                    $key = ['person_id' => $p->id, 'session' => $class->session, 'choice' => $code];
                    $old = DB::table('learner_options')->where($key)->pluck('subject')->map(fn ($s) => (int) $s)->all();
                    if (array_diff($old, $want) || array_diff($want, $old)) {
                        $used = DB::table('scores as x')->join('result_sheets as s', 's.id', 'x.sheet_id')->where(['x.person_id' => $p->id, 's.class_id' => $class->id])->whereIn('x.subject', array_diff($old, $want))->exists();
                        $e->check(! $used, "$p->surname, $p->first_name already has marks in the old choice. Clear those marks first.");
                        DB::table('learner_options')->where($key)->delete();
                        foreach ($want as $s) {
                            DB::table('learner_options')->insert($key + ['subject' => $s, 'officer' => auth()->id(), 'created_at' => now()]);
                        }
                        Registry::audit('learner.option', ['person' => $p->id, 'class' => $class->id, 'choice' => $code, 'before' => $old, 'after' => $want]);
                        $n++;
                    }
                }
            }

            return $n;
        });

        return redirect('/marks/options?class='.$class->id)->with('status', $n ? "$n choice(s) saved." : 'Nothing was changed.');
    }
}
