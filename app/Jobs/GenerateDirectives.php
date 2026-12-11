<?php

namespace App\Jobs;

use App\Models\Dataset;
use App\Services\Ai\AiProviderResolver;
use App\Services\Directives\ColumnRoles;
use App\Services\Directives\DirectiveAnalyzer;
use App\Services\Directives\DirectivePhraser;
use App\Services\Directives\DirectiveRepository;
use App\Services\Directives\DirectiveSurfaceBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Turns one dataset into its current directives: analyse, optionally rephrase,
 * build the A2UI evidence, then reconcile with what is stored.
 */
class GenerateDirectives implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly int $datasetId,
        public readonly int $organizationId,
    ) {}

    public function handle(
        DirectiveAnalyzer $analyzer,
        DirectiveSurfaceBuilder $surfaceBuilder,
        DirectivePhraser $phraser,
        DirectiveRepository $repository,
    ): void {
        $dataset = Dataset::withoutGlobalScopes()->find($this->datasetId);

        if ($dataset === null) {
            return;
        }

        $roles = (new ColumnRoles)->detect($dataset);
        $candidates = $analyzer->analyze($dataset, $roles);

        if ($candidates === []) {
            $repository->prune($this->datasetId);

            return;
        }

        $phrased = $this->shouldPhrase($candidates, $repository) ? $phraser->phrase($this->organizationId, $candidates) : [];
        $phrasedAt = $phrased === [] ? null : now();
        $stored = $repository->newDirectives($this->datasetId);

        foreach ($candidates as &$candidate) {
            $fragment = $surfaceBuilder->build($dataset, $candidate, $roles);
            $candidate['surface'] = $fragment['surface'];
            $candidate['surface_data'] = $fragment['data'];
            $candidate['rule_fingerprint'] = DirectivePhraser::fingerprintFor($candidate);
            $candidate['source'] = 'rules';
            $candidate['ai_phrased_at'] = null;

            $existing = $stored->get((string) $candidate['key']);
            $rulesUnchanged = $existing !== null && $existing->rule_fingerprint === $candidate['rule_fingerprint'];

            if (isset($phrased[$candidate['key']])) {
                $candidate['title'] = $phrased[$candidate['key']]['title'];
                $candidate['summary'] = $phrased[$candidate['key']]['summary'];
                $candidate['source'] = 'ai';
                $candidate['ai_phrased_at'] = $phrasedAt;
            } elseif ($rulesUnchanged && $existing->source === 'ai' && $existing->ai_phrased_at !== null) {
                // The rules did not move, so the phrased copy still describes
                // these numbers; keeping it also keeps the throttle honest.
                $candidate['title'] = $existing->title;
                $candidate['summary'] = $existing->summary;
                $candidate['source'] = 'ai';
                $candidate['ai_phrased_at'] = $existing->ai_phrased_at;
            }
        }
        unset($candidate);

        $repository->synchronize($this->organizationId, $this->datasetId, $candidates);
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     */
    private function shouldPhrase(array $candidates, DirectiveRepository $repository): bool
    {
        $stored = $repository->ruleFingerprints($this->datasetId);
        $changed = false;

        foreach ($candidates as $candidate) {
            if (($stored[$candidate['key']] ?? null) !== DirectivePhraser::fingerprintFor($candidate)) {
                $changed = true;

                break;
            }
        }

        if (! $changed) {
            return false;
        }

        $last = $repository->lastPhrasedAt($this->datasetId);
        $hours = (int) config('directives.ai.min_hours_between', 24);

        if ($last !== null && $last->gt(now()->subHours($hours))) {
            return false;
        }

        $resolver = new AiProviderResolver;
        $resolved = $resolver->resolveWithReason($this->organizationId);

        if ($resolved->service === null) {
            return false;
        }

        if ($resolved->service->source() === 'managed') {
            $reserve = (int) config('directives.ai.quota_reserve', 5);

            return $resolver->remainingToday($this->organizationId) > $reserve;
        }

        return true;
    }
}
