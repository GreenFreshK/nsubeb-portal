<?php

namespace App;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Turns a picture or rough text into lines for a person to check: mark sheets and question papers. It works with
 * whichever service is in use (App\Ai), sends only what was uploaded, keeps a daily limit for each user, and records
 * who used it, when and how large the upload was. The key, the pictures and the answers are never written to a log.
 */
class AiExtractor
{
    public static function on(): bool
    {
        return Ai::active() !== null;
    }

    /** The answer as an array. $images are JPEG bytes. Throws words the user can act on. */
    public static function read(string $event, int $unit, string $prompt, array $images, string $unread): array
    {
        $e = app(Education::class);
        $ai = Ai::active();
        $e->check((bool) $ai, 'No AI service is switched on.');
        $daily = Ops::policy($unit, 'ai_pages_daily');
        $e->check(RateLimiter::attempt('ai-pages:'.auth()->id(), $daily, fn () => true, 86400), "You have reached today's limit of $daily AI pages. Continue tomorrow, or type it.");
        if (PHP_SAPI !== 'cli') {
            set_time_limit(180);
        }
        $size = array_sum(array_map('strlen', $images)) ?: strlen($prompt);
        $data = null;
        try {
            $data = Ai::json(Ai::read($ai, $prompt, $images));
        } finally {
            Registry::audit($event, ['unit' => $unit, 'service' => $ai->code, 'model' => $ai->model, 'size' => $size, 'pages' => count($images), 'read' => is_array($data)]);
        }
        $e->check(is_array($data), $unread);

        return $data;
    }

    /** A photo, or the photos inside a scanned PDF, as JPEG bytes. At most $pages. */
    public static function pages($file, int $pages = 3): array
    {
        $e = app(Education::class);
        $bytes = (string) file_get_contents($file->getRealPath());
        $found = [$bytes];
        if (str_starts_with($bytes, '%PDF-')) {
            // A scanned PDF holds each page as one JPEG picture. Nothing else in the file is used.
            $found = [];
            for ($at = 0; ($from = strpos($bytes, "\xFF\xD8\xFF", $at)) !== false && count($found) < 40; $at = $end) {
                $end = strpos($bytes, 'endstream', $from) ?: strlen($bytes);
                $found[] = substr($bytes, $from, $end - $from);
            }
            $found = array_values(array_filter($found, fn ($b) => ($i = @getimagesizefromstring($b)) && $i[0] >= 600 && $i[1] >= 600));
            $e->check((bool) $found, 'No scanned page was found in this PDF. Take a photo of the sheet and upload that.');
        }
        $out = [];
        foreach (array_slice($found, 0, $pages) as $b) {
            $i = @getimagesizefromstring($b);
            $e->check($i && in_array($i['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) && $i[0] >= 400 && $i[1] >= 300 && $i[0] <= 9000 && $i[1] <= 9000, 'Use a clear photo (JPG, PNG or WebP) or a scanned PDF.');
            try {
                $out[] = (string) \Intervention\Image\ImageManager::gd()->read($b)->scaleDown(2200, 2200)->toJpeg(85);
            } catch (\Throwable) {
                $e->check(false, 'The photo could not be opened. Take it again.');
            }
        }

        return $out;
    }
}
