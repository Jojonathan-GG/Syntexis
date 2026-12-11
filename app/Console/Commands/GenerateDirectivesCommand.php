<?php

namespace App\Console\Commands;

use App\Jobs\GenerateDirectives;
use App\Models\Dataset;
use Illuminate\Console\Command;

class GenerateDirectivesCommand extends Command
{
    protected $signature = 'directives:generate
        {--dataset= : Only this dataset id}
        {--organization= : Only this organization id}';

    protected $description = 'Generate business directives for ingested datasets';

    public function handle(): int
    {
        $datasets = Dataset::withoutGlobalScopes()
            ->when($this->option('dataset'), fn ($query, $id) => $query->whereKey((int) $id))
            ->when($this->option('organization'), fn ($query, $id) => $query->where('organization_id', (int) $id))
            ->get(['id', 'organization_id']);

        foreach ($datasets as $dataset) {
            GenerateDirectives::dispatchSync((int) $dataset->id, (int) $dataset->organization_id);
        }

        $this->info("Generated directives for {$datasets->count()} dataset(s).");

        return self::SUCCESS;
    }
}
