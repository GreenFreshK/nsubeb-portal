<?php

use App\Models\User;
use App\Models\WebEntry;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = DB::selectOne('select database() as db, @@datadir as dir, @@port as port');
if (! app()->environment('local') || $db->db !== 'nsubebdev' || realpath($db->dir) !== realpath(storage_path('phase5-db')) || $db->port != 3387) {
    exit(2);
}
$cms = app(App\Publishing::class);
$slug = 'phase-five-persistence-qa';
$entry = WebEntry::whereSlug($slug)->first();
if ($argv[1] === 'publish') {
    auth()->setUser(User::whereEmail('platform@example.invalid')->firstOrFail());
    if ($entry) {
        exit(3);
    }
    $entry = $cms->save(['type' => 'branding', 'slug' => $slug, 'title' => 'Persistence fixture', 'forest' => '#123456', 'footer' => 'Restart QA', 'featured' => true], null);
    $cms->transition($entry->id, 'submit', $entry->lock_version, null);
    auth()->setUser(User::whereEmail('hq@example.invalid')->firstOrFail());
    foreach (['approve', 'publish'] as $action) {
        $cms->transition($entry->id, $action, $entry->refresh()->lock_version, null);
    }
} elseif ($argv[1] === 'check') {
    if (! str_contains(app(App\Http\Website::class)->theme()->getContent(), '#123456')) {
        exit(4);
    }
    echo "Persisted across processes\n";
} elseif ($argv[1] === 'retire') {
    auth()->setUser(User::whereEmail('platform@example.invalid')->firstOrFail());
    foreach (['unpublish', 'archive'] as $action) {
        $cms->transition($entry->id, $action, $entry->refresh()->lock_version, 'Synthetic check finished');
    }
}
