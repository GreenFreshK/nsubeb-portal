<?php

namespace App\Seeding;

use App\AcademicCalendar;
use App\Console\Commands\DemoSeed;
use App\Models\User;
use App\SharedNotes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sample lesson notes shared with the state, from resources/samples/notes/notes.php (original texts). The approved notes
 * behind them are written directly; sharing, recommending, publishing and rating go through the same service the pages
 * use. A note that is there already is left alone. The notes of other schools need the sample schools of the state.
 */
class NoteSeed
{
    public function __construct(private \Closure $as) {}

    public static function count(): int
    {
        return DB::table('shared_notes as s')->join('people as p', 'p.id', 's.teacher')->where('p.extra', 'like', '%"sample":true%')->count();
    }

    public function run(): void
    {
        $term = AcademicCalendar::current('term');
        if (! $term || AcademicCalendar::status($term) === 'closed') {
            return;
        }
        $user = fn (string $login) => User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail();
        $level = DB::table('catalog')->where('code', 'level-primary-4')->value('id');
        $own = DB::table('class_groups as c')->join('units as u', 'u.id', 'c.unit_id')->where(['u.code' => 'NS-KRU-001', 'c.session' => $term->parent_id, 'c.level' => $level])->value('c.id');
        // Teachers of the sample schools: one for each school.
        $others = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('units as u', 'u.id', 'a.unit_id')->join('people as p', 'p.user_id', 'a.user_id')->join('class_groups as c', fn ($j) => $j->on('c.unit_id', 'u.id')->where(['c.level' => $level, 'c.session' => $term->parent_id]))
            ->where(['r.code' => 'teacher', 'u.active' => 1])->whereNull('a.revoked_at')->whereNull('p.archived_at')->where('u.code', 'like', 'SMP-%')->orderBy('u.code')->orderBy('p.id')->get(['p.id as person', 'p.user_id', 'u.id as unit', 'c.id as class'])->unique('unit')->values();
        if (! $own || $others->count() < 10) {
            return;
        }
        $mine = DB::table('people as p')->where('p.user_id', $user('cpk.teacher')->id)->selectRaw('p.id as person, p.user_id')->first();
        $mine->class = $own;
        $mine->unit = DB::table('class_groups')->where('id', $own)->value('unit_id');
        $service = app(SharedNotes::class);
        foreach (require resource_path('samples/notes/notes.php') as $x) {
            $writer = $x['writer'] === null ? $mine : $others[$x['writer']];
            $subject = DB::table('catalog')->where('code', $x['subject'])->value('id');
            if (DB::table('lesson_notes')->where(['author' => $writer->user_id, 'topic' => $x['topic'], 'term_id' => $term->id])->exists()) {
                continue;
            }
            $head = $user('cpk.head');
            $note = DB::table('lesson_notes')->insertGetId($x['note'] + ['topic' => $x['topic'], 'unit_id' => $writer->unit, 'class_id' => $writer->class, 'subject' => $subject, 'term_id' => $term->id, 'week' => $x['week'], 'teacher' => $writer->person, 'author' => $writer->user_id, 'extra' => '{}', 'state' => 'approved',
                'reviewer' => $head->id, 'submitted_at' => now(), 'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $this->to($writer->user_id);
            $service->share($this->request(['note' => $note, 'agree' => 1]));
            $id = DB::table('shared_notes')->where('lesson_note_id', $note)->value('id');
            if ($x['state'] === 'shared') {
                continue;
            }
            $this->to($x['writer'] === null ? $head->id : $user('hq.admin')->id);
            $service->act($this->request(['action' => 'recommend']), $id);
            if ($x['state'] === 'recommended') {
                continue;
            }
            $this->to($user('hq.officer2')->id);
            $service->act($this->request(['action' => 'publish']), $id);
            $raters = $others->filter(fn ($o) => $o->user_id !== $writer->user_id)->values();
            foreach ($raters->take($x['uses']) as $o) {
                DB::table('shared_note_uses')->insert(['shared_id' => $id, 'user_id' => $o->user_id, 'unit_id' => $o->unit, 'created_at' => now(), 'lesson_note_id' => DB::table('lesson_notes')->insertGetId($x['note'] + ['topic' => $x['topic'], 'unit_id' => $o->unit, 'class_id' => $o->class,
                    'subject' => $subject, 'term_id' => $term->id, 'week' => $x['week'], 'teacher' => $o->person, 'author' => $o->user_id, 'shared_id' => $id, 'extra' => '{}', 'state' => 'draft', 'created_at' => now(), 'updated_at' => now()])]);
            }
            foreach ($x['ratings'] as $i => [$stars, $words]) {
                $this->to($raters[$i]->user_id);
                $service->act($this->request(['action' => 'rate', 'stars' => $stars, 'words' => $words]), $id);
            }
        }
    }

    private function to(int $user): void
    {
        ($this->as)(User::findOrFail($user));
    }

    private function request(array $data): Request
    {
        $r = Request::create('/shared-notes', 'POST', $data);
        $r->setUserResolver(fn () => auth()->user());

        return $r;
    }
}
