<?php

namespace App\Services\Directives;

use App\Models\Directive;
use Illuminate\Support\Carbon;

/**
 * Reconciles the directives a run produced with what is stored.
 *
 * A `new` row is refreshed in place; a dismissed or done row is the record of
 * a decision already taken, so it is never rewritten; and a `new` row whose
 * check no longer triggers is deleted so the list stays honest.
 */
final class DirectiveRepository
{
    /**
     * @param  array<int, array<string, mixed>>  $candidates
     */
    public function synchronize(int $organizationId, int $datasetId, array $candidates): void
    {
        $existing = Directive::withoutGlobalScopes()
            ->where('dataset_id', $datasetId)
            ->get()
            ->keyBy('key');

        $keys = [];

        foreach ($candidates as $candidate) {
            $key = (string) $candidate['key'];
            $keys[] = $key;
            $directive = $existing->get($key);

            if ($directive !== null && $directive->status !== 'new') {
                continue;
            }

            $attributes = [
                'organization_id' => $organizationId,
                'dataset_id' => $datasetId,
                'check' => $candidate['check'],
                'action' => $candidate['action'],
                'priority' => $candidate['priority'],
                'status' => 'new',
                'source' => $candidate['source'] ?? 'rules',
                'title' => $candidate['title'],
                'summary' => $candidate['summary'],
                'segment' => $candidate['segment'] ?? null,
                'evidence' => $candidate['evidence'] ?? [],
                'surface' => $candidate['surface'] ?? [],
                'surface_data' => $candidate['surface_data'] ?? [],
                'sample_size' => (int) ($candidate['sample_size'] ?? 0),
                'rule_fingerprint' => (string) ($candidate['rule_fingerprint'] ?? ''),
                'computed_at' => $candidate['computed_at'] ?? now(),
                'ai_phrased_at' => $candidate['ai_phrased_at'] ?? null,
            ];

            if ($directive === null) {
                Directive::withoutGlobalScopes()->create([...$attributes, 'key' => $key]);
            } else {
                $directive->forceFill($attributes)->save();
            }
        }

        Directive::withoutGlobalScopes()
            ->where('dataset_id', $datasetId)
            ->where('status', 'new')
            ->whereNotIn('key', $keys)
            ->delete();
    }

    public function prune(int $datasetId): void
    {
        Directive::withoutGlobalScopes()
            ->where('dataset_id', $datasetId)
            ->where('status', 'new')
            ->delete();
    }

    /**
     * @return array<string, string> key => fingerprint of the rule copy it holds
     */
    public function ruleFingerprints(int $datasetId): array
    {
        return Directive::withoutGlobalScopes()
            ->where('dataset_id', $datasetId)
            ->pluck('rule_fingerprint', 'key')
            ->all();
    }

    public function lastPhrasedAt(int $datasetId): ?Carbon
    {
        $last = Directive::withoutGlobalScopes()
            ->where('dataset_id', $datasetId)
            ->max('ai_phrased_at');

        return is_string($last) ? Carbon::parse($last) : null;
    }
}
