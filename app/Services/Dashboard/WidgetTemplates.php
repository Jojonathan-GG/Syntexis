<?php

namespace App\Services\Dashboard;

final class WidgetTemplates
{
    /**
     * @var array<string, array{dataset: bool, params: array<string, string>}>
     */
    private const TEMPLATES = [
        'stat_card' => [
            'dataset' => true,
            'params' => [
                'agg' => 'string:sum|avg|count|min|max',
                'field' => 'string',
            ],
        ],
        'line_chart' => [
            'dataset' => true,
            'params' => [
                'x' => 'string',
                'y' => 'string',
                'agg' => 'string:sum|avg|count|min|max',
            ],
        ],
        'bar_chart' => [
            'dataset' => true,
            'params' => [
                'x' => 'string',
                'y' => 'string',
                'agg' => 'string:sum|avg|count|min|max',
            ],
        ],
        'top_n_table' => [
            'dataset' => true,
            'params' => [
                'group_by' => 'string',
                'agg' => 'string:sum|avg|count|min|max',
                'field' => 'string',
                'n' => 'number',
            ],
        ],
        'category_breakdown' => [
            'dataset' => true,
            'params' => [
                'field' => 'string',
                'agg' => 'string:sum|avg|count|min|max',
            ],
        ],
        'freshness_indicator' => [
            'dataset' => true,
            'params' => [],
        ],
        'pipeline_stats' => [
            'dataset' => false,
            'params' => [],
        ],
        'run_volume_chart' => [
            'dataset' => false,
            'params' => [],
        ],
        'alerts_feed' => [
            'dataset' => false,
            'params' => [],
        ],
        'activity_feed' => [
            'dataset' => false,
            'params' => [],
        ],
        'top_datasets' => [
            'dataset' => false,
            'params' => [],
        ],
        'anomaly_flag' => [
            'dataset' => true,
            'params' => [
                'metric' => 'string',
            ],
        ],
    ];

    private const ORIGINS = ['generated', 'user', 'ai_accepted', 'system'];

    public static function exists(string $template): bool
    {
        return array_key_exists($template, self::TEMPLATES);
    }

    /**
     * @return array<int, string>
     */
    public static function catalog(): array
    {
        return array_keys(self::TEMPLATES);
    }

    /**
     * @return array<int, string>
     */
    public static function operational(): array
    {
        return ['pipeline_stats', 'run_volume_chart', 'alerts_feed', 'activity_feed', 'top_datasets'];
    }

    /**
     * @return array<string, string>
     */
    public static function paramSchema(string $template): array
    {
        return self::TEMPLATES[$template]['params'] ?? [];
    }

    /**
     * Validate a widget instance against the registry.
     *
     * @param  array<string, mixed>  $widget
     * @return array<int, string> validation error strings; empty array means valid
     */
    public static function validateInstance(array $widget): array
    {
        $errors = [];

        if (! isset($widget['id']) || ! is_string($widget['id']) || $widget['id'] === '') {
            $errors[] = 'id must be a non-empty string.';
        }

        $template = $widget['template'] ?? null;

        if (! is_string($template) || ! self::exists($template)) {
            $errors[] = sprintf('Unknown template "%s".', is_string($template) ? $template : get_debug_type($template));

            return $errors;
        }

        $title = $widget['title'] ?? null;

        if (! is_string($title) || mb_strlen($title) < 1 || mb_strlen($title) > 120) {
            $errors[] = 'title must be a string of 1 to 120 characters.';
        }

        $origin = $widget['origin'] ?? null;

        if (! in_array($origin, self::ORIGINS, true)) {
            $errors[] = sprintf('origin must be one of: %s.', implode(', ', self::ORIGINS));
        }

        if (! isset($widget['hidden']) || ! is_bool($widget['hidden'])) {
            $errors[] = 'hidden must be a boolean.';
        }

        if (! isset($widget['section']) || ! is_string($widget['section']) || $widget['section'] === '') {
            $errors[] = 'section must be a non-empty string.';
        }

        $datasetId = $widget['dataset_id'] ?? null;

        if ($datasetId !== null && ! is_int($datasetId)) {
            $errors[] = 'dataset_id must be null or an integer.';
        }

        if (self::TEMPLATES[$template]['dataset'] && $datasetId === null) {
            $errors[] = sprintf('The "%s" template requires a dataset_id.', $template);
        }

        if (! self::TEMPLATES[$template]['dataset'] && $datasetId !== null) {
            $errors[] = sprintf('The "%s" template must not bind a dataset_id.', $template);
        }

        $errors = array_merge($errors, self::validateParams($template, $widget['params'] ?? null));

        return $errors;
    }

    /**
     * @return array<int, string>
     */
    private static function validateParams(string $template, mixed $params): array
    {
        $schema = self::TEMPLATES[$template]['params'];

        if (! is_array($params)) {
            return [sprintf('params must be an array for the "%s" template.', $template)];
        }

        $errors = [];

        foreach ($schema as $name => $spec) {
            if (! array_key_exists($name, $params)) {
                // The field param is optional when the aggregation is a count.
                if ($name === 'field' && ($params['agg'] ?? null) === 'count') {
                    continue;
                }

                $errors[] = sprintf('Missing required param "%s" for the "%s" template.', $name, $template);

                continue;
            }

            $errors = array_merge($errors, self::validateParamValue($template, $name, $spec, $params[$name]));
        }

        return $errors;
    }

    /**
     * @return array<int, string>
     */
    private static function validateParamValue(string $template, string $name, string $spec, mixed $value): array
    {
        [$type, $options] = array_pad(explode(':', $spec, 2), 2, null);

        $isScalar = is_string($value) || is_int($value) || is_float($value);

        if ($type === 'string' && ! is_string($value)) {
            return [sprintf('Param "%s" on the "%s" template must be a string.', $name, $template)];
        }

        if ($type === 'number' && (! $isScalar || is_string($value))) {
            return [sprintf('Param "%s" on the "%s" template must be a number.', $name, $template)];
        }

        if ($options !== null) {
            $allowed = explode('|', $options);

            if (! in_array($value, $allowed, true)) {
                return [sprintf(
                    'Param "%s" on the "%s" template must be one of: %s.',
                    $name,
                    $template,
                    implode(', ', $allowed),
                )];
            }
        }

        return [];
    }
}
