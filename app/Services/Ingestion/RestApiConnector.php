<?php

namespace App\Services\Ingestion;

use App\Models\Connection;
use Illuminate\Support\Facades\Http;

class RestApiConnector implements SourceConnector
{
    public function extract(Connection $connection, array $source, int $limit): iterable
    {
        $config = $connection->config ?? [];
        $endpoint = trim((string) ($source['endpoint'] ?? $config['endpoint'] ?? ''));

        if ($endpoint === '') {
            throw new IngestionException("Connection '{$connection->name}' has no endpoint configured.");
        }

        $request = Http::acceptJson()->timeout(30);
        $token = $config['token'] ?? null;

        if (is_string($token) && $token !== '') {
            $request = $request->withToken($token);
        }

        $payload = $request->get($endpoint)->throw()->json();
        $records = $this->records($payload, trim((string) ($source['json_path'] ?? '')));
        $count = 0;

        foreach ($records as $row) {
            if ($count >= $limit) {
                break;
            }

            if (! is_array($row)) {
                continue;
            }

            $count++;

            yield [
                'external_id' => $this->externalId($row),
                'data' => $row,
            ];
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private function records(mixed $payload, string $path): array
    {
        $records = $path !== '' ? data_get($payload, $path) : $this->guessRecords($payload);

        if (! is_array($records)) {
            throw new IngestionException('The API response did not contain a list of records.');
        }

        return $records;
    }

    private function guessRecords(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_is_list($payload)) {
            return $payload;
        }

        foreach (['data', 'items', 'results', 'records'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                return $payload[$key];
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function externalId(array $row): ?string
    {
        $value = $row['external_id'] ?? $row['id'] ?? $row['uuid'] ?? null;

        return $value === null ? null : (string) $value;
    }
}
