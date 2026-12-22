<?php

namespace App\Console\Commands;

use App\Http\WebsiteMedia;
use App\Models\User;
use App\Models\WebEntry;
use App\Publishing;
use App\Standards;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Puts the official content NSUBEB supplied (resources/website/content.php) on the public website. Each entry is added
 * once: one that exists, also one that was changed or taken off the website since, is left alone.
 */
class WebsiteContent extends Command
{
    protected $signature = 'nsubeb:website-content {--as= : Email of the officer it is published under (a headquarters user who may publish)}';

    protected $description = 'Put the official content NSUBEB supplied on the public website';

    public function handle(Publishing $cms): int
    {
        $rights = DB::table('permission_role as x')->join('permissions as p', 'p.id', 'x.permission_id')->whereIn('p.code', ['cms.publish', 'cms.create', 'cms.settings', 'cms.statistics'])->groupBy('x.role_id')->havingRaw('count(*) = 4')->select('x.role_id');
        $user = User::where('active', 1)->when($this->option('as'), fn ($q, $email) => $q->where('email', $email))
            ->whereIn('id', DB::table('assignments')->where('unit_id', Standards::hq())->whereNull('revoked_at')->whereIn('role_id', $rights)->select('user_id'))->orderBy('id')->first();
        if (! $user) {
            $this->error('No active headquarters user may publish on the website. Give the name with --as=email.');

            return 1;
        }
        auth()->setUser($user);
        if (! $cms->direct()) {
            $this->error('A second officer has to approve website changes. Switch that off under Public website first, or add the content on screen.');

            return 1;
        }
        $added = DB::transaction(fn () => $this->add($cms));
        $texts = DB::transaction(fn () => $this->texts($cms));
        $this->info("$added entries added to the website and $texts texts filled in, published by $user->name.");

        return 0;
    }

    /** Gives a published department its full text and picture while it has no text. One that somebody wrote is left alone. */
    private function texts(Publishing $cms): int
    {
        $n = 0;
        // The banner got its text later than the first load.
        $hero = WebEntry::with('current.media')->where('type', 'hero')->where('state', 'published')->first();
        if ($hero?->current && trim((string) $hero->current->body) === '') {
            $v = $hero->current;
            $body = collect(require resource_path('website/content.php'))->firstWhere('type', 'hero')['body'];
            $cms->save(array_filter(['type' => 'hero', 'version' => $hero->lock_version, 'title' => $v->title, 'summary' => $v->summary, 'body' => $body, 'cover' => $v->cover()?->id] + ($v->options ?? []), fn ($x) => $x !== null), $hero->id);
            $cms->release($hero->id);
            $n++;
        }
        foreach (require resource_path('website/departments.php') as $slug => $item) {
            $entry = WebEntry::with('current.media')->where('type', 'department')->where('slug', $slug)->where('state', 'published')->first();
            $v = $entry?->current;
            if (! $v || trim((string) $v->body) !== '') {
                continue;
            }
            $cover = $v->cover()?->id;
            if (! $cover && $item['image']) {
                $cover = WebsiteMedia::keep($cms, new UploadedFile(public_path("site/$item[image].webp"), "$item[image].webp", 'image/webp', null, true), ['alt' => $v->title, 'caption' => null, 'rights' => 'Illustration made with AI, shows no real person'])->id;
            }
            $cms->save(array_filter(['type' => 'department', 'version' => $entry->lock_version, 'title' => $v->title, 'summary' => $v->summary, 'body' => $item['body'], 'category' => $v->category, 'featured' => $v->featured, 'cover' => $cover] + ($v->options ?? []), fn ($x) => $x !== null), $entry->id);
            $cms->release($entry->id);
            $n++;
        }

        return $n;
    }

    private function add(Publishing $cms): int
    {
        $n = 0;
        foreach (require resource_path('website/content.php') as $item) {
            // A person and a department have their own page address; of the others there is one of each name.
            $slug = Str::slug(in_array($item['type'], ['leader', 'department', 'chairman'], true) ? $item['title'] : $item['type'].' '.(isset($item['place']) ? $item['place'].' ' : '').($item['network'] ?? $item['title']));
            if (WebEntry::where('slug', $slug)->exists() || (in_array($item['type'], config('website.single'), true) && WebEntry::where('type', $item['type'])->where('state', '!=', 'archived')->exists())) {
                continue;
            }
            if ($image = $item['image'] ?? null) {
                $drawn = $item['type'] === 'picture';
                $file = $drawn ? public_path("site/$image.webp") : resource_path("website/$image.webp");
                $alt = $item['alt'] ?? ($item['type'] === 'branding' ? 'Logo of the Nasarawa State Universal Basic Education Board' : $item['title'].', '.$item['role']);
                $item['cover'] = WebsiteMedia::keep($cms, new UploadedFile($file, "$image.webp", 'image/webp', null, true), ['alt' => $alt, 'caption' => null, 'rights' => $drawn ? 'Illustration made with AI, shows no real person' : 'Supplied by NSUBEB, 20 December 2026'])->id;
            }
            $entry = $cms->save(array_filter(array_diff_key($item, ['image' => 1, 'alt' => 1]), fn ($v) => $v !== null) + ['slug' => $slug], null);
            $cms->release($entry->id);
            $n++;
        }

        return $n;
    }
}
