<?php

namespace App\Services\Dashboard;

use App\Models\Dataset;
use Illuminate\Support\Str;

final class CuratorResponseParser
{
    private const ACTIONS = ['add_widget', 'retitle', 'reorder'];

    /**
     * Parse and validate the model's raw response into proposal entries.
     * Invalid entries are dropped silently; the caller logs on total failure.
     *
     * @return array<int, array{action: string, template: string|null, title: string, dataset_id: int|null, params: array|null, rationale: string, position: int|null}>
     */
    public static function parse(string $response, int $organizationId): array
    {
        $decoded = self::decodeJson($response);

        if (! isset($decoded['proposals']) || ! is_array($decoded['proposals'])) {
            return [];
        }

        $proposals = [];

        foreach ($decoded['proposals'] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $validated = self::validateEntry($entry, $organizationId);

            if ($validated !== null) {
                $proposals[] = $validated;
            }

            if (count($proposals) >= PromptBuilder::MAX_WIDGETS) {
                break;
            }
        }

        return $proposals;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodeJson(string $response): ?array
    {
        $start = strpos($response, '{');
        $end = strrpos($response, '}');

        if ($start === false || $end === false || $end <= $start) {
            return null;
        }

        $decoded = json_decode(substr($response, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{action: string, template: string|null, title: string, dataset_id: int|null, params: array|null, rationale: string, position: int|null}|null
     */
    private static function validateEntry(array $entry, int $organizationId): ?array
    {
        $action = $entry['action'] ?? null;

        if (! is_string($action) || ! in_array($action, self::ACTIONS, true)) {
            return null;
        }

        $title = $entry['title'] ?? null;

        if (! is_string($title) || $title === '' || mb_strlen($title) > 120) {
            return null;
        }

        $rationale = $entry['rationale'] ?? null;

        if (! is_string($rationale) || $rationale === '') {
            return null;
        }

        $datasetId = $entry['dataset_id'] ?? null;

        if ($datasetId !== null && ! is_int($datasetId)) {
            return null;
        }

        return match ($action) {
            'add_widget' => self::validateAddWidget($entry, $title, $rationale, $datasetId, $organizationId),
            'retitle' => self::validateRetitle($entry, $title, $rationale),
            'reorder' => self::validateReorder($entry, $title, $rationale),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{action: string, template: string|null, title: string, dataset_id: int|null, params: array|null, rationale: string, position: int|null}|null
     */
    private static function validateAddWidget(array $entry, string $title, string $rationale, ?int $datasetId, int $organizationId): ?array
    {
        $template = $entry['template'] ?? null;
        $params = $entry['params'] ?? null;

        if (! is_string($template) || ! WidgetTemplates::exists($template)) {
            return null;
        }

        if ($datasetId !== null && ! Dataset::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereKey($datasetId)
            ->exists()) {
            return null;
        }

        $widget = [
            'id' => 'w_'.Str::random(13),
            'template' => $template,
            'title' => $title,
            'dataset_id' => $datasetId,
            'params' => is_array($params) ? $params : [],
            'origin' => 'ai_accepted',
            'hidden' => false,
            'section' => 'overview',
        ];

        if (WidgetTemplates::validateInstance($widget) !== []) {
            return null;
        }

        return [
            'action' => 'add_widget',
            'template' => $template,
            'title' => $title,
            'dataset_id' => $datasetId,
            'params' => $widget['params'],
            'rationale' => $rationale,
            'position' => null,
            'widget' => $widget,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{action: string, template: string|null, title: string, dataset_id: int|null, params: array|null, rationale: string, position: int|null, widget?: array<string, mixed>}|null
     */
    private static function validateRetitle(array $entry, string $title, string $rationale): ?array
    {
        if (($entry['template'] ?? null) !== null || ($entry['params'] ?? null) !== null) {
            return null;
        }

        $targetTitle = $entry['target_title'] ?? null;

        if (! is_string($targetTitle) || $targetTitle === '') {
            return null;
        }

        return [
            'action' => 'retitle',
            'template' => null,
            'title' => $title,
            'dataset_id' => null,
            'params' => null,
            'rationale' => $rationale,
            'position' => null,
            'target_title' => $targetTitle,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{action: string, template: string|null, title: string, dataset_id: int|null, params: array|null, rationale: string, position: int|null, widget?: array<string, mixed>}|null
     */
    private static function validateReorder(array $entry, string $title, string $rationale): ?array
    {
        if (($entry['template'] ?? null) !== null || ($entry['params'] ?? null) !== null) {
            return null;
        }

        $position = $entry['position'] ?? null;

        if ($position !== null && (! is_int($position) || $position < 0)) {
            return null;
        }

        $targetTitle = $entry['target_title'] ?? null;

        if (! is_string($targetTitle) || $targetTitle === '') {
            return null;
        }

        return [
            'action' => 'reorder',
            'template' => null,
            'title' => $title,
            'dataset_id' => null,
            'params' => null,
            'rationale' => $rationale,
            'position' => $position,
            'target_title' => $targetTitle,
        ];
    }
}
