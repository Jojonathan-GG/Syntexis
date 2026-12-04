<?php

namespace App\Jobs;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Services\Ai\AiException;
use App\Services\Dashboard\AiDashboardCuratorAiResolver;
use App\Services\Dashboard\CuratorResponseParser;
use App\Services\Dashboard\PromptBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiDashboardCurator implements ShouldQueue
{
    public function __construct(public readonly int $organizationId) {}

    public function handle(AiDashboardCuratorAiResolver $resolver, PromptBuilder $promptBuilder): void
    {
        $ai = $resolver->resolve($this->organizationId);

        if ($ai === null) {
            return;
        }

        $dashboard = Dashboard::centralFor($this->organizationId);

        if ($dashboard === null || $dashboard->status === 'empty') {
            return;
        }

        $prompts = $promptBuilder->build($this->organizationId);

        try {
            $response = $ai->run([
                ['role' => 'system', 'content' => $prompts['system']],
                ['role' => 'user', 'content' => $prompts['user']],
            ], false);
        } catch (AiException $exception) {
            Log::warning('AI dashboard curation failed for organization '.$this->organizationId.': '.$exception->getMessage());

            return;
        } catch (Throwable $exception) {
            Log::warning('AI dashboard curation failed for organization '.$this->organizationId.': '.$exception->getMessage());

            return;
        }

        $entries = CuratorResponseParser::parse($response, $this->organizationId);

        if ($entries === [] && trim($response) !== '') {
            Log::debug('AI dashboard curator received unparseable output for organization '.$this->organizationId, ['response' => $response]);

            return;
        }

        $this->persistProposals($dashboard, $entries);
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function persistProposals(Dashboard $dashboard, array $entries): void
    {
        $pendingKeys = [];

        foreach ($dashboard->proposals()->where('status', 'pending')->get() as $pending) {
            $pendingKeys[$pending->kind.':'.$this->proposalKey($pending->payload)] = true;
        }

        foreach ($entries as $entry) {
            [$kind, $payload] = match ($entry['action']) {
                'add_widget' => ['widget', $entry['widget']],
                'retitle' => ['retitle', ['target_title' => $entry['target_title'], 'title' => $entry['title']]],
                'reorder' => ['reorder', ['target_title' => $entry['target_title'], 'position' => $entry['position']]],
            };

            $key = $kind.':'.$this->proposalKey($payload);

            if (isset($pendingKeys[$key])) {
                continue;
            }

            DashboardProposal::create([
                'organization_id' => $this->organizationId,
                'dashboard_id' => $dashboard->id,
                'kind' => $kind,
                'origin' => 'ai',
                'payload' => $payload,
                'rationale' => $entry['rationale'],
                'status' => 'pending',
            ]);

            $pendingKeys[$key] = true;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function proposalKey(array $payload): string
    {
        return implode(':', [
            $payload['template'] ?? ($payload['target_title'] ?? ''),
            $payload['dataset_id'] ?? '',
            sha1(json_encode($payload['params'] ?? [], JSON_THROW_ON_ERROR)),
        ]);
    }
}
