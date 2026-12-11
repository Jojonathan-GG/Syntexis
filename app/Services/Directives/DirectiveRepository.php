<?php

namespace App\Services\Directives;

use App\Models\Directive;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reconciles the directives a run produced with what is stored.
 *
 * A `new` row is refreshed in place; a dismissed or done row is the record of
 * a decision already taken, so it is never rewritten; and a `new` row whose
 * check no longer triggers is deleted so the list stays honest.
 */
final class DirectiveRepository
{
    private const RESOLVED_LIMIT = 25;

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
            ->where('status', 'new')
            ->pluck('rule_fingerprint', 'key')
            ->all();
    }

    /**
     * The open rows a regeneration may rewrite, keyed by directive key.
     *
     * @return Collection<string, Directive>
     */
    public function newDirectives(int $datasetId): Collection
    {
        return Directive::withoutGlobalScopes()
            ->where('dataset_id', $datasetId)
            ->where('status', 'new')
            ->get()
            ->keyBy('key');
    }

    /**
     * @return array{active: array<int, array<string, mixed>>, resolved: array<int, array<string, mixed>>, resolved_count: int}
     */
    public function forDataset(int $datasetId): array
    {
        $active = $this->rank(
            Directive::withoutGlobalScopes()
                ->with('dataset:id,name')
                ->where('dataset_id', $datasetId)
                ->where('status', 'new')
                ->get(),
        );
        $resolved = Directive::withoutGlobalScopes()
            ->with('dataset:id,name')
            ->where('dataset_id', $datasetId)
            ->whereIn('status', ['dismissed', 'done'])
            ->orderByDesc('updated_at')
            ->limit(self::RESOLVED_LIMIT)
            ->get();

        return [
            'active' => $active->map(fn (Directive $directive): array => self::payload($directive))->all(),
            'resolved' => $resolved->map(fn (Directive $directive): array => self::payload($directive))->all(),
            'resolved_count' => Directive::withoutGlobalScopes()
                ->where('dataset_id', $datasetId)
                ->whereIn('status', ['dismissed', 'done'])
                ->count(),
        ];
    }

    /**
     * Rank and cut in SQL, then hydrate only the rows that will be rendered.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forOrganization(int $organizationId, ?int $datasetId, int $limit): array
    {
        $ids = Directive::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('status', 'new')
            ->when($datasetId !== null, fn ($query) => $query->where('dataset_id', $datasetId))
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
            ->orderByDesc('computed_at')
            ->limit(max(0, $limit))
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return [];
        }

        return Directive::withoutGlobalScopes()
            ->with('dataset:id,name')
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Directive $directive): int => (int) array_search($directive->id, $ids, true))
            ->map(fn (Directive $directive): array => self::payload($directive))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(Directive $directive): array
    {
        return [
            'id' => $directive->id,
            'dataset_id' => $directive->dataset_id,
            'dataset_name' => $directive->dataset?->name,
            'action' => $directive->action,
            'priority' => $directive->priority,
            'title' => $directive->title,
            'summary' => $directive->summary,
            'segment' => $directive->segment,
            'evidence' => $directive->evidence,
            'sample_size' => $directive->sample_size,
            'computed_at' => $directive->computed_at?->toIso8601String(),
            'surface' => $directive->surface,
            'surface_data' => $directive->surface_data,
            'status' => $directive->status,
        ];
    }

    /**
     * @param  Collection<int, Directive>  $directives
     * @return Collection<int, Directive>
     */
    private function rank(Collection $directives): Collection
    {
        $rank = ['high' => 3, 'medium' => 2, 'low' => 1];

        return $directives->sortByDesc(
            fn (Directive $directive): array => [$rank[$directive->priority] ?? 0, $directive->computed_at?->getTimestamp() ?? 0],
        )->values();
    }

    public function lastPhrasedAt(int $datasetId): ?Carbon
    {
        $last = Directive::withoutGlobalScopes()
            ->where('dataset_id', $datasetId)
            ->max('ai_phrased_at');

        return is_string($last) ? Carbon::parse($last) : null;
    }
}
