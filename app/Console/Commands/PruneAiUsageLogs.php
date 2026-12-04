<?php

namespace App\Console\Commands;

use App\Models\AiUsageLog;
use Illuminate\Console\Command;

class PruneAiUsageLogs extends Command
{
    protected $signature = 'ai:prune-usage {--days=30 : Retention window in days}';

    protected $description = 'Delete AI usage logs older than the retention window';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = AiUsageLog::withoutGlobalScopes()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info("Pruned {$deleted} AI usage log(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
