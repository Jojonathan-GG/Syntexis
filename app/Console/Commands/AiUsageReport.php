<?php

namespace App\Console\Commands;

use App\Models\AiUsageLog;
use App\Models\Organization;
use Illuminate\Console\Command;

class AiUsageReport extends Command
{
    protected $signature = 'ai:usage {--days=7 : Number of days to include}';

    protected $description = 'Report AI request volume and error rate per organization';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $since = now()->subDays($days);
        $reported = 0;

        foreach (Organization::query()->orderBy('name')->get() as $organization) {
            $logs = AiUsageLog::withoutGlobalScopes()
                ->where('organization_id', $organization->id)
                ->where('created_at', '>=', $since);

            $total = (clone $logs)->count();

            if ($total === 0) {
                continue;
            }

            $errors = (clone $logs)->where('status', 'error')->count();
            $managed = (clone $logs)->where('source', 'managed')->count();
            $byok = (clone $logs)->where('source', 'byok')->count();
            $successRate = (int) round((($total - $errors) / $total) * 100);

            $this->line("{$organization->name}: {$total} requests, {$errors} error(s), {$successRate}% success (managed {$managed}, byok {$byok}) (last {$days} days)");

            $reported++;
        }

        if ($reported === 0) {
            $this->info("No AI usage in the last {$days} days.");
        }

        return self::SUCCESS;
    }
}
