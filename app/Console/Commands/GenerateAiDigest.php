<?php

namespace App\Console\Commands;

use App\Models\AiDigest;
use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Services\Ai\AiException;
use App\Services\Ai\AiService;
use Illuminate\Console\Command;

class GenerateAiDigest extends Command
{
    protected $signature = 'ai:digest {--organization= : Only generate a digest for this organization id}';

    protected $description = 'Generate a daily AI workspace digest for every configured organization';

    public function handle(): int
    {
        $settings = AiSetting::withoutGlobalScopes()
            ->where('is_enabled', true)
            ->when($this->option('organization'), fn ($query, $id) => $query->where('organization_id', (int) $id))
            ->get();

        $generated = 0;

        foreach ($settings as $setting) {
            $service = new AiService($setting);
            $started = hrtime(true);

            if (! $service->isConfigured()) {
                continue;
            }

            try {
                $result = $service->analyze();
            } catch (AiException $exception) {
                AiUsageLog::recordFor(
                    $setting->organization_id,
                    'digest',
                    'error',
                    $this->elapsedMs($started),
                    $exception->getMessage(),
                    $setting->model,
                );

                $this->error("Organization {$setting->organization_id}: {$exception->getMessage()}");

                continue;
            }

            AiUsageLog::recordFor(
                $setting->organization_id,
                'digest',
                'ok',
                $this->elapsedMs($started),
                null,
                $setting->model,
            );

            AiDigest::withoutGlobalScopes()->updateOrCreate(
                ['organization_id' => $setting->organization_id],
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
