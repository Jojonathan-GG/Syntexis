<?php

namespace Database\Factories;

use App\Models\AiUsageLog;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiUsageLog>
 */
class AiUsageLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::currentId() ?? Organization::factory(),
            'kind' => 'chat',
            'status' => 'ok',
            'duration_ms' => 10,
        ];
    }
}
