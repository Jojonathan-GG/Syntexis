<?php

namespace Tests\Feature\Directives;

use App\Models\Dataset;
use App\Models\Directive;
use App\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectiveModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_directive_casts_its_json_columns(): void
    {
        $directive = Directive::factory()->create([
            'segment' => ['field' => 'region', 'value' => 'EMEA'],
            'evidence' => ['margin' => 0.081],
            'surface' => ['id' => 'root'],
            'surface_data' => ['d_1' => ['value' => 10]],
        ]);

        $this->assertSame('EMEA', $directive->fresh()->segment['value']);
        $this->assertEqualsWithDelta(0.081, $directive->fresh()->evidence['margin'], 0.0001);
        $this->assertIsArray($directive->fresh()->surface_data);
    }

    public function test_the_same_key_cannot_be_written_twice_for_one_dataset(): void
    {
        $dataset = Dataset::factory()->create();

        Directive::factory()->create([
            'dataset_id' => $dataset->id,
            'organization_id' => $dataset->organization_id,
            'key' => 'k1',
        ]);

        $this->expectException(QueryException::class);

        Directive::factory()->create([
            'dataset_id' => $dataset->id,
            'organization_id' => $dataset->organization_id,
            'key' => 'k1',
        ]);
    }

    public function test_a_directive_is_organization_scoped(): void
    {
        $organization = Organization::factory()->create();
        $other = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        Directive::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $dataset->id,
        ]);
        Directive::factory()->create(['organization_id' => $other->id]);

        session(['current_organization_id' => $organization->id]);
        $this->assertSame(1, Directive::count());

        session(['current_organization_id' => $other->id]);
        $this->assertSame(1, Directive::count());
    }
}
