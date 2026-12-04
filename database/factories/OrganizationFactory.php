<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => str($name)->slug()->append('-'.fake()->unique()->numberBetween(100, 999))->value(),
            'plan' => 'free',
            'brand_color' => '#D6462F',
        ];
    }

    /**
     * An unlimited internal plan, for owners and demos.
     */
    public function internal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'plan' => 'internal',
        ]);
    }
}
