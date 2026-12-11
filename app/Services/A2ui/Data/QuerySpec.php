<?php

namespace App\Services\A2ui\Data;

/**
 * Identifies one computation: a named query over a dataset with parameters.
 *
 * Two specs with the same name, dataset and params produce the same key,
 * so several components can reference one computation.
 */
final class QuerySpec
{
    /**
     * Parameters are normalized against the query contract here, so a binding
     * that names a column "field" or "value" keys and runs like the canonical
     * binding for the same computation.
     *
     * @var array<string, mixed>
     */
    public readonly array $params;

    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(
        public readonly string $name,
        public readonly ?int $datasetId,
        array $params = [],
    ) {
        $this->params = QueryContract::normalize($name, $params);
    }

    public function key(): string
    {
        $params = $this->params;
        ksort($params);

        return sprintf(
            '%s:%d:%s',
            $this->name,
            $this->datasetId ?? 0,
            sha1((string) json_encode($params, JSON_THROW_ON_ERROR)),
        );
    }

    /**
     * @return array{name: string, dataset_id: int|null, params: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'dataset_id' => $this->datasetId,
            'params' => $this->params,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $name = $data['name'] ?? null;

        if (! is_string($name) || $name === '') {
            return null;
        }

        $datasetId = $data['dataset_id'] ?? null;

        if ($datasetId !== null && ! is_int($datasetId)) {
            return null;
        }

        $params = $data['params'] ?? [];

        if (! is_array($params)) {
            return null;
        }

        return new self($name, $datasetId, $params);
    }
}
