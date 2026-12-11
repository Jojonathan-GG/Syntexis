<?php

namespace Tests\Feature\Directives;

use App\Models\AiUsageLog;
use App\Models\Organization;
use App\Services\Directives\DirectivePhraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DirectivePhraserTest extends TestCase
{
    use InteractsWithDirectiveData, RefreshDatabase;

    public function test_it_returns_nothing_without_an_ai_provider(): void
    {
        $organization = Organization::factory()->create();

        $this->assertSame([], (new DirectivePhraser)->phrase($organization->id, [$this->candidate()]));
    }

    public function test_it_keeps_text_whose_numbers_appear_in_the_evidence(): void
    {
        $organization = $this->configureAi(Organization::factory()->create());
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => [
            ['key' => 'k1', 'title' => 'Review pricing in EMEA', 'summary' => 'EMEA nets 2.5% against 15.8% across the dataset.'],
        ]])]]]])]);

        $phrased = (new DirectivePhraser)->phrase($organization->id, [$this->candidate()]);

        $this->assertSame('Review pricing in EMEA', $phrased['k1']['title']);
    }

    public function test_it_drops_text_that_invents_a_number(): void
    {
        $organization = $this->configureAi(Organization::factory()->create());
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => [
            ['key' => 'k1', 'title' => 'Review pricing in EMEA', 'summary' => 'EMEA nets 40.2% against 15.8% across the dataset.'],
        ]])]]]])]);

        $this->assertSame([], (new DirectivePhraser)->phrase($organization->id, [$this->candidate()]));
    }

    public function test_it_drops_unknown_keys_and_overlong_text(): void
    {
        $organization = $this->configureAi(Organization::factory()->create());
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => [
            ['key' => 'nope', 'title' => 'Review pricing in EMEA', 'summary' => 'EMEA nets 2.5% against 15.8%.'],
            ['key' => 'k1', 'title' => 'Review pricing in EMEA', 'summary' => str_repeat('a', 300)],
        ]])]]]])]);

        $this->assertSame([], (new DirectivePhraser)->phrase($organization->id, [$this->candidate()]));
    }

    public function test_it_returns_nothing_when_the_model_answers_with_prose(): void
    {
        $organization = $this->configureAi(Organization::factory()->create());
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Here are my suggestions!']]]])]);

        $this->assertSame([], (new DirectivePhraser)->phrase($organization->id, [$this->candidate()]));
    }

    public function test_it_logs_usage_for_the_call(): void
    {
        $organization = $this->configureAi(Organization::factory()->create());
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => []])]]]])]);

        (new DirectivePhraser)->phrase($organization->id, [$this->candidate()]);

        $log = AiUsageLog::withoutGlobalScopes()->where('organization_id', $organization->id)->first();
        $this->assertNotNull($log);
        $this->assertSame('directives', $log->kind);
        $this->assertSame('ok', $log->status);
    }

    public function test_fingerprint_changes_with_the_rule_copy(): void
    {
        $phraser = new DirectivePhraser;
        $first = $this->candidate();
        $second = [...$first, 'title' => 'A different rule title'];

        $this->assertNotSame($phraser->fingerprint([$first]), $phraser->fingerprint([$second]));
        $this->assertSame($phraser->fingerprint([$first]), $phraser->fingerprint([$first]));
    }

    /**
     * @return array<string, mixed>
     */
    private function candidate(): array
    {
        return [
            'key' => 'k1',
            'check' => 'margin_gap',
            'action' => 'pricing',
            'priority' => 'medium',
            'segment' => ['field' => 'region', 'value' => 'EMEA'],
            'title' => 'Review pricing in EMEA',
            'summary' => 'EMEA nets 2.5% against 15.8% across the dataset, on 4 records.',
            'evidence' => ['margin' => 0.025, 'dataset_margin' => 0.1575, 'rows' => 4],
            'sample_size' => 4,
        ];
    }
}
