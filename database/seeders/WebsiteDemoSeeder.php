<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\WebEntry;
use App\Models\WebMedia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WebsiteDemoSeeder extends \Illuminate\Database\Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local') && DB::connection()->getDatabaseName() === 'nsubebdev', 403);
        $author = User::whereEmail('platform@example.invalid')->firstOrFail()->id;
        $unit = DB::table('units')->where('code', 'HQ')->value('id');
        DB::transaction(function () use ($author, $unit) {
            foreach ([
                ['news', 'Reading together in the classroom', 'Ask learners to describe a picture before reading the next page. What do they think will happen next?', 'c'],
                ['news', 'Sharing ideas for lesson planning', 'A guide to comparing classroom activities and planning the next lesson.', 'staff'],
                ['announcement', 'Learning beyond the textbook', 'Explore how digital resources can support independent study.', 'lab'],
                ['project', 'School infrastructure', 'Explore the role of classroom space, natural light and shaded grounds in learning.', 'campus'],
                ['programme', 'Teacher development', 'A sample programme outline for collaborative lesson preparation.', 'staff'],
                ['programme', 'Digital learning', 'Introducing pupils to educational resources on a shared computer.', 'lab'],
                ['album', 'A day at school', 'Illustrative classroom and school scenes.', 'a-small', 'book', 'campus', 'b-small'],
            ] as $row) {
                [$type,$title,$summary] = $row;
                $slug = 'demo-'.Str::slug($title);
                if (WebEntry::whereSlug($slug)->exists()) {
                    continue;
                }
                $entry = WebEntry::create(['unit_id' => $unit, 'slug' => $slug, 'sequence' => 1, 'live' => 1, 'state' => 'published', 'type' => $type]);
                $v = $entry->revisions()->create(['author_id' => $author, 'number' => 1, 'title' => $title, 'category' => 'Development sample', 'body' => '**Demonstration only.** This example uses AI imagery and does not describe an official event, project or announcement.', 'summary' => $summary, 'publish_at' => now()->subDays(10 - $entry->id % 8), 'options' => []]);
                foreach (array_slice($row, 3) as $position => $file) {
                    $alt = ['campus' => 'School courtyard with a classroom block', 'staff' => 'Teachers taking notes', 'lab' => 'Pupil using a computer', 'c' => 'Teacher reading with two children', 'a-small' => 'Pupil at a classroom desk', 'book' => 'Children looking at a picture book', 'b-small' => 'Pupils walking to school'][$file];
                    $asset = WebMedia::firstOrCreate(['unit_id' => $unit, 'rights' => 'Synthetic sample '.$file, 'alt' => $alt], ['author_id' => $author, 'kind' => 'image', 'key' => Str::uuid()->toString()]);
                    if ($asset->wasRecentlyCreated) {
                        $bytes = file_get_contents(public_path('site/'.$file.'.webp'));
                        Storage::put($asset->path(), $bytes);
                        ob_start();
                        imagewebp(imagescale(imagecreatefromstring($bytes), 640), null, 84);
                        Storage::put($asset->path(true), ob_get_clean());
                    }
                    $v->media()->attach($asset, ['position' => $position]);
                }
                DB::table('audit_events')->insert(['action' => 'cms.demo', 'details' => json_encode(['entry' => $entry->id])]);
            }
        });
    }
}
