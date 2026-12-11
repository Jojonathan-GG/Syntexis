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
            'user_id' => User::factory(),
            'organization_id' => fn (array $attributes): int => (int) (User::find($attributes['user_id'])?->organization_id ?? Organization::factory()->create()->id),
            'role' => 'user',
            'content' => fake()->sentence(),
        ];
    }
}
