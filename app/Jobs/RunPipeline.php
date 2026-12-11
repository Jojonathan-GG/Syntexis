<?php

namespace App\Jobs;

use App\Models\Connection;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Metric;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\PipelineRun;
use App\Models\User;
use App\Notifications\RunFailed;
use App\Services\Dashboard\DashboardGenerator;
use App\Services\Ingestion\ConnectorManager;
use App\Services\Ingestion\IngestionException;
use App\Services\Ingestion\SchemaInferrer;
use App\Services\PlanService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class RunPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public int $pipelineId,
        public int $organizationId,
    ) {}

    /**
     * Notify opted-in members when the job exhausts its retries.
     */
    public function failed(?Throwable $exception): void
    {
        $pipeline = Pipeline::withoutGlobalScopes()->find($this->pipelineId);

        User::withoutGlobalScopes()
            ->where('organization_id', $this->organizationId)
            ->get()
            ->filter(fn (User $user): bool => $user->wantsNotification('run_failures'))
            ->each(fn (User $user) => $user->notify(new RunFailed(
                $pipeline?->name ?? "Pipeline #{$this->pipelineId}",
                $exception?->getMessage() ?? 'The run did not complete.',
            )));
    }

    public function handle(): void
    {
        $startedAt = microtime(true);

        $pipeline = Pipeline::withoutGlobalScopes()->findOrFail($this->pipelineId);
        $connection = Connection::withoutGlobalScopes()->find($pipeline->connection_id);

        $run = PipelineRun::create([
            'organization_id' => $this->organizationId,
            'pipeline_id' => $pipeline->id,
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            if ($connection === null) {
                throw new IngestionException('The source connection for this pipeline no longer exists.');
            }

            $config = is_array($pipeline->config) ? $pipeline->config : [];
            $connector = (new ConnectorManager)->for($connection->type);
            $source = is_array($config['source'] ?? null) ? $config['source'] : [];
            $mapping = is_array($config['mapping'] ?? null) ? $config['mapping'] : [];
            $limit = $this->resolveRowCount($pipeline);

            $dataset = $this->resolveDataset($pipeline);

            if (PlanService::wouldExceedRecords($this->organizationId, $limit)) {
                $organization = Organization::withoutGlobalScopes()->find($this->organizationId);
                $plan = $organization !== null ? PlanService::currentFor($organization) : 'free';
                $limit = PlanService::limits($plan)['records'];
                $alreadyHave = DataRecord::withoutGlobalScopes()
                    ->whereHas('dataset', fn ($query) => $query->where('organization_id', $this->organizationId))
                    ->count();

                throw new IngestionException(
                    sprintf(
                        'Plan record limit reached (%s of %s records used). Upgrade to ingest more.',
                        number_format((int) $alreadyHave),
                        number_format((int) $limit),
                    )
                );
            }

            $inserted = DB::transaction(function () use ($connector, $connection, $source, $mapping, $limit, $dataset): int {
                $schema = is_array($dataset->schema_json) ? $dataset->schema_json : [];
                $buffer = [];
                $inserted = 0;

                foreach ($connector->extract($connection, $source, $limit) as $record) {
                    $data = $this->map($record['data'], $mapping);

                    if ($schema === []) {
                        $schema = (new SchemaInferrer)->fromRow($data);
                    }

                    $buffer[] = [
                        'organization_id' => $this->organizationId,
                        'dataset_id' => $dataset->id,
                        'external_id' => $record['external_id'],
                        'data' => json_encode($data, JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    $inserted++;

                    if (count($buffer) >= 500) {
                        DataRecord::withoutGlobalScopes()->insert($buffer);
                        $buffer = [];
                    }
                }

                if ($buffer !== []) {
                    DataRecord::withoutGlobalScopes()->insert($buffer);
                }

                if ($schema !== [] && empty($dataset->schema_json)) {
                    $dataset->forceFill(['schema_json' => $schema])->save();
                }

                if ($inserted > 0) {
                    $dataset->increment('record_count', $inserted);
                    $dataset->forceFill(['freshness_at' => now()])->save();
                    $this->refreshInsights();
                }

                return $inserted;
            });

            $run->forceFill([
                'status' => 'success',
                'rows_processed' => $inserted,
                'rows_failed' => 0,
                'duration_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'finished_at' => now(),
            ])->save();

            (new DashboardGenerator)->generateForOrganization($this->organizationId);

            GenerateDirectives::dispatch((int) $dataset->id, $this->organizationId);
        } catch (Throwable $exception) {
            $run->forceFill([
                'status' => 'failed',
                'rows_processed' => 0,
                'duration_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'finished_at' => now(),
                'error' => $exception->getMessage(),
            ])->save();
        } finally {
            $pipeline->forceFill(['last_run_at' => now()])->save();
        }
    }

    private function resolveDataset(Pipeline $pipeline): Dataset
    {
        if ($pipeline->dataset_id !== null) {
            $dataset = Dataset::withoutGlobalScopes()->find($pipeline->dataset_id);

            if ($dataset !== null) {
                return $dataset;
            }
        }

        $dataset = Dataset::create([
            'organization_id' => $this->organizationId,
            'connection_id' => $pipeline->connection_id,
            'name' => $pipeline->name.' Output',
            'description' => 'Dataset produced by the '.$pipeline->name.' pipeline.',
        ]);

        $pipeline->forceFill(['dataset_id' => $dataset->id])->save();

        return $dataset;
    }

    private function resolveRowCount(Pipeline $pipeline): int
    {
        $configured = (int) data_get($pipeline->config ?? [], 'rows', 250);

        return max(1, min($configured, 2000));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $mapping
     * @return array<string, mixed>
     */
    private function map(array $data, array $mapping): array
    {
        if ($mapping === []) {
            return $data;
        }

        $mapped = [];

        foreach ($mapping as $canonical => $sourceKey) {
            if (! is_string($sourceKey) || $sourceKey === '') {
                continue;
            }

            $mapped[$canonical] = data_get($data, $sourceKey);
        }

        return $mapped;
    }

    private function refreshInsights(): void
    {
        $metric = Metric::withoutGlobalScopes()
            ->where('organization_id', $this->organizationId)
            ->where('key', 'records_ingested')
            ->first();

        if ($metric === null) {
            return;
        }

        $total = (int) Dataset::withoutGlobalScopes()
            ->where('organization_id', $this->organizationId)
            ->sum('record_count');

        $series = is_array($metric->series) ? $metric->series : [];
        $series[] = $total;

        $metric->forceFill([
            'value' => $total,
            'series' => array_values(array_slice($series, -12)),
        ])->save();
    }
}
