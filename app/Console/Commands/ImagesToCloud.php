<?php

namespace App\Console\Commands;

use App\Images;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Sends the pictures and files still on this server's disk to the Cloudinary account in .env, and checks each one by fetching it
 * back and comparing its fingerprint. Run it again after changing to another account: it sends what that account lacks.
 * With --remove-local the disk copy of a checked picture is deleted; without it nothing on the disk changes.
 */
class ImagesToCloud extends Command
{
    protected $signature = 'nsubeb:images-to-cloud {--dry-run : Only count} {--remove-local : Delete the disk copy of each checked picture}';

    protected $description = 'Send the pictures and files on the disk to Cloudinary and check them';

    public function handle(): int
    {
        if (! Images::ready()) {
            $this->error('Cloudinary is not set up: fill CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY and CLOUDINARY_API_SECRET in .env, then run php artisan config:clear.');

            return 1;
        }
        $disk = Storage::disk('local');
        $paths = collect()
            ->merge(collect($disk->files('registry'))->filter(fn ($p) => str_ends_with($p, '.jpg')))
            ->merge(collect($disk->files('units'))->filter(fn ($p) => str_ends_with($p, '.jpg')))
            ->merge(collect($disk->files('branding'))->filter(fn ($p) => str_ends_with($p, '.png')))
            ->merge($disk->files('website'))
            ->merge(collect($disk->files('mail'))->filter(fn ($p) => str_starts_with(basename($p), 'logo-') || DB::table('mail_images')->where('id', basename($p))->exists()))
            // Every private file (PDFs, documents and sound as well as pictures), and the files of the e-library, lesson notes and
            // inspections (owner decision, 26 December 2026: nothing stays on the server).
            ->merge(DB::table('private_files')->pluck('id')->map(fn ($id) => "files/$id")->filter(fn ($p) => $disk->exists($p)))
            ->merge($disk->files('library'))->merge($disk->files('lessons'))->merge($disk->files('inspections'))
            ->unique()->values();
        $done = DB::table('cloud_images')->where('cloud', Images::cloud())->pluck('path')->flip();
        $todo = $paths->reject(fn ($p) => $done->has($p))->values();
        $this->line($paths->count().' picture(s) on the disk; '.$todo->count().' not yet in Cloudinary account '.Images::cloud().'.');
        if ($this->option('dry-run')) {
            return 0;
        }
        [$sent, $failed, $removed] = [0, 0, 0];
        foreach ($todo as $i => $path) {
            try {
                $bytes = $disk->get($path);
                $row = Images::upload($path, $bytes);
                $back = Http::timeout(30)->get(Images::url($row));
                if (! $back->successful() || hash('sha256', $back->body()) !== hash('sha256', $bytes)) {
                    throw new \RuntimeException('the copy in Cloudinary does not match (HTTP '.$back->status().')');
                }
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("$path: ".mb_substr($e->getMessage(), 0, 200));
            }
            ($i + 1) % 50 === 0 && $this->line(($i + 1).' done');
        }
        if ($this->option('remove-local')) {
            foreach (DB::table('cloud_images')->where('cloud', Images::cloud())->get() as $row) {
                if ($disk->exists($row->path) && hash('sha256', $disk->get($row->path)) === $row->sha) {
                    $disk->delete($row->path);
                    $removed++;
                }
            }
        }
        $this->info("$sent sent and checked, $failed failed".($this->option('remove-local') ? ", $removed disk copies removed" : '').'.');

        return $failed ? 1 : 0;
    }
}
