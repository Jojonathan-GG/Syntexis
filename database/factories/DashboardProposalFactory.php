<?php

namespace Database\Factories;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DashboardProposal>
 */
class DashboardProposalFactory extends Factory
{
    public function definition(): array
    {
        return [
            'dashboard_id' => Dashboard::factory(),
            'kind' => 'widget',
            'origin' => 'engine',
            'payload' => ['template' => 'stat_card'],
            'rationale' => null,
            'status' => 'pending',
        ];
    }
}
