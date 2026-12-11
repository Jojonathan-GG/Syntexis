<?php

namespace Tests\Feature\Directives;

use App\Services\A2ui\Validator;
use App\Services\Directives\ColumnRoles;
use App\Services\Directives\DirectiveSurfaceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectiveSurfaceBuilderTest extends TestCase
{
    use InteractsWithDirectiveData, RefreshDatabase;

    public function test_it_builds_a_validated_section_with_a_metric_and_a_peer_table(): void
    {
        [$dataset] = $this->datasetWith($this->retailRows());
        $roles = (new ColumnRoles)->detect($dataset);
        $directive = [
            'key' => 'k1',
            'check' => 'margin_gap',
            'segment' => ['field' => 'region', 'value' => 'EMEA'],
            'evidence' => ['margin' => 0.02],
            'sample_size' => 4,
        ];

        $fragment = (new DirectiveSurfaceBuilder)->build($dataset, $directive, $roles);

        $this->assertSame('section', $fragment['surface']['component']);
        $this->assertSame('EMEA', $fragment['surface']['props']['title']);
        $this->assertSame(['metric', 'chart', 'table'], array_column($fragment['surface']['children'], 'component'));
        $this->assertTrue((new Validator)->validate($fragment['surface'])->isValid());

        foreach ($fragment['surface']['children'] as $child) {
            $this->assertArrayHasKey($child['id'], $fragment['data']);
            $this->assertNotNull($fragment['data'][$child['id']]);
        }
    }

    public function test_it_omits_the_chart_when_the_dataset_has_no_time_column(): void
    {
        [$dataset] = $this->datasetWith($this->retailRowsWithoutDate());
        $roles = (new ColumnRoles)->detect($dataset);
        $directive = [
            'key' => 'k1',
            'check' => 'margin_gap',
            'segment' => ['field' => 'region', 'value' => 'EMEA'],
            'evidence' => ['margin' => 0.02],
            'sample_size' => 4,
        ];

        $fragment = (new DirectiveSurfaceBuilder)->build($dataset, $directive, $roles);

        $this->assertSame(['metric', 'table'], array_column($fragment['surface']['children'], 'component'));
    }

    public function test_it_falls_back_to_an_unavailable_node_when_no_measure_can_be_bound(): void
    {
        [$dataset] = $this->datasetWith([
            ['region' => 'EMEA', 'status' => 'paid'],
            ['region' => 'AMER', 'status' => 'canceled'],
        ]);
        $roles = (new ColumnRoles)->detect($dataset);
        $directive = [
            'key' => 'k1',
            'check' => 'status_mix',
            'segment' => null,
            'evidence' => ['negative_share' => 0.5],
            'sample_size' => 2,
        ];

        $fragment = (new DirectiveSurfaceBuilder)->build($dataset, $directive, $roles);

        $this->assertSame('Dataset', $fragment['surface']['props']['title']);
        $this->assertSame('unavailable', $fragment['surface']['children'][0]['component']);
        $this->assertSame('no_measure', $fragment['surface']['children'][0]['props']['reason']);
        $this->assertSame([], $fragment['data']);
    }
}
