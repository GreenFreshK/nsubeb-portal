<?php

namespace App\Http;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Work that was done without internet and is sent later. It goes to the same address, with the same checks, as work done
 * online. It carries a key: the same key is taken once, however often a weak connection makes the device send it again.
 * The answer is JSON, so the device can tell the person what happened.
 */
class OfflineReplay
{
    public function handle($request, $next)
    {
        $key = $request->header('X-Offline-Key');
        if (! $key || ! $request->isMethod('post') || ! $request->user()) {
            return $next($request);
        }
        abort_unless(Str::isUuid($key), 422);
        $user = (int) $request->user()->id;
        // Another person has signed in on this device meanwhile: the work waits for its owner.
        if ((int) $request->header('X-Offline-User') !== $user) {
            return response()->json(['message' => 'This work belongs to another account.'], 409);
        }
        $name = "offline-$user-".substr(sha1($key), 0, 24);
        abort_unless((int) DB::selectOne('select get_lock(?, 10) as ok', [$name])->ok === 1, 503);
        try {
            $done = DB::table('offline_receipts')->where(['user_id' => $user, 'key' => $key])->value('reply');
            if ($done !== null) {
                return response()->json(json_decode($done, true) + ['again' => true]);
            }
            $request->headers->set('Accept', 'application/json');
            $response = $next($request);
            $session = $request->session();
            if ($response->getStatusCode() >= 400) {
                return $response;
            }
            if ($session->has('errors')) {
                $words = $session->get('errors')->first();
                $session->forget(['errors', '_old_input']);

                return response()->json(['message' => $words], 422);
            }
            $to = $response->isRedirection() ? parse_url((string) $response->headers->get('Location')) : [];
            $reply = ['ok' => true, 'message' => $session->get('status'), 'to' => isset($to['path']) ? $to['path'].(isset($to['query']) ? "?$to[query]" : '') : null];
            $session->forget('status');
            DB::table('offline_receipts')->insert(['user_id' => $user, 'key' => $key, 'path' => Str::limit($request->path(), 157), 'reply' => json_encode($reply), 'created_at' => now()]);

            return response()->json($reply);
        } finally {
            DB::select('select release_lock(?)', [$name]);
        }
    }
}
