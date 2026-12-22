<?php

namespace App\Console\Commands;

use App\Education;
use App\Models\User;
use App\Seeding\LearningSeed;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Gets one learner of the development copy ready to try practice, a graded examination and the report sheet. */
class DemoLearner extends Command
{
    protected $signature = 'nsubeb:demo-learner {id : The learner\'s user ID, such as STU/2026/AKW-API/00011}';

    protected $description = 'Sample questions, marks and two open examinations for one learner (development only)';

    public function handle(): int
    {
        if ($why = DemoSeed::guardEnvironment()) {
            $this->error($why);

            return 1;
        }
        $person = DB::table('people')->where(['kind' => 'learner', 'identifier' => strtoupper(trim($this->argument('id')))])->whereNull('archived_at')->first();
        $hq = User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->first();
        if (! $person || ! $hq) {
            $this->error($person ? 'Run nsubeb:demo-seed first.' : 'No learner has this user ID.');

            return 1;
        }
        try {
            $out = DB::transaction(fn () => (new LearningSeed($hq, function (User $u) {
                auth()->setUser($u->fresh());
                app(Education::class)->beginChunk();
            }))->learner($person));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return 1;
        } finally {
            auth()->forgetUser();
        }
        $this->info("$person->first_name $person->surname, {$out['class']->name}");
        $this->line("Report sheet: /results/card?sheet={$out['sheet']}&person=$person->id&format=html");
        $this->line('Class teacher: '.($out['teacher']->username ?? $out['teacher']->email).'. Head: '.($out['head']->username ?? $out['head']->email));
        foreach ($out['tests'] as $id => $title) {
            $this->line("Examination $id: $title");
        }

        return 0;
    }
}
