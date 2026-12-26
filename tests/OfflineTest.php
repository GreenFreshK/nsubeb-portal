<?php

namespace Tests;

use App\Content;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The installable app, what a device may keep, and work that is sent later. */
class OfflineTest extends OperationsTestCase
{
    private function book(array $more): int
    {
        return DB::table('library_items')->insertGetId($more + ['unit_id' => Content::hq(), 'category' => $this->id('library_category-textbooks', 'catalog'), 'title' => 'QA book', 'format' => 'text', 'body' => 'Once upon a time', 'audience' => 'all', 'licence' => 'read', 'offline' => 1, 'state' => 'published', 'author' => $this->user('platform')->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_portal_can_be_installed()
    {
        $m = $this->get('/app.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();
        $this->assertSame(['standalone', '/'], [$m['display'], $m['scope']]);
        foreach ($m['icons'] as $i) {
            $size = getimagesizefromstring($this->get($i['src'])->assertOk()->getContent());
            $this->assertSame($i['sizes'], "$size[0]x$size[1]");
        }
        $this->get('/app-icon/64.png')->assertNotFound();
        $this->get('/login')->assertOk()->assertSee('/app.webmanifest', false);
    }

    public function test_every_file_the_service_worker_keeps_exists()
    {
        preg_match_all('~[\'"](/[\w./-]+\.(?:js|css|html|ttf|woff2|svg|png|pfb))~', file_get_contents(public_path('sw.js')).file_get_contents(public_path('offline.js')), $m);
        $this->assertGreaterThan(10, count($m[1]));
        foreach (array_unique($m[1]) as $file) {
            // These two are made by the portal itself.
            if ($file !== '/brand.css' && ! str_starts_with($file, '/app-icon/')) {
                $this->assertFileExists(public_path($file));
            }
        }
    }

    public function test_the_pack_needs_sign_in_and_the_switch_of_headquarters()
    {
        $this->get('/offline/pack')->assertRedirect();
        $this->as('teacher')->getJson('/offline/hello')->assertOk()->assertJson(['user' => $this->user('teacher')->id]);
        $this->get('/offline')->assertOk();
        $pack = $this->getJson('/offline/pack')->assertOk()->json();
        $this->assertContains('/dashboard', $pack['pages']);
        $this->assertSame([], $pack['practice']);
        // Staff keep pages; only a learner's download of everything brings the videos of their courses.
        $this->assertSame([], $pack['videos']);
        $this->assertSame(7, $pack['days']);
        foreach ($pack['pages'] as $page) {
            $this->withHeader('X-Offline-Save', '1')->get($page)->assertOk();
        }
        $this->flushHeaders()->as('platform');
        \App\Ops::setPolicy(Content::hq(), 'offline_use', 0, false, today()->toDateString());
        $this->as('teacher');
        $this->getJson('/offline/pack')->assertForbidden();
        $this->get('/offline')->assertOk();
    }

    public function test_only_books_an_officer_allows_are_kept()
    {
        [$yes, $no, $sound, $draft] = [$this->book(['title' => 'QA may']), $this->book(['title' => 'QA may not', 'offline' => 0]), $this->book(['title' => 'QA sound', 'format' => 'audio']), $this->book(['title' => 'QA draft', 'state' => 'draft'])];
        $this->as('teacher');
        $books = array_column($this->getJson('/offline/pack')->assertOk()->json('books'), 'id');
        $this->assertContains($yes, $books);
        foreach ([$no, $sound, $draft] as $id) {
            $this->assertNotContains($id, $books);
        }
        $this->get("/elibrary/$yes")->assertOk()->assertSee('data-save-book', false);
        $this->get("/elibrary/$no")->assertOk()->assertDontSee('data-save-book', false);
        // Saving a page is not reading it.
        DB::table('library_access')->delete();
        $this->withHeader('X-Offline-Save', '1')->get("/elibrary/$yes")->assertOk();
        $this->assertSame(0, DB::table('library_access')->where('action', 'read')->count());
    }

    public function test_work_sent_twice_is_taken_once_and_only_from_its_owner()
    {
        $this->travelTo(today()->previousWeekday()->setTime(10, 0)); // A register needs a school day.
        $a = (int) $this->id('DEV-A1');
        $ac = $this->academic($a, 'of');
        $child = $this->learner($a, 'Offline', 'QAOff1', $ac['class']);
        $this->as('school');
        $me = $this->user('school')->id;
        $key = (string) Str::uuid();
        $page = "/attendance?unit=$a&kind=learner&class={$ac['class']}";
        $html = $this->get($page)->assertOk()->assertSee('data-offline="Attendance', false)->assertSee('data-offline-day', false)->getContent();
        $this->assertStringContainsString("name=\"status[$child]\"", $html);
        $status = DB::table('catalog')->where(['type' => 'attendance_status', 'active' => 1])->orderBy('position')->value('code');
        $work = ['action' => 'mark', 'unit' => (string) $a, 'kind' => 'learner', 'class' => (string) $ac['class'], 'day' => today()->toDateString(), 'status' => [$child => $status]];
        $send = function (string $key, int $user) use (&$work) {
            return $this->withHeaders(['X-Offline-Key' => $key, 'X-Offline-User' => (string) $user])->post('/attendance', $work);
        };
        $send($key, $me + 1)->assertStatus(409);
        $this->assertSame(0, DB::table('offline_receipts')->count());
        $first = $send($key, $me);
        $first->assertOk()->assertJson(['ok' => true]);
        $send($key, $me)->assertOk()->assertJson(['ok' => true, 'again' => true, 'message' => $first->json('message')]);
        $this->assertSame(1, DB::table('offline_receipts')->count());
        // A refusal comes back in words and leaves no receipt, so a corrected copy can follow.
        $work['day'] = today()->addDays(3)->toDateString();
        $no = $send((string) Str::uuid(), $me);
        $this->assertSame(422, $no->getStatusCode());
        $this->assertNotEmpty($no->json('message'));
        $this->assertSame(1, DB::table('offline_receipts')->count());
        $send('not-a-key', $me)->assertStatus(422);
    }
}
