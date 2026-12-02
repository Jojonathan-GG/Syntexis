<?php

namespace App\Services\Ingestion;

use App\Models\Connection;
use Illuminate\Support\Facades\Storage;

class CsvFileConnector implements SourceConnector
{
    public function extract(Connection $connection, array $source, int $limit): iterable
    {
        $config = $connection->config ?? [];
        $path = trim((string) ($source['path'] ?? $config['path'] ?? ''));

        if ($path === '') {
            throw new IngestionException("Connection '{$connection->name}' has no file path configured.");
        }

        $absolute = $this->resolvePath($path);

        if (! is_file($absolute)) {
            throw new IngestionException("CSV file not found at {$path}.");
        }

        $delimiter = (string) ($source['delimiter'] ?? ',');
        $delimiter = strlen($delimiter) === 1 ? $delimiter : ',';

        $handle = fopen($absolute, 'r');

        if ($handle === false) {
            throw new IngestionException("Unable to open CSV file at {$path}.");
        }

        try {
            $header = fgetcsv($handle, 0, $delimiter);

            if ($header === false || $header === [null]) {
                return;
            }

            $header = array_map(
                fn (mixed $column): string => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $column)),
                $header,
            );

            $count = 0;

            while ($count < $limit && ($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($row === [null]) {
                    continue;
                }

                $data = [];

                foreach ($header as $index => $name) {
                    if ($name === '') {
                        continue;
                    }

                    $data[$name] = $row[$index] ?? null;
                }

                $count++;

                yield [
                    'external_id' => isset($data['id']) && $data['id'] !== '' ? (string) $data['id'] : null,
                    'data' => $data,
                ];
            }
        } finally {
            fclose($handle);
        }
    }

    private function resolvePath(string $path): string
    {
        if (preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/])/', $path) === 1) {
            return $path;
        }

        return Storage::disk('local')->path($path);
    }
}
