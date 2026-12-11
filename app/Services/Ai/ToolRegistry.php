<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use App\Services\Ai\Tools\GetAlertsTool;
use App\Services\Ai\Tools\GetDatasetsTool;
use App\Services\Ai\Tools\GetDirectivesTool;
use App\Services\Ai\Tools\GetMetricsTool;
use App\Services\Ai\Tools\GetPipelineRunsTool;
use App\Services\Ai\Tools\RenderSurfaceTool;
use Throwable;

class ToolRegistry
{
    /**
     * @var array<int, AiTool>
     */
    private array $tools;

    public function __construct(private ?AiSetting $settings = null)
    {
        $this->tools = [
            new GetMetricsTool,
            new GetAlertsTool,
            new GetDatasetsTool,
            new GetDirectivesTool,
            new GetPipelineRunsTool,
            new RenderSurfaceTool,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function definitions(): array
    {
        return array_map(fn (AiTool $tool): array => [
            'type' => 'function',
            'function' => [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->parameters(),
            ],
        ], $this->tools);
    }

    public function has(string $name): bool
    {
        return $this->find($name) !== null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function execute(string $name, array $arguments): array
    {
        $tool = $this->find($name);

        if ($tool === null) {
            return ['error' => "Unknown tool: {$name}"];
        }

        try {
            return $tool->execute($arguments);
        } catch (Throwable $exception) {
            return ['error' => "Tool {$name} failed: {$exception->getMessage()}"];
        }
    }

    private function find(string $name): ?AiTool
    {
        foreach ($this->tools as $tool) {
            if ($tool->name() === $name) {
                return $tool;
            }
        }

        return null;
    }
}
