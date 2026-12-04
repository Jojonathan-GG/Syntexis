<?php

namespace App\Console\Commands;

use App\Models\AiSetting;
use App\Services\Ai\AiException;
use App\Services\Ai\AiService;
use Illuminate\Console\Command;

class TestAiConnection extends Command
{
    protected $signature = 'ai:test {--organization= : Organization id to test}';

    protected $description = 'Verify the configured AI provider answers a request';

    public function handle(): int
    {
        $organizationId = $this->option('organization')
            ?? AiSetting::withoutGlobalScopes()->value('organization_id');

        if ($organizationId === null) {
            $this->error('No AI settings found. Configure a provider in the Admin console first.');

            return self::FAILURE;
        }

        $service = AiService::forOrganization((int) $organizationId);

        try {
            $service->testConnection();
        } catch (AiException $exception) {
            $this->error("AI provider error: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->info('AI provider connected successfully.');

        return self::SUCCESS;
    }
}
