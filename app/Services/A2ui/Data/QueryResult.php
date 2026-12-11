<?php

namespace App\Services\A2ui\Data;

use DateTimeInterface;

/**
 * The computed payload for one {@see QuerySpec}, tagged with that spec's key.
 */
final class QueryResult
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $key,
        public readonly array $payload,
        public readonly DateTimeInterface $computedAt,
    ) {}
}
