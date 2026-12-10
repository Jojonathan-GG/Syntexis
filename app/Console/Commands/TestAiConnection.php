<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\Ai\AiException;
use App\Services\Ai\AiProviderResolver;
use Illuminate\Console\Command;

class TestAiConnection extends Command
{
    protected $signature = 'ai:test {--organization= : Organization id to test}';

    protected $description = 'Verify the configured AI provider answers a request';

    public function handle(): int
    {
        $organizationId = $this->option('organization') ?? Organization::query()->value('id');

        if ($organizationId === null) {
            $this->error('No AI settings found. Configure a provider in the Admin console first.');

            return self::FAILURE;
        }

        $resolved = (new AiProviderResolver)->resolveWithReason((int) $organizationId);

        if ($resolved->service === null) {
            $this->error(match ($resolved->reason) {
            'cap_reached' => 'Managed AI quota reached for today — add your own provider in Settings to keep going.',
                'managed_disabled' => 'Managed AI is disabled for this workspace. Configure your own provider in Settings.',
                default => 'No AI settings found. Configure a provider in the Admin console first.',
            });

            return self::FAILURE;
        }

        try {
            $resolved->service->testConnection();
        } catch (AiException $exception) {
            $this->error("AI provider error: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $via = $resolved->service->source() === 'managed' ? 'via managed AI' : 'via custom provider';
        $this->info("AI provider connected successfully {$via}.");

        return self::SUCCESS;
    }
}
