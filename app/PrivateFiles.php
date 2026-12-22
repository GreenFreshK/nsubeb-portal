<?php

namespace App;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * One private store for question pictures, lesson files, teaching evidence and scanned mark sheets. Pictures are drawn
 * again on upload, so nothing hidden in them survives. Files are never reachable by address alone: each module serves
 * its own files after its own access check, with send(). Pictures are kept through App\Images.
 */
class PrivateFiles
{
    private static function store(string $bytes, string $purpose, int $unit, string $name, string $mime, ?string $alt): string
    {
        $id = (string) Str::uuid();
        // Pictures go to Cloudinary when it is set up (App\Images); other files stay on the disk.
        abort_unless(str_starts_with($mime, 'image/') ? Images::put("files/$id", $bytes) : Storage::disk('local')->put("files/$id", $bytes), 500);
        DB::table('private_files')->insert(['id' => $id, 'purpose' => $purpose, 'unit_id' => $unit, 'name' => Str::limit(trim(preg_replace('/[^\w .()-]/', '', $name)) ?: 'file', 150, ''), 'mime' => $mime, 'size' => strlen($bytes),
            'sha' => hash('sha256', $bytes), 'alt' => $alt === null ? null : mb_substr($alt, 0, 200), 'officer' => auth()->id(), 'created_at' => now()]);

        return $id;
    }

    /** A picture (file or bytes), checked by opening it and saved as PNG or JPEG at most $side pixels wide or high. */
    public static function image($source, string $purpose, int $unit, string $name, ?string $alt = null, int $side = 1600): string
    {
        $bytes = $source instanceof UploadedFile ? (string) file_get_contents($source->getRealPath()) : $source;
        $e = app(Education::class);
        $info = @getimagesizefromstring($bytes);
        $e->check($info && in_array($info['mime'], ['image/png', 'image/jpeg', 'image/webp'], true), 'Use a PNG, JPEG or WebP picture.');
        $e->check($info[0] <= 9000 && $info[1] <= 9000 && $info[0] * $info[1] <= 40000000, 'The picture is too large. Make it smaller first.');
        try {
            $image = \Intervention\Image\ImageManager::gd()->read($bytes)->scaleDown($side, $side);
            $png = $info['mime'] !== 'image/jpeg';
            $out = (string) ($png ? $image->toPng() : $image->toJpeg(85));
        } catch (\Throwable) {
            $e->check(false, 'The picture could not be opened.');
        }

        return self::store($out, $purpose, $unit, $name, $png ? 'image/png' : 'image/jpeg', $alt);
    }

    /** A PDF without scripts, attachments or encryption. */
    public static function pdf(UploadedFile $file, string $purpose, int $unit, int $kb = 8192): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $e = app(Education::class);
        $e->check(strlen($bytes) <= $kb * 1024, 'The PDF is larger than '.round($kb / 1024).' MB.');
        $e->check(str_starts_with($bytes, '%PDF-') && str_contains(substr($bytes, -1024), '%%EOF') && $file->getMimeType() === 'application/pdf', 'The file is not a PDF.');
        $e->check(! preg_match('~/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|Encrypt)\b~i', $bytes), 'This PDF has a script, an attachment or a password. Save a plain copy and upload that.');

        return self::store($bytes, $purpose, $unit, $file->getClientOriginalName(), 'application/pdf', null);
    }

    /** A voice note, recognised by its first bytes and not by its name. */
    public static function audio(UploadedFile $file, string $purpose, int $unit, int $kb): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $e = app(Education::class);
        $e->check(strlen($bytes) <= $kb * 1024, 'The voice note is too long.');
        $mime = match (true) {
            str_starts_with($bytes, "\x1A\x45\xDF\xA3") => 'audio/webm',
            str_starts_with($bytes, 'OggS') => 'audio/ogg',
            substr($bytes, 4, 4) === 'ftyp' => 'audio/mp4',
            default => null,
        };
        $e->check($mime !== null, 'The voice note could not be read. Record it again.');

        return self::store($bytes, $purpose, $unit, 'voice', $mime, null);
    }

    public static function text(string $text, string $purpose, int $unit, string $name, string $mime): string
    {
        return self::store($text, $purpose, $unit, $name, $mime, null);
    }

    public static function find(?string $id, string $purpose): object
    {
        $f = $id ? DB::table('private_files')->where(['id' => $id, 'purpose' => $purpose])->first() : null;
        abort_unless($f && Images::exists("files/$f->id"), 404);

        return $f;
    }

    public static function bytes(string $id): string
    {
        return (string) Images::get("files/$id");
    }

    /** The caller has checked that this user may see it. */
    public static function send(object $f, bool $inline = true)
    {
        $inline = $inline && $f->mime !== 'application/pdf';

        return response(self::bytes($f->id), 200, ['Content-Type' => $f->mime, 'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$f->name.'"', 'X-Content-Type-Options' => 'nosniff']);
    }
}
