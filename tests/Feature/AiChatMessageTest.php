<?php

namespace Tests\Feature;

use App\Models\AiChatMessage;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiChatMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_for_is_scoped_to_organization_and_user_and_capped(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $userA = User::factory()->create(['organization_id' => $orgA->id]);
        $userB = User::factory()->create(['organization_id' => $orgA->id]);

        AiChatMessage::factory()->count(3)->create(['organization_id' => $orgA->id, 'user_id' => $userA->id]);
        AiChatMessage::factory()->create(['organization_id' => $orgA->id, 'user_id' => $userB->id]);
        AiChatMessage::factory()->create(['organization_id' => $orgB->id, 'user_id' => $userA->id]);

        $history = AiChatMessage::historyFor($orgA->id, $userA->id);

        $this->assertCount(3, $history);
        $this->assertTrue($history->every(fn (AiChatMessage $message): bool => $message->user_id === $userA->id && $message->organization_id === $orgA->id));
    }

    public function test_prune_for_keeps_only_the_newest_hundred_messages(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $organization->id]);
        AiChatMessage::factory()->count(105)->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);

        AiChatMessage::pruneFor($organization->id, $user->id);

        $this->assertSame(100, AiChatMessage::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->count());
    }
}
