<?php

namespace App\Services\Ingestion;

use App\Models\Connection;
use PDO;

class SqlConnector implements SourceConnector
{
    public function extract(Connection $connection, array $source, int $limit): iterable
    {
        $driver = match ($connection->type) {
            'postgresql' => 'pgsql',
            'mysql' => 'mysql',
            default => throw new IngestionException("Unsupported SQL connector '{$connection->type}'."),
        };

        $config = $connection->config ?? [];
        $host = trim((string) ($config['host'] ?? ''));
        $database = trim((string) ($config['database'] ?? ''));

        if ($host === '' || $database === '') {
            throw new IngestionException("SQL connection '{$connection->name}' requires a host and database.");
        }

        $sql = $this->query($source, $driver, $limit);
        $port = (int) ($config['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
        $dsn = sprintf('%s:host=%s;port=%d;dbname=%s', $driver, $host, $port, $database);

        $pdo = new PDO($dsn, (string) ($config['username'] ?? ''), (string) ($config['password'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        foreach ($pdo->query($sql) as $row) {
            yield [
                'external_id' => $this->externalId($row),
                'data' => $row,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function query(array $source, string $driver, int $limit): string
    {
        $query = trim((string) ($source['query'] ?? ''));

        if ($query !== '') {
            if (preg_match('/^(select|with)\b/i', $query) !== 1) {
                throw new IngestionException('Only SELECT queries can be used for ingestion.');
            }

            return "SELECT * FROM ({$query}) AS source_rows LIMIT {$limit}";
        }

        $table = trim((string) ($source['table'] ?? ''));

        if ($table === '' || preg_match('/^[A-Za-z0-9_$.]+$/', $table) !== 1) {
            throw new IngestionException('A valid table or view name is required for SQL ingestion.');
        }

        return 'SELECT * FROM '.$this->quoteIdentifier($table, $driver).' LIMIT '.$limit;
    }

    private function quoteIdentifier(string $identifier, string $driver): string
    {
        $quote = $driver === 'mysql' ? '`' : '"';

        return implode('.', array_map(
            fn (string $part): string => $quote.str_replace($quote, $quote.$quote, $part).$quote,
            explode('.', $identifier),
        ));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function externalId(array $row): ?string
    {
        $value = $row['external_id'] ?? $row['id'] ?? null;

        return $value === null ? null : (string) $value;
    }
}
