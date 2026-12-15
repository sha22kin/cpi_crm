<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * crm_tombstones tell open pages which records were deleted. Pages older than
 * the oldest kept marker simply reload everything (`/api/changes` answers
 * "full"), so markers older than the newest N revisions can go.
 */
class PruneTombstones extends Command
{
    protected $signature = 'cpi:prune-tombstones {--keep=5000 : Keep markers of the last N revisions}';

    protected $description = 'Remove old deletion markers used for live updates';

    public function handle(): int
    {
        $current = (int) DB::table('crm_meta')->where('meta_key', 'revision')->value('value');
        $limit = $current - max(100, (int) $this->option('keep'));
        if ($limit <= 0) {
            $this->info('Nothing to prune.');

            return self::SUCCESS;
        }
        $deleted = DB::table('crm_tombstones')->where('revision', '<=', $limit)->delete();
        DB::table('crm_meta')->updateOrInsert(['meta_key' => 'tombstones_pruned_to'], ['value' => $limit]);
        $this->info("Removed $deleted old markers (revision ≤ $limit).");

        return self::SUCCESS;
    }
}
