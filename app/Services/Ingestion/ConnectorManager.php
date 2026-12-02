<?php

namespace App\Services\Ingestion;

class ConnectorManager
{
    public function for(string $type): SourceConnector
    {
        return match ($type) {
            'rest_api' => new RestApiConnector,
            'csv_upload' => new CsvFileConnector,
            'postgresql', 'mysql' => new SqlConnector,
            default => throw new IngestionException(
                "Real ingestion for '{$type}' connections is not implemented yet."
            ),
        };
    }
}
