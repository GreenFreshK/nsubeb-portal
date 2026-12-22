<?php

namespace Tests;

use App\Models\User;
use App\Models\WebEntry;
use App\Models\WebMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WebsiteTest extends \Illuminate\Foundation\Testing\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::selectOne('SELECT DATABASE() AS db, @@port AS port, @@datadir AS dir');
        if ($db->db !== 'nsubebtest' || (int) $db->port !== 3387 || realpath($db->dir) !== realpath(storage_path('phase5-db'))) {
            throw new \RuntimeException('Tests run only on nsubebtest. Refusing to run against '.$db->db.'.');
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        // The long way round, with a second officer, is what most of these tests follow.
        $this->two(1);
    }

    private function two(int $on): void
    {
        $this->asUser('platform');
        \App\Ops::setPolicy(\App\Standards::hq(), 'website_two_officers', $on, false, today()->toDateString());
        $this->flushSession();
        auth()->forgetGuards();
    }

    private function asUser($name)
    {
        $this->flushSession()->actingAs(User::whereEmail($name.'@example.invalid')->firstOrFail());
    }

    private function create($extra = [])
    {
        $this->asUser('platform');
        $this->post('/admin/website/create', $extra + ['type' => 'news', 'title' => 'Test publication', 'slug' => 'test-publication'])->assertRedirect();

        return WebEntry::whereSlug('test-publication')->firstOrFail();
    }

    private function move($entry, $action)
    {
        $this->post("/admin/website/$entry->id/$action", ['version' => $entry->refresh()->lock_version, 'reason' => 'QA review'])->assertRedirect();
    }

    private function release($entry)
    {
        $this->move($entry, 'submit');
        $this->asUser('hq');
        $this->move($entry, 'approve');
        $this->move($entry, 'publish');
    }

    public function test_global_settings(): void
    {
        $this->asUser('platform');
        Storage::fake('local');
        $this->post('/admin/website/media', ['alt' => 'QA official logo', 'rights' => 'Test only', 'file' => UploadedFile::fake()->image('logo.png', 240, 240)])->assertSessionHasNoErrors();
        $logo = WebMedia::latest('id')->firstOrFail();
        $this->get('/admin/website/create?type=branding')->assertSee('Homepage order');
        $this->post('/admin/website/create', ['title' => 'Invalid', 'type' => 'branding', 'forest' => 'red;'])->assertSessionHasErrors('forest');
        foreach ([
            ['branding', 'Board QA', ['cover' => $logo->id, 'forest' => '#123abc', 'gold' => '#abc123', 'footer' => 'Synthetic footer', 'blocks' => ['news' => 2, 'hero' => 0, 'services' => 1, 'chairman' => 3]]],
            ['news', 'Synthetic story', []],
            ['navigation', 'Later link', ['url' => 'https://example.invalid/b', 'position' => 2]],
            ['navigation', 'Earlier link', ['url' => 'https://example.invalid/a', 'position' => 1]],
            ['service', 'Synthetic service', []], ['service', 'Enabled service', ['url' => 'https://example.invalid/available']],
            ['contact', 'Office QA', ['summary' => 'Synthetic contact']],
            ['chairman', 'Synthetic chair', ['role' => 'Executive Chairman']],
        ] as [$type,$title,$options]) {
            $this->asUser('platform');
            $this->post('/admin/website/create', compact('type', 'title') + $options)->assertSessionHasNoErrors();
            $this->release(WebEntry::latest('id')->firstOrFail());
        }
        cache()->flush();
        $this->get('/')->assertSee('/media/'.$logo->key)->assertSee('QA official logo')->assertSee('Board QA');
        $this->get('/services')->assertSee('https://example.invalid/available')->assertSee('(unavailable)');
        $this->get('/theme.css')->assertSee('#123abc')->assertSee('#abc123');
        $this->get('/')->assertSeeInOrder(['Earlier link', 'Later link', 'Synthetic service', 'Latest news', 'Synthetic chair', 'Synthetic footer', 'Synthetic contact'])->assertDontSee('Quality basic education');
        $this->get('/services')->assertSee('Synthetic service')->assertSee('Synthetic contact');
    }

    public function test_public_pages_and_restricted_navigation(): void
    {
        $this->get('/')->assertOk()->assertSee('Quality basic education');
        foreach (config('website.pages') as $key => $label) {
            $this->get('/'.$key)->assertOk()->assertSee($label);
        }
        $this->get('/robots.txt')->assertSee('Disallow: /');
        $this->get('/admin/website')->assertRedirect('/login');
        $this->get('/read/unknown')->assertNotFound();
        foreach (['teacher', 'area', 'school'] as $name) {
            $this->asUser($name);
            $this->get('/admin/website')->assertForbidden();
            $this->post('/admin/website/create', ['title' => 'x'])->assertForbidden();
            $this->post('/admin/website/media', [])->assertForbidden();
        }
    }

    public function test_workflow_revision_visibility_and_archive(): void
    {
        $entry = $this->create(['body' => '**Welcome** <script>alert(1)</script> [link](javascript:evil)']);
        $url = "/admin/website/$entry->id";
        $this->get($url)->assertOk()->assertSee('<strong>Welcome</strong>', false)->assertDontSee('<script>alert', false)->assertDontSee('javascript:evil');
        $this->get('/read/test-publication')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/read/test-publication');
        $this->move($entry, 'submit');
        $this->post("$url/approve", ['version' => 2])->assertForbidden();
        $this->asUser('hq');
        $this->move($entry, 'return');
        $this->asUser('platform');
        $this->release($entry);
        $this->get('/read/test-publication')->assertOk();
        $this->get('/sitemap.xml')->assertSee('/read/test-publication');
        $this->get('/search?q=publication')->assertSee('Test publication');
        $this->asUser('platform');
        $this->post("$url/edit", ['version' => $entry->refresh()->lock_version, 'title' => 'Private revision'])->assertRedirect();
        $this->get('/read/test-publication')->assertSee('Test publication')->assertDontSee('Private revision');
        $this->get('/search?q=revision')->assertDontSee('Private revision');
        $this->release($entry);
        $this->get('/read/test-publication')->assertSee('Private revision');
        $this->move($entry, 'unpublish');
        $this->move($entry, 'archive');
        $this->get('/read/test-publication')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/read/test-publication');
        $this->assertDatabaseHas('audit_events', ['action' => 'cms.archive']);
    }

    public function test_media_privacy_upload_and_expiry(): void
    {
        Storage::fake('local');
        $this->asUser('platform');
        $meta = ['alt' => 'Practice image', 'rights' => 'Test only'];
        $this->post('/admin/website/media', $meta + ['file' => UploadedFile::fake()->createWithContent('bogus.jpg', 'not an image')])->assertSessionHasErrors('file');
        $this->post('/admin/website/media', $meta + ['file' => UploadedFile::fake()->image('photo.jpg', 400, 300)])->assertRedirect();
        $m = WebMedia::latest('id')->firstOrFail();
        $this->get('/media/'.$m->key)->assertNotFound();
        $this->get('/admin/website/media/'.$m->key)->assertOk();
        $entry = $this->create(['cover' => $m->id, 'publish_at' => now()->addDay()->format('Y-m-d H:i:s')]);
        $this->release($entry);
        $this->get('/media/'.$m->key)->assertNotFound();
        $this->get('/read/test-publication')->assertNotFound();
        $this->travel(2)->days();
        $this->get('/media/'.$m->key.'?small=1')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->move($entry, 'unpublish');
        $this->get('/media/'.$m->key)->assertNotFound();
        $this->travelBack();
    }

    public function test_permissions_validation_statistics(): void
    {
        $editor = User::factory()->create()->refresh();
        DB::table('assignments')->insert(['user_id' => $editor->id, 'unit_id' => DB::table('units')->where('code', 'HQ')->value('id'), 'role_id' => DB::table('roles')->where('code', 'content-manager')->value('id')]);
        $this->actingAs($editor)->get('/admin/website')->assertOk();
        $this->get('/access')->assertForbidden();
        $this->post('/admin/website/create', ['type' => 'branding', 'title' => 'Not allowed'])->assertForbidden();
        $this->post('/admin/website/create', ['type' => 'news'])->assertSessionHasErrors('title');
        $this->post('/admin/website/create', ['type' => 'news', 'title' => 'Draft'])->assertRedirect();
        $this->asUser('platform');
        $this->post('/admin/website/create', ['type' => 'statistic', 'title' => 'Test statistic'])->assertSessionHasErrors('source');
        $entry = $this->create(['type' => 'statistic', 'title' => 'Test statistic', 'source' => 'Fixture', 'value' => 123, 'as_of' => '2026-12-01']);
        $this->get('/')->assertDontSee('Test statistic');
        $this->release($entry);
        // The figures are off the home page until the editor gives them a place.
        $this->get('/')->assertDontSee('Test statistic');
        $this->assertSame([0, 1], [\App\Publishing::order(null)['statistics'], \App\Publishing::order(null)['hero']]);
        $this->get('/search?q=Test+statistic')->assertSee('Test statistic');
    }

    public function test_pdf_publication_and_active_content_rejection(): void
    {
        Storage::fake('local');
        $this->asUser('platform');
        $data = ['alt' => 'Sample circular', 'rights' => 'QA fixture'];
        $this->post('/admin/website/media', $data + ['file' => UploadedFile::fake()->createWithContent('unsafe.pdf', "%PDF-1.4\n/JavaScript\n%%EOF")])->assertSessionHasErrors('file');
        $pdf = new \Dompdf\Dompdf;
        $pdf->loadHtml('<p>Synthetic test only</p>');
        $pdf->render();
        $this->post('/admin/website/media', $data + ['file' => UploadedFile::fake()->createWithContent('sample.pdf', $pdf->output())])->assertRedirect();
        $asset = WebMedia::where('kind', 'pdf')->latest('id')->firstOrFail();
        $entry = $this->create(['type' => 'publication', 'assets' => [$asset->id]]);
        $url = '/media/'.$asset->key;
        $this->get($url)->assertNotFound();
        $this->release($entry);
        $this->get('/publications')->assertSee('Test publication');
        $this->get($url)->assertDownload('sample-circular.pdf');
        $this->move($entry, 'unpublish');
        $this->get($url)->assertNotFound();
    }

    public function test_deny_stale_changes_and_invalid_urls(): void
    {
        $entry = $this->create();
        $this->post('/admin/website/'.$entry->id.'/edit', ['title' => 'Stale edit', 'version' => 0])->assertStatus(409);
        $this->post('/admin/website/create', ['title' => 'Test publication', 'type' => 'project'])->assertSessionHasErrors('slug');
        $this->post('/admin/website/create', ['type' => 'navigation', 'title' => 'Bad link', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
        $this->post('/admin/website/create', ['type' => 'video', 'title' => 'Bad provider', 'provider' => 'unknown', 'video_id' => '123'])->assertSessionHasErrors('provider');
        $this->get('/admin/website/create?type=project')->assertOk()->assertSee('Geographical LGA');
        $this->get('/admin/website/create?type=statistic')->assertOk()->assertSee('Reporting date');
    }

    public function test_kemis_and_subeb_publish_directly(): void
    {
        $this->two(0);
        Storage::fake('local');
        $unit = DB::table('units')->where('code', 'HQ')->value('id');
        foreach (['kemis-support-lead', 'subeb-administrator'] as $i => $role) {
            $user = User::factory()->create()->refresh();
            DB::table('assignments')->insert(['user_id' => $user->id, 'unit_id' => $unit, 'role_id' => DB::table('roles')->where('code', $role)->value('id')]);
            $this->flushSession()->actingAs($user);
            $this->get('/admin/website')->assertOk()->assertSee('Members of the Board')->assertSee('Add a person');
            $this->get('/admin/website/create?type=leader&group=board')->assertOk()->assertSee('Save and publish');
            $form = ['type' => 'leader', 'title' => "Sample Member $i", 'group' => 'board', 'then' => 'publish'];
            $this->post('/admin/website/create', $form)->assertSessionHasErrors('role');
            $this->post('/admin/website/create', $form + ['role' => 'Permanent Member', 'photo' => UploadedFile::fake()->createWithContent('bad.jpg', 'no picture')])->assertSessionHasErrors('photo');
            $this->post('/admin/website/create', $form + ['role' => 'Permanent Member', 'photo' => UploadedFile::fake()->image('p.jpg', 800, 1000)])->assertSessionHasNoErrors();
            $entry = WebEntry::whereSlug("sample-member-$i")->firstOrFail();
            $this->assertSame('published', $entry->state);
            $image = $entry->current->cover();
            $this->get('/')->assertSee("Sample Member $i")->assertSee('/media/'.$image->key);
            $this->get('/leadership')->assertSee("Sample Member $i");
            $this->get('/read/sample-member-'.$i)->assertOk()->assertSee('Permanent Member');
            // The picture stays when only the words change.
            $this->post("/admin/website/$entry->id/edit", ['version' => $entry->lock_version, 'title' => "Sample Member $i", 'role' => 'Permanent Member II', 'group' => 'board', 'cover' => $image->id, 'then' => 'publish'])->assertSessionHasNoErrors();
            $this->get('/read/sample-member-'.$i)->assertSee('Permanent Member II')->assertSee('/media/'.$image->key);
        }
        $second = WebEntry::whereSlug('sample-member-1')->value('id');
        $this->get('/')->assertSeeInOrder(['Sample Member 0', 'Sample Member 1']);
        $this->post("/admin/website/$second/shift", ['way' => 'up'])->assertRedirect();
        $this->get('/')->assertSeeInOrder(['Sample Member 1', 'Sample Member 0']);
        foreach (['teacher', 'area', 'school'] as $name) {
            $this->asUser($name);
            $this->post("/admin/website/$second/shift", ['way' => 'down'])->assertForbidden();
            $this->post('/admin/website', ['two' => 1])->assertForbidden();
        }
    }

    public function test_content_manager_cannot_publish_and_switch_works(): void
    {
        $this->two(0);
        $editor = User::factory()->create()->refresh();
        DB::table('assignments')->insert(['user_id' => $editor->id, 'unit_id' => DB::table('units')->where('code', 'HQ')->value('id'), 'role_id' => DB::table('roles')->where('code', 'content-manager')->value('id')]);
        $this->actingAs($editor)->get('/admin/website/create?type=news')->assertOk()->assertDontSee('Save and publish');
        $this->post('/admin/website/create', ['type' => 'news', 'title' => 'Waiting story', 'then' => 'publish'])->assertRedirect();
        $this->assertSame('draft', WebEntry::whereSlug('waiting-story')->value('state'));
        $this->get('/read/waiting-story')->assertNotFound();
        $this->post('/admin/website', ['two' => 1])->assertForbidden();
        $this->asUser('platform');
        $this->post('/admin/website', ['two' => 1])->assertRedirect();
        $this->post('/admin/website/create', ['type' => 'news', 'title' => 'Needs a second look', 'then' => 'publish'])->assertRedirect();
        $this->assertSame('draft', WebEntry::whereSlug('needs-a-second-look')->value('state'));
    }

    public function test_official_content_command(): void
    {
        Storage::fake('local');
        $this->two(0);
        $this->artisan('nsubeb:website-content')->assertSuccessful();
        $n = WebEntry::count();
        $this->artisan('nsubeb:website-content')->assertSuccessful();
        $this->assertSame($n, WebEntry::count());
        auth()->forgetGuards();
        $page = $this->get('/')->assertOk()->assertDontSee('style="', false);
        foreach (require resource_path('website/content.php') as $item) {
            if (in_array($item['type'], ['leader', 'department', 'chairman'], true)) {
                $page->assertSee($item['title']);
            }
        }
        $page->assertDontSee('316,690')->assertSee('A good school within reach of every child')->assertSee('data-install', false)->assertSee('08035194352')->assertHeader('Permissions-Policy');
        $this->get('/chairman')->assertSee('It is with great joy')->assertSee('Welcome on board');
        $this->get('/read/procurement')->assertSee('Alh. Musa Tanko Muhammad');
        foreach (require resource_path('website/departments.php') as $slug => $item) {
            $page = $this->get('/read/'.$slug)->assertOk()->assertSee('What we do')->assertSee('Come to us for')->assertDontSee('## ');
            $page->assertSee('class="duties"', false)->assertSee('class="ask"', false);
        }
        // Changeable pictures: a second banner slide, and a page header that is swapped on screen.
        $this->get('/')->assertSee('data-slides', false)->assertSee('Learn anytime and anywhere')->assertSee('href="https://www.kemisng.com"', false)->assertDontSee('AI illustrations')->assertDontSee('Demonstration site');
        $this->asUser('platform');
        $this->post('/admin/website/create', ['type' => 'picture', 'title' => 'No file', 'place' => 'banner'])->assertSessionHasErrors('photo');
        $slide = WebEntry::whereSlug('picture-banner-writing-in-class')->firstOrFail();
        $old = $slide->current->cover()->key;
        $this->post("/admin/website/$slide->id/edit", ['version' => $slide->lock_version, 'title' => 'A new slide', 'place' => 'banner', 'photo' => UploadedFile::fake()->image('new.jpg', 1600, 900), 'photo_alt' => 'Our school', 'then' => 'publish'])->assertSessionHasNoErrors();
        $new = $slide->refresh()->current()->with('media')->first()->cover();
        $this->assertSame('Our school', $new->alt);
        $this->get('/')->assertSee($new->key)->assertDontSee($old);
        // A text somebody wrote is never replaced.
        $mine = WebEntry::whereSlug('procurement')->firstOrFail();
        $this->post("/admin/website/$mine->id/edit", ['version' => $mine->lock_version, 'title' => 'Procurement', 'body' => 'Our own words.', 'then' => 'publish'])->assertSessionHasNoErrors();
        $this->artisan('nsubeb:website-content')->assertSuccessful();
        $this->get('/read/procurement')->assertSee('Our own words.');
        $this->get('/contact')->assertSee('Old State Secretariat');
    }
}
