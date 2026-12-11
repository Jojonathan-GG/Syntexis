<?php

namespace Database\Factories;

use App\Models\Dataset;
use App\Models\Directive;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Directive>
 */
class DirectiveFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'dataset_id' => Dataset::factory(),
            'key' => sha1(fake()->uuid()),
            'check' => 'margin_gap',
            'action' => 'pricing',
            'priority' => 'medium',
            'status' => 'new',
            'source' => 'rules',
            'title' => fake()->sentence(4),
            'summary' => fake()->sentence(12),
            'segment' => ['field' => 'region', 'value' => 'EMEA'],
            'evidence' => ['margin' => 0.08, 'rows' => 120],
            'surface' => [
                'id' => 'dir_root',
                'component' => 'section',
                'props' => ['title' => 'EMEA'],
                'binding' => null,
                'children' => [],
                'meta' => ['title' => 'EMEA', 'hidden' => false, 'origin' => 'system', 'section' => 'directives'],
            ],
            'surface_data' => [],
            'sample_size' => 100,
            'rule_fingerprint' => sha1(fake()->uuid()),
            'computed_at' => now(),
        ];
    }
}
