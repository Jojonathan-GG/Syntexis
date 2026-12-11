<?php

namespace App\Services\A2ui;

use App\Services\A2ui\Catalog\ComponentSpec;
use App\Services\A2ui\Catalog\FunctionSpec;
use App\Services\A2ui\Data\QueryContract;

/**
 * The single declaration of what a surface may contain.
 *
 * Validation, the curator prompt and the client renderer all read from here,
 * so adding a component is one edit rather than four.
 */
final class Catalog
{
    public const VERSION = 1;

    /**
     * @var array<string, ComponentSpec>|null
     */
    private static ?array $components = null;

    /**
     * @var array<string, FunctionSpec>|null
     */
    private static ?array $functions = null;

    /**
     * @return array<string, ComponentSpec>
     */
    public static function components(): array
    {
        if (self::$components !== null) {
            return self::$components;
        }

        $string = ['type' => 'string'];

        return self::$components = [
            'container' => new ComponentSpec('container', true),
            'section' => new ComponentSpec('section', true, [
                'title' => ['type' => 'string', 'required' => true],
            ]),
            'text' => new ComponentSpec('text', false, [
                'value' => ['type' => 'string', 'required' => true],
            ]),
            'metric' => new ComponentSpec('metric', false, [
                'label' => ['type' => 'string', 'required' => true],
                'unit' => $string,
            ], ['stat_aggregate']),
            'chart' => new ComponentSpec('chart', false, [
                'kind' => ['type' => 'enum', 'values' => ['line', 'bar'], 'required' => true],
                'title' => ['type' => 'string', 'required' => true],
            ], ['time_series']),
            'table' => new ComponentSpec('table', false, [
                'title' => ['type' => 'string', 'required' => true],
            ], ['top_n', 'breakdown']),
            'list' => new ComponentSpec('list', false, [
                'title' => ['type' => 'string', 'required' => true],
                'source' => ['type' => 'enum', 'values' => ['alerts_feed', 'activity_feed', 'top_datasets'], 'required' => true],
            ], ['alerts_feed', 'activity_feed', 'top_datasets']),
            'freshness' => new ComponentSpec('freshness', false, [
                'label' => $string,
            ], ['freshness']),
            'stats' => new ComponentSpec('stats', false, [], ['pipeline_stats']),
            'run_volume' => new ComponentSpec('run_volume', false, [
                'title' => $string,
            ], ['run_volume']),
            'anomaly' => new ComponentSpec('anomaly', false, [
                'metric' => ['type' => 'string', 'required' => true],
            ], ['anomaly_flag']),
            'control' => new ComponentSpec('control', false, [
                'label' => ['type' => 'string', 'required' => true],
                'function' => ['type' => 'enum', 'values' => array_keys(self::functions()), 'required' => true],
                'target' => ['type' => 'string', 'required' => true],
            ]),
            'unavailable' => new ComponentSpec('unavailable', false, [
                'reason' => ['type' => 'string', 'required' => true],
            ], [], true),
        ];
    }

    /**
     * @return array<string, FunctionSpec>
     */
    public static function functions(): array
    {
        return self::$functions ??= [
            'acknowledge_alert' => new FunctionSpec('acknowledge_alert', [
                'target' => ['type' => 'string', 'required' => true],
            ], true),
        ];
    }

    public static function has(string $component): bool
    {
        return isset(self::components()[$component]);
    }

    public static function hasFunction(string $function): bool
    {
        return isset(self::functions()[$function]);
    }

    /**
     * The catalog as the browser and the curator see it. `queries` declares
     * the parameters each binding may use, so a proposal names columns the
     * query actually reads.
     *
     * @return array{name: string, version: int, components: array<string, mixed>, functions: array<string, mixed>, queries: array<string, mixed>}
     */
    public static function forClient(): array
    {
        return [
            'name' => 'syntexis',
            'version' => self::VERSION,
            'components' => array_map(
                fn (ComponentSpec $spec): array => $spec->toArray(),
                self::components(),
            ),
            'functions' => array_map(
                fn (FunctionSpec $spec): array => $spec->toArray(),
                self::functions(),
            ),
            'queries' => QueryContract::forClient(),
        ];
    }
}
