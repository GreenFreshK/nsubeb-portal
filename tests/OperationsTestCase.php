<?php

namespace Tests;

use App\Models\User;
use Illuminate\Support\Facades\DB;

// Shared base for Phase 6-14 tests: same verified-database guard and rollback as the Phase 5 suites.
abstract class OperationsTestCase extends \Illuminate\Foundation\Testing\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Branding::forget(); // The board name an earlier test loaded must not reach this one.
        $db = DB::selectOne('SELECT DATABASE() AS db, @@port AS port, @@datadir AS dir');
        if ($db->db !== 'nsubebtest' || (int) $db->port !== 3387 || realpath($db->dir) !== realpath(storage_path('phase5-db'))) {
            throw new \RuntimeException('Tests run only on nsubebtest. Refusing to run against '.$db->db.'.');
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        // The demo offices and schools the tests use were closed when the real schools came in (21 December 2026).
        // Inside this test only, they are open again; the rollback closes them.
        DB::table('units')->where('code', 'like', 'DEV-%')->update(['active' => 1]);
    }

    /** Any server error fails the test, so assertions about validation or redirects cannot mask a crash. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        if ($response->getStatusCode() >= 500) {
            $this->fail("Server error on $method $uri: ".($response->exception?->getMessage() ?? 'unknown'));
        }

        return $response;
    }

    protected function user($alias)
    {
        return User::whereEmail($alias.'@example.invalid')->firstOrFail();
    }

    protected function id($code, $table = 'units')
    {
        return DB::table($table)->where('code', $code)->firstOrFail()->id;
    }

    protected function as($alias)
    {
        return $this->flushSession()->actingAs($this->user($alias));
    }

    protected function staff($unit, $surname, array $extra = [])
    {
        $this->actingAs($this->user('platform'));

        return app(\App\Education::class)->register('staff', $unit, ['first_name' => 'Test', 'surname' => $surname, 'birth' => '1985-01-01', 'gender' => 'gender-female',
            'starts' => '2025-01-01', 'appointed' => '2024-12-01', 'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => 'category-permanent-teaching',
            'employment' => 'employment-active', 'work' => 'work-teaching', 'designation' => 'designation-class-teacher'] + $extra);
    }

    protected function learner($unit, $surname, $admission, ?int $class = null)
    {
        $this->actingAs($this->user('platform'));

        return app(\App\Education::class)->register('learner', $unit, ['first_name' => 'Pupil', 'surname' => $surname, 'gender' => 'gender-male', 'birth' => '2016-03-01',
            'starts' => $class ? DB::table('catalog')->where('id', DB::table('class_groups')->where('id', $class)->value('session'))->value('starts') ?? '2025-01-01' : '2025-01-01',
            'admission' => $admission, 'enrolment' => 'enrolment-enrolled'] + ($class ? ['class_id' => $class] : []));
    }

    /** A dated session with one term and a class at the unit, created through the Configuration Centre route. */
    protected function academic($unit, $suffix = 'q')
    {
        $this->as('platform');
        $year = today()->year;
        $session = "session-ops-$suffix";
        $this->post('/registry/configuration', ['type' => 'session', 'code' => $session, 'name' => "Ops session $suffix", 'position' => 0, 'active' => 1, 'starts' => ($year - 1).'-09-01', 'ends' => ($year + 1).'-07-31'])->assertRedirect();
        $sid = $this->id($session, 'catalog');
        $this->post('/registry/configuration', ['type' => 'term', 'code' => "term-ops-$suffix", 'name' => "Ops term $suffix", 'position' => 0, 'active' => 1, 'parent_id' => $sid, 'starts' => today()->subDays(150)->toDateString(), 'ends' => today()->addDays(60)->toDateString()])->assertRedirect();
        $level = DB::table('catalog')->where(['type' => 'level', 'active' => 1])->orderBy('id')->first();
        $class = DB::table('class_groups')->insertGetId(['unit_id' => $unit, 'session' => $sid, 'level' => $level->id, 'name' => "Ops $suffix ".$unit]);

        return ['session' => $sid, 'term' => $this->id("term-ops-$suffix", 'catalog'), 'class' => $class, 'level' => $level->id];
    }

    protected function pdfText(string $bytes, string $name): string
    {
        $path = storage_path('app/private/'.$name);
        file_put_contents($path.'.pdf', $bytes);
        $this->assertSame(0, proc_close(proc_open(['pdftotext.exe', '-layout', $path.'.pdf', $path.'.txt'], [], $pipes)));

        return file_get_contents($path.'.txt');
    }
}
