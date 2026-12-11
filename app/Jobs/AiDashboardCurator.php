<?php

namespace App\Jobs;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Services\A2ui\ProposalParser;
use App\Services\Ai\AiException;
use App\Services\Dashboard\AiDashboardCuratorAiResolver;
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
            $response = $ai->runForJson([
                ['role' => 'system', 'content' => $prompts['system']],
                ['role' => 'user', 'content' => $prompts['user']],
            ]);
        } catch (AiException $exception) {
            Log::warning('AI dashboard curation failed for organization '.$this->organizationId.': '.$exception->getMessage());

            return;
        } catch (Throwable $exception) {
            Log::warning('AI dashboard curation failed for organization '.$this->organizationId.': '.$exception->getMessage());

            return;
        }

        $entries = ProposalParser::parse($response, $this->organizationId);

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
            $key = $entry['op'].':'.$this->proposalKey($entry);

            if (isset($pendingKeys[$key])) {
                continue;
            }

            DashboardProposal::create([
                'organization_id' => $this->organizationId,
                'dashboard_id' => $dashboard->id,
                'kind' => $entry['op'],
                'origin' => 'ai',
                'payload' => $entry,
                'rationale' => $entry['rationale'],
                'status' => 'pending',
            ]);

            $pendingKeys[$key] = true;
        }
    }

    /**
     * Identity of a proposal for de-duplication: an insertion is identified by
     * the node it would add, every other operation by the node it targets.
     *
     * @param  array<string, mixed>  $payload
     */
    private function proposalKey(array $payload): string
    {
        $node = is_array($payload['node'] ?? null) ? $payload['node'] : null;

        if ($node !== null) {
            $binding = is_array($node['binding'] ?? null) ? $node['binding'] : [];

            return implode(':', [
                (string) ($node['component'] ?? ''),
                (string) ($binding['name'] ?? ''),
                (string) ($binding['dataset_id'] ?? ''),
                sha1(json_encode($node['props'] ?? [], JSON_THROW_ON_ERROR)),
            ]);
        }

        return implode(':', [
            (string) ($payload['node_id'] ?? ''),
            (string) ($payload['title'] ?? ''),
            (string) ($payload['index'] ?? ''),
        ]);
    }
}
