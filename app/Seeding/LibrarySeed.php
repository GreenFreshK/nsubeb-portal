<?php

namespace App\Seeding;

use App\Console\Commands\DemoSeed;
use App\ELearning;
use App\ELibrary;
use App\Models\User;
use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Sample e-library: original short books in resources/samples/library/books.txt. They are added by hq.officer2 as library
 * officer and approved by hq.admin, through the same service the pages use. A book that is there already is left alone.
 */
class LibrarySeed
{
    const CREATOR = 'NSUBEB sample library';

    public function __construct(private User $hq, private \Closure $as) {}

    /** [title, creator, about, category, subject, level, format, audience, body] of each book. */
    public static function books(): array
    {
        $text = str_replace("\r\n", "\n", file_get_contents(resource_path('samples/library/books.txt')));

        return array_map(function ($part) {
            [$head, $body] = explode("\n\n", $part, 2);
            $lines = explode("\n", $head);
            $book = ['title' => trim(array_shift($lines)), 'body' => trim($body)];
            foreach ($lines as $line) {
                [$key, $value] = explode(':', $line, 2);
                $book[$key] = trim($value) ?: null;
            }

            return $book;
        }, array_slice(preg_split('/^=== /m', $text), 1));
    }

    public function run(): void
    {
        $this->shelf();
        $this->course();
        ($this->as)($this->hq->fresh());
    }

    /** One school course for Primary 4A of Central Pilot: two lessons, one of them a library book, and homework. */
    private function course(): void
    {
        $school = DB::table('units')->where('code', 'NS-KRU-001')->value('id');
        $class = DB::table('class_groups')->where(['unit_id' => $school, 'name' => 'Primary 4A', 'session' => \App\AcademicCalendar::current('session')->id])->value('id');
        if (! $class || DB::table('courses')->where(['unit_id' => $school, 'title' => 'Reading club'])->exists()) {
            return;
        }
        $user = fn (string $login) => User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail();
        $ref = fn (string $code) => DB::table('catalog')->where('code', $code)->value('id');
        ($this->as)($user('cpk.teacher'));
        $this->send(['action' => 'course', 'unit' => $school, 'subject' => $ref('subject-english'), 'level' => $ref('level-primary-4'), 'title' => 'Reading club', 'summary' => 'Read a short story each week and talk about it.'], [], ELearning::class);
        $id = DB::table('courses')->where(['unit_id' => $school, 'title' => 'Reading club'])->value('id');
        $this->send(['action' => 'lesson', 'course' => $id, 'title' => 'How to read a story', 'body' => "Look at the title first. What do you think the story is about?\n\nRead slowly. When you meet a new word, read the whole sentence again. The words around it often tell you what it means.\n\nAt the end, tell a friend the story in three sentences: the beginning, the middle and the end."], [], ELearning::class);
        $this->send(['action' => 'lesson', 'course' => $id, 'title' => 'Story: Zainab and the Borehole', 'body' => 'Open the book and read it to the end. Then look at the four questions on the last page.', 'library_item_id' => DB::table('library_items')->where(['creator' => self::CREATOR, 'title' => 'Zainab and the Borehole'])->value('id')], [], ELearning::class);
        $this->send(['action' => 'submit', 'course' => $id], [], ELearning::class);
        ($this->as)($this->hq->fresh()); // headquarters and library officers approve courses
        $this->send(['action' => 'approve', 'course' => $id], [], ELearning::class);
        ($this->as)($user('cpk.teacher'));
        $this->send(['action' => 'assign', 'course' => $id, 'class' => $class], [], ELearning::class);
        $this->send(['action' => 'assignment', 'course' => $id, 'class' => $class, 'title' => 'Tell the story', 'instructions' => "Write three sentences about \"Zainab and the Borehole\".\nOne for the beginning, one for the middle and one for the end.", 'due' => today()->addDays(30)->toDateString(), 'maximum' => 10], [], ELearning::class);
    }

    private function shelf(): void
    {
        $have = DB::table('library_items')->where('creator', self::CREATOR)->pluck('title')->all();
        $todo = array_filter(self::books(), fn ($b) => ! in_array($b['title'], $have, true));
        if (! $todo) {
            return;
        }
        $unit = DB::table('units')->where(['code' => DemoSeed::HQ, 'kind' => 'hq'])->value('id');
        $officer = User::where('email', 'hq.officer2'.DemoSeed::DOMAIN)->firstOrFail();
        $grant = ['user_id' => $officer->id, 'role_id' => DB::table('roles')->where('code', 'library-officer')->value('id'), 'unit_id' => $unit];
        if (! DB::table('assignments')->where($grant)->whereNull('revoked_at')->exists()) {
            DB::table('assignments')->insert($grant + ['created_at' => now(), 'updated_at' => now()]);
            Registry::audit('access.grant', $grant + ['sample' => true]);
        }
        $ref = fn (?string $code) => $code ? DB::table('catalog')->where('code', $code)->value('id') : null;
        foreach ($todo as $b) {
            ($this->as)($officer->fresh());
            $data = ['action' => 'create', 'unit' => $unit, 'title' => $b['title'], 'creator' => $b['creator'], 'description' => $b['about'], 'category' => $ref('library_category-'.$b['category']), 'subject' => $ref($b['subject']), 'level' => $ref($b['level']),
                'format' => $b['format'], 'audience' => $b['audience'], 'licence' => $b['format'] === 'pdf' ? 'download' : 'read', 'offline' => 1];
            $files = [];
            if ($b['format'] === 'pdf') {
                $path = tempnam(sys_get_temp_dir(), 'lib');
                file_put_contents($path, \Barryvdh\DomPDF\Facade\Pdf::loadHTML(view('library.sample-pdf', ['book' => $b])->render())->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output());
                $files['file'] = new UploadedFile($path, 'book.pdf', 'application/pdf', null, true);
            } else {
                $data['body'] = $b['body'];
            }
            $this->send($data, $files);
            $id = DB::table('library_items')->where(['creator' => self::CREATOR, 'title' => $b['title'], 'author' => $officer->id])->max('id');
            ($this->as)($this->hq->fresh());
            $this->send(['action' => 'publish', 'item' => $id]);
        }
    }

    private function send(array $data, array $files = [], string $service = ELibrary::class): void
    {
        $r = Request::create('/', 'POST', $data, [], $files);
        $r->setUserResolver(fn () => auth()->user());
        app()->instance('request', $r);
        app($service)->save($r);
    }

    public static function count(): int
    {
        return DB::table('library_items')->where(['creator' => self::CREATOR, 'state' => 'published'])->count();
    }
}
