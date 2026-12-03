<?php

namespace Database\Factories;

use App\Models\AiSetting;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiSetting>
 */
class AiSettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::currentId() ?? Organization::factory(),
            'provider' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'model' => 'gpt-4o-mini',
            'api_key' => null,
            'is_enabled' => false,
        ];
    }
}
