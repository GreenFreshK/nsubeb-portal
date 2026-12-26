<?php

namespace Tests;

use App\Images;
use App\PrivateFiles;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Pictures in Cloudinary (owner decision, 22 December 2026). Cloudinary is simulated: no request leaves the machine. */
class CloudImagesTest extends OperationsTestCase
{
    private array $sent = [];

    private array $kinds = [];

    private bool $up = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    private function cloud(bool $keep = true): void
    {
        config(['images.cloud' => 'demo-cloud', 'images.key' => '123456', 'images.secret' => 'qa-secret', 'images.folder' => 'nsubeb-test', 'images.keep_local' => $keep]);
    }

    /** A Cloudinary that keeps what it is sent and gives it back at the signed address. */
    private function fakeCloud(): void
    {
        Http::fake(function (Request $r) {
            $url = $r->url();
            if (preg_match('~^https://api\.cloudinary\.com/v1_1/demo-cloud/(image|raw)/upload~', $url, $kind)) {
                if (! $this->up) {
                    return Http::response(['error' => ['message' => 'down']], 500);
                }
                $parts = collect($r->data())->keyBy('name');
                $this->sent[] = $parts;
                $id = $parts['public_id']['contents'];
                cache()->put("fake:$id", $parts['file']['contents']);

                $this->kinds[] = $kind[1];

                return Http::response(['public_id' => $id, 'version' => 1700000001, 'bytes' => strlen($parts['file']['contents'])] + ($kind[1] === 'image' ? ['format' => 'jpg'] : []));
            }
            if (preg_match('~^https://api\.cloudinary\.com/v1_1/demo-cloud/(image|raw)/destroy~', $url)) {
                $this->sent[] = collect($r->data())->keyBy('name');

                return Http::response(['result' => 'ok']);
            }
            if (preg_match('~^https://res\.cloudinary\.com/demo-cloud/image/authenticated/s--([A-Za-z0-9_-]{8})--/v1700000001/(.+)\.jpg$~', $url, $m)) {
                $good = substr(strtr(base64_encode(sha1("$m[2].jpg".'qa-secret', true)), '+/', '-_'), 0, 8);

                return $m[1] === $good && cache()->has("fake:$m[2]") ? Http::response(cache()->get("fake:$m[2]")) : Http::response('', 401);
            }

            if (preg_match('~^https://res\.cloudinary\.com/demo-cloud/raw/authenticated/s--([A-Za-z0-9_-]{8})--/v1700000001/(.+)$~', $url, $m)) {
                $good = substr(strtr(base64_encode(sha1($m[2].'qa-secret', true)), '+/', '-_'), 0, 8);

                return $m[1] === $good && cache()->has("fake:$m[2]") ? Http::response(cache()->get("fake:$m[2]")) : Http::response('', 401);
            }

            return Http::response('', 404);
        });
    }

    public function test_without_cloudinary_pictures_stay_on_the_disk(): void
    {
        $this->assertFalse(Images::ready());
        $this->assertTrue(Images::put('registry/a.jpg', 'bytes-a'));
        Storage::disk('local')->assertExists('registry/a.jpg');
        $this->assertSame('bytes-a', Images::get('registry/a.jpg'));
        $this->assertSame(0, DB::table('cloud_images')->count());
    }

    public function test_a_picture_goes_up_signed_and_comes_back_through_the_server(): void
    {
        $this->cloud();
        $this->fakeCloud();
        $this->assertTrue(Images::put('registry/b.jpg', 'bytes-b'));

        $p = $this->sent[0];
        $this->assertSame('nsubeb-test/registry/b', $p['public_id']['contents']);
        $this->assertSame('authenticated', $p['type']['contents']);
        $this->assertSame('123456', $p['api_key']['contents']);
        $t = $p['timestamp']['contents'];
        $this->assertSame(sha1("invalidate=true&overwrite=true&public_id=nsubeb-test/registry/b&timestamp=$t&type=authenticated".'qa-secret'), $p['signature']['contents']);
        $this->assertArrayNotHasKey('qa-secret', $p->all());

        $row = DB::table('cloud_images')->where('path', 'registry/b.jpg')->first();
        $this->assertSame('demo-cloud', $row->cloud);
        $this->assertSame(hash('sha256', 'bytes-b'), $row->sha);
        Storage::disk('local')->assertExists('registry/b.jpg');

        Storage::disk('local')->delete('registry/b.jpg');
        $this->assertSame('bytes-b', Images::get('registry/b.jpg'), 'read from Cloudinary, not the disk');
        $this->assertTrue(Images::exists('registry/b.jpg'));
        $calls = count(Http::recorded());
        Images::get('registry/b.jpg');
        $this->assertSame($calls, count(Http::recorded()), 'the second read comes from the cache');
    }

