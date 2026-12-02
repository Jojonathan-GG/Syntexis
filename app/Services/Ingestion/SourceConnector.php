<?php

namespace App\Services\Ingestion;

use App\Models\Connection;

interface SourceConnector
{
    /**
     * @param  array<string, mixed>  $source
     * @return iterable<int, array{external_id: ?string, data: array<string, mixed>}>
     */
    public function extract(Connection $connection, array $source, int $limit): iterable;
}
