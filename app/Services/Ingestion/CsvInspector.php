<?php

namespace App\Services\Ingestion;

class CsvInspector
{
    /**
     * Derive a header and row count without loading the file into memory.
     *
     * @return array{rows: int, columns: array<int, string>}
     *
     * @throws IngestionException when the file cannot yield a usable dataset.
     */
    public function inspect(string $absolutePath): array
    {
        $handle = fopen($absolutePath, 'r');

        if ($handle === false) {
            throw new IngestionException('That file could not be read.');
        }

        try {
            $header = fgetcsv($handle, 0, ',');

            if ($header === false || $header === [null]) {
                throw new IngestionException('That file is empty.');
            }

            $columns = [];

            foreach ($header as $index => $name) {
                $clean = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $name));

                if ($index === 0) {
                    $clean = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $clean));
                }

                if ($clean === '') {
                    continue;
                }

                $columns[] = $clean;
            }

            if ($columns === []) {
                throw new IngestionException('That file has no column names in its first row.');
            }

            $rows = 0;

            while (($row = fgetcsv($handle, 0, ',')) !== false) {
                if ($row === [null] || $row === []) {
                    continue;
                }

                $rows++;
            }

            if ($rows === 0) {
                throw new IngestionException('That file has a header but no data rows.');
            }

            return ['rows' => $rows, 'columns' => $columns];
        } finally {
            fclose($handle);
        }
    }
}
