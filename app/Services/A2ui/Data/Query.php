<?php

namespace App\Services\A2ui\Data;

/**
 * One named computation over a dataset. Implementations hold no state, so a
 * single instance can serve every organization.
 */
interface Query
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function execute(int $organizationId, ?int $datasetId, array $params): array;
}