    public function test_without_keeping_a_copy_the_disk_is_emptied_and_a_failed_upload_stays_on_the_disk(): void
    {
        $this->cloud(false);
        $this->fakeCloud();
        Storage::disk('local')->put('units/c.jpg', 'old');
        Images::put('units/c.jpg', 'bytes-c');
        Storage::disk('local')->assertMissing('units/c.jpg');
        $this->assertSame('bytes-c', Images::get('units/c.jpg'));

        $this->up = false;
        $this->assertTrue(Images::put('units/d.jpg', 'bytes-d'));
        Storage::disk('local')->assertExists('units/d.jpg');
        $this->assertNull(DB::table('cloud_images')->where('path', 'units/d.jpg')->first());
    }

    public function test_delete_removes_it_from_cloudinary(): void
    {
        $this->cloud();
        $this->fakeCloud();
        Images::put('mail/e', 'bytes-e');
        Images::delete('mail/e');
        $last = end($this->sent);
        $this->assertSame('nsubeb-test/mail/e', $last['public_id']['contents']);
        $this->assertSame(0, DB::table('cloud_images')->where('path', 'mail/e')->count());
        $this->assertFalse(Images::exists('mail/e'));
    }

    public function test_private_pictures_and_every_other_file_go_to_cloudinary(): void
    {
        $this->cloud(false);
        $this->fakeCloud();
        $png = imagecreatetruecolor(20, 10);
        ob_start();
        imagepng($png);
        $id = PrivateFiles::image(ob_get_clean(), 'question', \App\Standards::hq(), 'diagram.png');
        Storage::disk('local')->assertMissing("files/$id");
        $this->assertNotSame('', PrivateFiles::bytes($id));
        $this->assertSame((int) 1, DB::table('cloud_images')->where('path', "files/$id")->count());

        // A PDF or any other file goes up as a raw file and comes back through the server (owner decision, 26 December 2026).
        $text = PrivateFiles::text('%PDF-1.4 a lesson %%EOF', 'lesson', \App\Standards::hq(), 'lesson.pdf', 'application/pdf');
        Storage::disk('local')->assertMissing("files/$text");
        $this->assertSame('', DB::table('cloud_images')->where('path', "files/$text")->value('format'));
        $this->assertSame('%PDF-1.4 a lesson %%EOF', PrivateFiles::bytes($text));
        $this->assertSame(['image', 'raw'], $this->kinds);
    }

    public function test_the_command_sends_and_checks_the_pictures_on_the_disk(): void
    {
        Storage::disk('local')->put('registry/f.jpg', 'bytes-f');
        Storage::disk('local')->put('branding/g.png', 'bytes-g');
        Storage::disk('local')->put('registry/notes.txt', 'not a picture');
        Storage::disk('local')->put('library/book-1', '%PDF-1.4 book %%EOF');
        $this->assertSame(1, Artisan::call('nsubeb:images-to-cloud'), 'refuses without the settings');

        $this->cloud();
        $this->fakeCloud();
        $this->assertSame(0, Artisan::call('nsubeb:images-to-cloud', ['--remove-local' => true]));
        $out = Artisan::output();
        $this->assertStringContainsString('3 sent and checked, 0 failed, 3 disk copies removed', $out);
        Storage::disk('local')->assertMissing('library/book-1');
        $this->assertSame('%PDF-1.4 book %%EOF', Images::get('library/book-1'));
        Storage::disk('local')->assertMissing('registry/f.jpg');
        Storage::disk('local')->assertExists('registry/notes.txt');
        $this->assertSame('bytes-f', Images::get('registry/f.jpg'));

        $this->assertSame(0, Artisan::call('nsubeb:images-to-cloud'));
        $this->assertStringContainsString('0 not yet in Cloudinary', Artisan::output());
    }
}
