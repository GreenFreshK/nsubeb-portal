<?php

namespace App\Console\Commands;

use App\Registry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Go-live step (PRODUCTION_READINESS_REGISTER.md): retires every sample-tagged person (people.extra.sample = true)
 * and disables the sample logins linked to them. It touches nothing that is not sample-tagged and deletes nothing:
 * people are archived, open enrolments and postings are closed, current placements end, linked users are disabled.
 * Runs only against nsubebdev or nsubebtest on the dedicated server (same guard as nsubeb:demo-seed).
 */
class SamplePurge extends Command
{
    protected $signature = 'nsubeb:sample-purge {--dry-run : Show what would change without writing}';

    protected $description = 'Retire sample-tagged people and their logins (dev/test only; never touches real records)';

    public function handle(): int
    {
        if ($why = DemoSeed::guardEnvironment()) {
            $this->error($why);

            return 1;
        }
        $people = DB::table('people')->where('extra', 'like', '%"sample":true%')->whereNull('archived_at')->get(['id', 'user_id', 'extra']);
        // Defence in depth: decode each row and keep only those whose JSON really carries sample = true.
        $people = $people->filter(fn ($p) => (json_decode($p->extra ?? '{}', true)['sample'] ?? null) === true);
        $ids = $people->pluck('id');
        $users = $people->pluck('user_id')->filter()->unique()->values();
        $plan = ['people' => $ids->count(), 'users' => $users->count(), 'enrolments' => DB::table('enrolments')->whereIn('person_id', $ids)->whereNull('closed_on')->count(),
            'postings' => DB::table('postings')->whereIn('person_id', $ids)->where('current', 1)->count(), 'placements' => DB::table('placements')->whereIn('person_id', $ids)->where('current', 1)->count()];
        $this->table(['Sample record', 'To retire'], collect($plan)->map(fn ($v, $k) => [$k, $v])->values()->all());
        if ($this->option('dry-run') || $ids->isEmpty()) {
            return 0;
        }
        DB::transaction(function () use ($ids, $users, $plan) {
            $today = today()->toDateString();
            DB::table('enrolments')->whereIn('person_id', $ids)->whereNull('closed_on')->update(['closed_on' => $today]);
            DB::table('postings')->whereIn('person_id', $ids)->where('current', 1)->update(['current' => null, 'ends' => $today]);
            DB::table('placements')->whereIn('person_id', $ids)->where('current', 1)->update(['current' => null, 'ends' => $today]);
            DB::table('teaching')->whereIn('person_id', $ids)->whereNull('ended')->update(['ended' => $today, 'slot' => null]);
            DB::table('people')->whereIn('id', $ids)->update(['archived_at' => now()]);
            DB::table('users')->whereIn('id', $users)->update(['active' => 0, 'remember_token' => null]);
            Registry::audit('sample.purged', $plan);
        });
        $this->info('Sample people retired. Run nsubeb:demo-seed to recreate them in development.');

        return 0;
    }
}
