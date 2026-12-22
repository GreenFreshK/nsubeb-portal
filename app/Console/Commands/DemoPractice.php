<?php

namespace App\Console\Commands;

use App\Education;
use App\Models\User;
use App\Seeding\PracticeSeed;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sample CBT practice for every class of the real schools, and sample people of one school who can sign in to try
 * it (owner request, 21 December 2026). Development only. Passwords are never printed here: they are on the login
 * cards of the school (Staff logins, Learner logins).
 */
class DemoPractice extends Command
{
    protected $signature = 'nsubeb:demo-practice';

    protected $description = 'Sample practice questions and tests for every class of the real schools (development only)';

    public function handle(): int
    {
        if ($why = DemoSeed::guardEnvironment()) {
            $this->error($why);

            return 1;
        }
        $hq = User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->first();
        $reviewer = User::where('email', 'hq.officer2'.DemoSeed::DOMAIN)->first();
        if (! $hq || ! $reviewer) {
            $this->error('The headquarters accounts hq.admin and hq.officer2 are needed.');

            return 1;
        }
        $as = function (User $u) {
            auth()->setUser($u->fresh());
            app(Education::class)->beginChunk();
        };
        try {
            [$made, $who, $school] = DB::transaction(function () use ($hq, $reviewer, $as) {
                $seed = new PracticeSeed($hq, $reviewer, $as);
                $made = $seed->run();
                $school = PracticeSeed::school();

                return [$made, $seed->people($school), $school];
            });
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return 1;
        } finally {
            auth()->forgetUser();
        }
        $this->info("Practice in {$made['term']} {$made['session']}: {$made['questions']} new questions, {$made['tests']} new tests; {$made['subjects']} class subjects added.");
        $this->line("Sample people of $school->name ($school->code) who can sign in:");
        foreach (['head' => 'Head teacher', 'teacher' => "Class teacher of {$who['class']}", 'learner' => "Learner in {$who['class']}"] as $k => $label) {
            $p = DB::table('people as p')->join('users as u', 'u.id', 'p.user_id')->where('p.id', $who[$k])->first(['p.first_name', 'p.surname', 'u.username']);
            $this->line("  $label: $p->first_name $p->surname, user ID $p->username");
        }
        $this->line('Their first passwords are on the login cards: Staff logins and Learner logins, for this school.');

        return 0;
    }
}
