<?php

namespace App;

use Illuminate\Support\Facades\Http;

/**
 * Bunny Stream, where lesson videos are kept (docs.bunny.net). Settings come only from .env. The API key never leaves
 * the server: the browser gets a signature that is good for one video and one hour.
 */
class Bunny
{
    const API = 'https://video.bunnycdn.com';

    const UPLOAD_SECONDS = 3600;

    const PLAY_SECONDS = 14400;

    public static function set(string $key): string
    {
        return (string) config("video.$key");
    }

    public static function ready(): bool
    {
        return self::set('library') !== '' && self::set('key') !== '' && self::set('host') !== '' && self::set('token') !== '';
    }

    public static function host(): string
    {
        return preg_replace('~^https?://|/.*$|[^a-z0-9.-]~i', '', self::set('host'));
    }

    /** Makes an empty video and returns its id (bunny.net/docs/reference/video_createvideo). */
    public static function create(string $title): string
    {
        $r = Http::withHeaders(['AccessKey' => self::set('key'), 'Accept' => 'application/json'])->timeout(20)->post(self::API.'/library/'.self::set('library').'/videos', ['title' => $title]);
        app(Education::class)->check($r->successful() && preg_match('/^[0-9a-f-]{36}$/', (string) $r->json('guid')), 'The video storage did not answer. Try again in a few minutes.');

        return $r->json('guid');
    }

    /** What the browser needs to send the file itself (bunny.net/docs/reference/tus-resumable-uploads). */
    public static function upload(string $video): array
    {
        $ends = time() + self::UPLOAD_SECONDS;

        return ['endpoint' => self::API.'/tusupload', 'headers' => ['AuthorizationSignature' => hash('sha256', self::set('library').self::set('key').$ends.$video), 'AuthorizationExpire' => $ends, 'VideoId' => $video, 'LibraryId' => self::set('library')]];
    }

    /** The player of a ready video in the video storage, or null while the storage is not set up. Videos come only from
     * the video storage (owner decision, 26 December 2026). */
    public static function embed(?string $video, bool $autoplay = false): ?string
    {
        // Demonstration only (owner decision, 30 December 2026, while the Bunny library is reconnected): a video kept in
        // Cloudinary ("cld:<public id>") plays from there in a plain video player. Remove when Bunny works again.
        if ($video && self::direct($video)) {
            return \App\Images::ready() ? \App\Images::CDN.\App\Images::cloud().'/video/upload/'.substr($video, 4).'.mp4' : null;
        }

        return $video && self::ready() ? self::player($video, null, $autoplay) : null;
    }

    /** Is this a demonstration video kept in Cloudinary rather than Bunny? */
    public static function direct(?string $video): bool
    {
        return str_starts_with((string) $video, 'cld:');
    }

    /** A player address that stops working after a time (bunny.net/docs/stream-embed-token-authentication). */
    public static function player(string $video, ?int $now = null, bool $autoplay = false): string
    {
        $ends = ($now ?? time()) + self::PLAY_SECONDS;

        return 'https://player.mediadelivery.net/embed/'.rawurlencode(self::set('library')).'/'.rawurlencode($video).'?'.http_build_query(['token' => hash('sha256', self::set('token').$video.$ends), 'expires' => $ends, 'autoplay' => $autoplay ? 'true' : 'false', 'preload' => $autoplay ? 'true' : 'false']);
    }

    /** State and length of a video: [awaiting|processing|ready|failed, seconds]. */
    public static function look(string $video): array
    {
        $r = Http::withHeaders(['AccessKey' => self::set('key'), 'Accept' => 'application/json'])->timeout(20)->get(self::API.'/library/'.self::set('library').'/videos/'.$video);
        app(Education::class)->check($r->successful(), 'The video storage did not answer. Try again in a few minutes.');

        return [match ((int) $r->json('status')) {
            0 => 'awaiting', 4 => 'ready', 5, 6 => 'failed', default => 'processing'
        }, (int) $r->json('length')];
    }

    public static function captions(string $video, string $vtt): void
    {
        $r = Http::withHeaders(['AccessKey' => self::set('key'), 'Accept' => 'application/json'])->timeout(20)->post(self::API.'/library/'.self::set('library')."/videos/$video/captions/en", ['srclang' => 'en', 'label' => 'English', 'captionsFile' => base64_encode($vtt)]);
        app(Education::class)->check($r->successful(), 'The captions could not be sent to the video storage. Try again in a few minutes.');
    }

    /** Is a message really from Bunny? HMAC-SHA256 of the raw body with the library's read-only key (bunny.net/docs/stream-webhook). */
    public static function genuine(string $body, ?string $signature, ?string $version, ?string $algorithm): bool
    {
        $key = self::set('webhook');

        return $key !== '' && $version === 'v1' && strtolower((string) $algorithm) === 'hmac-sha256' && hash_equals(hash_hmac('sha256', $body, $key), strtolower((string) $signature));
    }

    /** Address of the MP4 copy of a video that a device may keep: the largest height up to $max, or null when there is none. */
    public static function mp4(string $video, int $max): ?string
    {
        $r = Http::withHeaders(['AccessKey' => self::set('key'), 'Accept' => 'application/json'])->timeout(20)->get(self::API.'/library/'.self::set('library').'/videos/'.rawurlencode($video));
        if (! $r->ok() || ! $r->json('hasMP4Fallback')) {
            return null;
        }
        $have = array_filter(array_map('intval', explode(',', (string) $r->json('availableResolutions'))), fn ($h) => $h >= 144 && $h <= 720);
        if (! $have) {
            return null;
        }
        $fit = array_filter($have, fn ($h) => $h <= $max) ?: [min($have)];

        return 'https://'.self::host().'/'.rawurlencode($video).'/play_'.max($fit).'p.mp4';
    }
}
