<?php

namespace Tests\Feature\Directives;

use App\Jobs\GenerateDirectives;
use App\Jobs\RunPipeline;
use App\Models\AiUsageLog;
use App\Models\Connection;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Directive;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Services\Directives\DirectiveAnalyzer;
use App\Services\Directives\DirectiveNumber;
use App\Services\Directives\DirectivePhraser;
use App\Services\Directives\DirectiveRepository;
use App\Services\Directives\DirectiveSurfaceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GenerateDirectivesTest extends TestCase
{
    use InteractsWithDirectiveData, RefreshDatabase;

    private Organization $organization;

    private Dataset $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->allowSmallSamples();
        config(['directives.trend_min_rows' => 2]);

        [$this->dataset, $this->organization] = $this->datasetWith($this->problemRows());
    }

    public function test_it_writes_directives_with_surface_and_resolved_data(): void
    {
        $this->runJob();

        $directive = Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->firstOrFail();

        $this->assertSame('new', $directive->status);
        $this->assertSame('section', $directive->surface['component']);
        $this->assertNotEmpty($directive->surface_data);
        $this->assertSame('rules', $directive->source);
        $this->assertSame($this->dataset->id, $directive->dataset_id);
    }

    public function test_it_updates_new_rows_and_freezes_dismissed_rows(): void
    {
        $this->runJob();

        $dismissed = Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->firstOrFail();
        $dismissed->forceFill(['status' => 'dismissed', 'title' => 'Frozen title'])->save();

        $this->runJob();

        $frozen = $dismissed->fresh();
        $this->assertSame('Frozen title', $frozen->title);
        $this->assertSame('dismissed', $frozen->status);

        $this->assertSame(
            1,
            Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->where('key', $dismissed->key)->count(),
        );
    }

    public function test_it_removes_new_directives_that_no_longer_trigger(): void
    {
        $this->runJob();

        DataRecord::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->delete();

        $this->runJob();

        $this->assertSame(0, Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->count());
    }

    public function test_a_second_run_produces_no_duplicate_keys(): void
    {
        $this->runJob();
        $keys = Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->orderBy('id')->pluck('key')->all();

        $this->runJob();

        $after = Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->orderBy('id')->pluck('key')->all();

        $this->assertSame($keys, $after);
        $this->assertSame(count($keys), count(array_unique($keys)));
    }

    public function test_it_skips_phrasing_when_the_rule_copy_is_unchanged(): void
    {
        $this->configureAi($this->organization);
        Http::fake(['*' => Http::response($this->phrasingResponse())]);

        $this->runJob();
        $this->runJob();

        Http::assertSentCount(1);
    }

    public function test_it_skips_phrasing_when_phrased_recently(): void
    {
        $this->runJob();
        $this->configureAi($this->organization);
        Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)
            ->update(['ai_phrased_at' => now()->subHour(), 'rule_fingerprint' => 'stale']);
        Http::fake(['*' => Http::response($this->phrasingResponse())]);

        $this->runJob();

        Http::assertNothingSent();
    }

    public function test_it_skips_phrasing_when_the_managed_quota_is_low(): void
    {
        config(['ai.managed' => [
            'enabled' => true,
            'account_id' => 'account',
            'api_token' => 'token',
            'base_url' => 'https://api.test/v1',
            'model' => 'model',
            'daily_request_cap' => 25,
        ]]);

        foreach (range(1, 21) as $index) {
            AiUsageLog::factory()->create([
                'organization_id' => $this->organization->id,
                'source' => 'managed',
                'status' => 'ok',
            ]);
        }

        Http::fake(['*' => Http::response($this->phrasingResponse())]);

        $this->runJob();

        Http::assertNothingSent();
        $this->assertSame(
            'rules',
            Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->firstOrFail()->source,
        );
    }

    public function test_it_keeps_template_copy_when_the_ai_call_fails(): void
    {
        $this->configureAi($this->organization);
        Http::fake(['*' => Http::response(['error' => ['message' => 'boom']], 500)]);

        $this->runJob();

        $directive = Directive::withoutGlobalScopes()->where('dataset_id', $this->dataset->id)->firstOrFail();
        $this->assertSame('rules', $directive->source);
        $this->assertSame(
            'error',
            AiUsageLog::withoutGlobalScopes()->where('organization_id', $this->organization->id)->firstOrFail()->status,
        );
    }

    public function test_it_applies_phrased_copy_that_passes_the_guard(): void
    {
        $rules = (new DirectiveAnalyzer)->analyze($this->dataset);
        $target = $this->only($rules, 'margin_gap');
        $percent = DirectiveNumber::percent((float) ($target['evidence']['margin'] ?? 0.0));
        $rows = (int) ($target['evidence']['rows'] ?? 0);

        $this->configureAi($this->organization);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => [[
            'key' => $target['key'],
            'title' => 'Act on '.$percent,
            'summary' => 'This segment nets '.$percent.' across '.$rows.' records.',
        ]]])]]]])]);

        $this->runJob();

        $directive = Directive::withoutGlobalScopes()->where('key', $target['key'])->firstOrFail();
        $this->assertSame('ai', $directive->source);
        $this->assertNotNull($directive->ai_phrased_at);
    }

    public function test_it_keeps_ai_copy_when_the_rules_have_not_changed(): void
    {
        $target = $this->only((new DirectiveAnalyzer)->analyze($this->dataset), 'margin_gap');
        $percent = DirectiveNumber::percent((float) ($target['evidence']['margin'] ?? 0.0));
        $rows = (int) ($target['evidence']['rows'] ?? 0);

        $this->configureAi($this->organization);
        Http::fake(['*' => Http::response($this->phrasingResponseFor(
            $target['key'],
            'Act on '.$percent,
            'This segment nets '.$percent.' across '.$rows.' records.',
        ))]);

        $this->runJob();
        $first = Directive::withoutGlobalScopes()->where('key', $target['key'])->firstOrFail();
        $this->assertSame('ai', $first->source);

        $this->runJob();

        $again = $first->fresh();
        $this->assertSame('ai', $again->source);
        $this->assertNotNull($again->ai_phrased_at);
        $this->assertSame($first->title, $again->title);
        Http::assertSentCount(1);
    }

    public function test_a_successful_pipeline_run_dispatches_the_job(): void
    {
        Queue::fake();

        Http::fake(['https://api.test/orders' => Http::response([['id' => 1, 'amount' => 100]])]);
        $connection = Connection::factory()->create([
            'organization_id' => $this->organization->id,
            'type' => 'rest_api',
            'config' => ['endpoint' => 'https://api.test/orders'],
        ]);
        $pipeline = Pipeline::factory()->create([
            'organization_id' => $this->organization->id,
            'connection_id' => $connection->id,
            'dataset_id' => $this->dataset->id,
            'config' => ['rows' => 10],
        ]);

        (new RunPipeline($pipeline->id, $this->organization->id))->handle();

        Queue::assertPushed(GenerateDirectives::class, fn (GenerateDirectives $job): bool => $job->datasetId === $this->dataset->id);
    }

    private function runJob(): void
    {
        (new GenerateDirectives($this->dataset->id, $this->organization->id))->handle(
            new DirectiveAnalyzer,
            new DirectiveSurfaceBuilder,
            new DirectivePhraser,
            new DirectiveRepository,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function phrasingResponseFor(string $key, string $title, string $summary): array
    {
        return ['choices' => [['message' => ['content' => json_encode(['items' => [
            ['key' => $key, 'title' => $title, 'summary' => $summary],
        ]])]]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function phrasingResponse(): array
    {
        return ['choices' => [['message' => ['content' => json_encode(['items' => []])]]]];
    }
}
