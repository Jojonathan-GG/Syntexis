<?php

namespace Database\Factories;

use App\Models\AiChatMessage;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiChatMessage>
 */
class AiChatMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::currentId() ?? Organization::factory(),
            'user_id' => User::factory(),
            'role' => 'user',
            'content' => fake()->sentence(),
        ];
    }
}
