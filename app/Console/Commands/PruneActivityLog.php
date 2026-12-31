<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneActivityLog extends Command
{
    protected $signature = 'cpi:prune-activity {--days= : Keep this many days (default CRM_ACTIVITY_DAYS)}';

    protected $description = 'Delete activity log entries older than the kept period';

    public function handle(): int
    {
        $days = max(30, (int) ($this->option('days') ?? config('crm.activity_days')));
        $n = DB::table('activity_log')->where('created_at', '<', now()->subDays($days))->delete();
        DB::table('login_devices')->where('last_seen_at', '<', now()->subDays(400))->delete();
        $this->info("Deleted $n entries older than $days days.");

        return self::SUCCESS;
    }
}
