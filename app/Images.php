<?php

namespace App;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Where every picture of the portal is kept: Cloudinary when it is set up in .env, otherwise this server's disk
 * (owner decision, 22 December 2026). Pictures go up as "authenticated" assets, so no address opens them without a
 * signature made with the secret. The browser never gets a Cloudinary address: each module still serves its pictures
 * after its own access check, and this class fetches the bytes on the server. A path is the portal's own name for a
 * picture, as on the disk (for example registry/<uuid>.jpg).
 */
class Images
{
    const API = 'https://api.cloudinary.com/v1_1/';

    const CDN = 'https://res.cloudinary.com/';

    /** How long a fetched picture is kept in the cache. A changed picture gets a new version, so a new cache key. */
    const CACHE_SECONDS = 86400;

    public static function set(string $key): mixed
    {
        return config("images.$key");
    }

    public static function ready(): bool
    {
        return (string) self::set('cloud') !== '' && (string) self::set('key') !== '' && (string) self::set('secret') !== '';
    }

    public static function cloud(): string
    {
        return preg_replace('/[^a-z0-9_-]/i', '', (string) self::set('cloud'));
    }

    /** Saves a picture. With Cloudinary not answering, it is kept on the disk and sent up later by nsubeb:images-to-cloud. */
    public static function put(string $path, string $bytes): bool
    {
        if (self::ready()) {
            try {
                self::upload($path, $bytes);
                if (self::set('keep_local')) {
                    Storage::disk('local')->put($path, $bytes);
                } elseif (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }

                return true;
            } catch (\Throwable $e) {
                Log::warning('Cloudinary upload failed; the picture is kept on the disk.', ['path' => $path, 'error' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }

        return Storage::disk('local')->put($path, $bytes);
    }

    public static function get(string $path): ?string
    {
        if ($row = self::row($path)) {
            $bytes = Cache::remember('cloud-image:'.sha1("$row->cloud|$row->public_id|$row->version"), self::CACHE_SECONDS, function () use ($row) {
                $r = Http::timeout(20)->get(self::url($row));

                return $r->successful() && strlen($r->body()) > 0 ? $r->body() : null;
            });
            if ($bytes !== null) {
                return $bytes;
            }
            Log::warning('Cloudinary did not give back a picture; trying the disk.', ['path' => $path]);
        }

        return Storage::disk('local')->exists($path) ? Storage::disk('local')->get($path) : null;
    }

    public static function exists(string $path): bool
    {
        return self::row($path) !== null || Storage::disk('local')->exists($path);
    }

    public static function delete(string $path): void
    {
        foreach (DB::table('cloud_images')->where('path', $path)->get() as $row) {
            if (self::ready() && $row->cloud === self::cloud()) {
                try {
                    self::call('destroy', ['public_id' => $row->public_id, 'type' => 'authenticated', 'invalidate' => 'true']);
                } catch (\Throwable $e) {
                    Log::warning('Cloudinary could not delete a picture.', ['path' => $path, 'error' => mb_substr($e->getMessage(), 0, 300)]);
                }
            }
            DB::table('cloud_images')->where('id', $row->id)->delete();
        }
        Storage::disk('local')->delete($path);
    }

    /** Sends one picture up and records it. Returns the row. */
    public static function upload(string $path, string $bytes): object
    {
        $public = trim(preg_replace('~[^A-Za-z0-9/_-]~', '-', trim((string) self::set('folder'), '/').'/'.preg_replace('/\.(jpe?g|png|webp|gif)$/i', '', $path)), '/');
        $r = self::call('upload', ['public_id' => $public, 'type' => 'authenticated', 'overwrite' => 'true', 'invalidate' => 'true'], $bytes);
        $row = ['path' => $path, 'cloud' => self::cloud(), 'public_id' => (string) $r['public_id'], 'version' => (int) $r['version'], 'format' => preg_replace('/[^a-z0-9]/', '', strtolower((string) $r['format'])),
            'bytes' => (int) ($r['bytes'] ?? strlen($bytes)), 'sha' => hash('sha256', $bytes), 'created_at' => now()];
        DB::table('cloud_images')->updateOrInsert(['path' => $path, 'cloud' => $row['cloud']], $row);

        return (object) $row;
    }

    /** A signed delivery address (cloudinary.com/documentation/control_access_to_media#signed_delivery_urls). */
    public static function url(object $row): string
    {
        $source = $row->public_id.'.'.$row->format;
        $signature = substr(strtr(base64_encode(sha1($source.self::set('secret'), true)), '+/', '-_'), 0, 8);

        return self::CDN.self::cloud()."/image/authenticated/s--$signature--/v$row->version/$source";
    }

    /** A signed call to the upload API (cloudinary.com/documentation/authentication_signatures). */
    private static function call(string $action, array $params, ?string $bytes = null): array
    {
        $params['timestamp'] = time();
        ksort($params);
        $params['signature'] = sha1(urldecode(http_build_query($params)).self::set('secret'));
        $params['api_key'] = (string) self::set('key');
        $request = Http::timeout(60)->asMultipart();
        if ($bytes !== null) {
            $request = $request->attach('file', $bytes, 'picture');
        }
        $r = $request->post(self::API.self::cloud()."/image/$action", $params);
        if (! $r->successful() || ($action === 'upload' && ! $r->json('public_id'))) {
            throw new \RuntimeException("Cloudinary $action failed: HTTP ".$r->status().' '.mb_substr((string) $r->json('error.message'), 0, 200));
        }

        return (array) $r->json();
    }

    private static function row(string $path): ?object
    {
        return self::ready() ? DB::table('cloud_images')->where(['path' => $path, 'cloud' => self::cloud()])->first() : null;
    }
}
