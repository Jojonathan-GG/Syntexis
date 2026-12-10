<?php

namespace App\Console\Commands;

use App\Models\AiDigest;
use App\Models\AiUsageLog;
use App\Models\Organization;
use App\Services\Ai\AiProviderResolver;
use App\Services\Ai\AiService;
use App\Services\Ai\ResolvedAiProvider;
use Illuminate\Console\Command;

class GenerateAiDigest extends Command
{
    protected $signature = 'ai:digest {--organization= : Only generate a digest for this organization id}';

    protected $description = 'Generate a daily AI workspace digest for every configured organization';

    public function handle(): int
    {
        $resolver = new AiProviderResolver;

        $organizations = Organization::query()
            ->when($this->option('organization'), fn ($query, $id) => $query->whereKey((int) $id))
            ->get();

        $generated = 0;

        foreach ($organizations as $organization) {
            $resolved = $resolver->resolveWithReason($organization->id);
            $service = $resolved->service;

            if ($service === null) {
                continue;
            }

            $started = hrtime(true);

            try {
                $result = $service->analyze();
            } catch (AiException $exception) {
                AiUsageLog::recordFor(
                    $organization->id,
                    'digest',
                    'error',
                    $this->elapsedMs($started),
                    $exception->getMessage(),
                    $service->model(),
                    $service->source(),
                );

                $this->error("Organization {$organization->id}: {$exception->getMessage()}");

                continue;
            }

            AiUsageLog::recordFor(
                $organization->id,
                'digest',
                'ok',
                $this->elapsedMs($started),
                null,
                $service->model(),
                $service->source(),
            );

            AiDigest::withoutGlobalScopes()->updateOrCreate(
                ['organization_id' => $organization->id],
                ['summary' => $result['summary'], 'generated_at' => now()],
            );

            $generated++;
        }

        $this->info("Generated {$generated} AI digest(s).");

        return self::SUCCESS;
    }

    private function elapsedMs(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
