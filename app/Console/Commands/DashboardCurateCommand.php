<?php

namespace App\Console\Commands;

use App\Jobs\AiDashboardCurator;
use App\Models\Organization;
use App\Services\Ai\AiProviderResolver;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('dashboard:curate {--organization=}')]
#[Description('Run AI dashboard curation for one organization or all of them')]
class DashboardCurateCommand extends Command
{
    public function handle(): int
    {
        $organizationIds = $this->option('organization') !== null
            ? [(int) $this->option('organization')]
            : Organization::query()->pluck('id')->all();

        $curated = 0;
        $skipped = 0;

        foreach ($organizationIds as $organizationId) {
            if ((new AiProviderResolver)->resolve((int) $organizationId) === null) {
                $skipped++;

                continue;
            }

            try {
                dispatch_sync(new AiDashboardCurator($organizationId));
                $curated++;
            } catch (Throwable $exception) {
                $skipped++;
                Log::warning('AI dashboard curation failed for organization '.$organizationId.': '.$exception->getMessage());
            }
        }

        $this->info("Curated {$curated} organization(s), skipped {$skipped}.");

        return self::SUCCESS;
    }
}
