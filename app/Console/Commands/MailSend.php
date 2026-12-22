<?php

namespace App\Console\Commands;

use App\Mailer;
use App\StaffEmail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sends the emails that are still waiting. A cron job runs it every minute, so a long list goes out also when the
 * officer closes the page. With --addresses it gives Board addresses to staff who have none.
 */
class MailSend extends Command
{
    protected $signature = 'nsubeb:mail-send {--addresses : Give Board email addresses to staff without one}';

    protected $description = 'Send waiting emails to staff through Brevo';

    public function handle(): int
    {
        if ($this->option('addresses')) {
            $this->info(DB::transaction(fn () => StaffEmail::backfill()).' addresses made.');

            return 0;
        }
        $why = Mailer::pump(null, 50);
        $why && $this->line($why);

        return 0;
    }
}
