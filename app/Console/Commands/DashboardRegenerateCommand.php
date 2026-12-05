<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\Dashboard\DashboardGenerator;
use Illuminate\Console\Command;

class DashboardRegenerateCommand extends Command
{
    protected $signature = 'dashboard:regenerate {--organization=}';

    protected $description = 'Generate adaptive dashboards for one organization or all organizations.';

    public function handle(DashboardGenerator $dashboardGenerator): int
    {
        $organizationId = $this->option('organization');

        if ($organizationId !== null) {
            if (! Organization::withoutGlobalScopes()->whereKey($organizationId)->exists()) {
                $this->error(sprintf('Organization [%s] was not found.', $organizationId));

                return self::FAILURE;
            }

            $dashboardGenerator->generateForOrganization((int) $organizationId);

            return self::SUCCESS;
        }

        Organization::withoutGlobalScopes()
            ->orderBy('id')
            ->pluck('id')
            ->each(fn (int $id) => $dashboardGenerator->generateForOrganization($id));

        return self::SUCCESS;
    }
}
