<?php

namespace App\Services\Ingestion;

class SchemaInferrer
{
    /**
     * @param  array<string, mixed>  $row
     * @return array<int, array{name: string, type: string}>
     */
    public function fromRow(array $row): array
    {
        $schema = [];

        foreach ($row as $name => $value) {
            $schema[] = [
                'name' => (string) $name,
                'type' => $this->type($value),
            ];
        }

        return $schema;
    }

    private function type(mixed $value): string
    {
        return match (true) {
            is_int($value), is_float($value) => 'number',
            is_bool($value) => 'boolean',
            is_array($value) => 'json',
            default => 'string',
        };
    }
}
