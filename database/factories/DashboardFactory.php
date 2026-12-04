<?php

namespace Database\Factories;

use App\Models\Dashboard;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dashboard>
 */
class DashboardFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'scope' => 'central',
            'dataset_id' => null,
            'status' => 'draft',
            'version' => 1,
            'layout' => ['widgets' => []],
        ];
    }
}
