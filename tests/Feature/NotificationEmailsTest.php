<?php

namespace Tests\Feature;

use App\Jobs\RunPipeline;
use App\Models\Dataset;
use App\Models\Directive;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\PipelineRun;
use App\Models\User;
use App\Notifications\RunFailed;
use App\Notifications\WeeklyDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_run_notifies_only_members_who_opted_in(): void
    {
        Notification::fake();

        $organization = Organization::factory()->create();
        $optedIn = User::factory()->create([
            'organization_id' => $organization->id,
            'settings' => ['notifications' => ['run_failures' => true]],
        ]);
        $optedOut = User::factory()->create([
            'organization_id' => $organization->id,
            'settings' => ['notifications' => ['run_failures' => false]],
        ]);

        $pipeline = Pipeline::factory()->create(['organization_id' => $organization->id]);
        $run = PipelineRun::factory()->create([
            'organization_id' => $organization->id,
            'pipeline_id' => $pipeline->id,
            'status' => 'failed',
        ]);

        (new RunPipeline($pipeline->id, $organization->id))->failed(
            new \RuntimeException('Source unreachable')
        );

        Notification::assertSentTo($optedIn, RunFailed::class);
        Notification::assertNotSentTo($optedOut, RunFailed::class);
    }

    public function test_the_digest_reaches_opted_in_members_of_workspaces_with_recent_activity(): void
    {
        Notification::fake();

        $active = Organization::factory()->create();
        $activeMember = User::factory()->create([
            'organization_id' => $active->id,
            'settings' => ['notifications' => ['weekly_digest' => true]],
        ]);
        $activePipeline = Pipeline::factory()->create(['organization_id' => $active->id]);
        PipelineRun::factory()->create([
            'organization_id' => $active->id,
            'pipeline_id' => $activePipeline->id,
            'started_at' => now()->subDay(),
        ]);

        $quiet = Organization::factory()->create();
        $quietMember = User::factory()->create([
            'organization_id' => $quiet->id,
            'settings' => ['notifications' => ['weekly_digest' => true]],
        ]);

        $this->artisan('notifications:digest')->assertSuccessful();

        Notification::assertSentTo($activeMember, WeeklyDigest::class);
        Notification::assertNotSentTo($quietMember, WeeklyDigest::class);
    }

    public function test_the_digest_lists_the_workspace_top_directives(): void
    {
        Notification::fake();

        $organization = Organization::factory()->create();
        $member = User::factory()->create([
            'organization_id' => $organization->id,
            'settings' => ['notifications' => ['weekly_digest' => true]],
        ]);
        $pipeline = Pipeline::factory()->create(['organization_id' => $organization->id]);
        PipelineRun::factory()->create([
            'organization_id' => $organization->id,
            'pipeline_id' => $pipeline->id,
            'started_at' => now()->subDay(),
        ]);
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $directive = Directive::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $dataset->id,
            'title' => 'Review pricing in EMEA',
            'status' => 'new',
        ]);

        $this->artisan('notifications:digest')->assertSuccessful();

        Notification::assertSentTo(
            $member,
            WeeklyDigest::class,
            fn (WeeklyDigest $notification): bool => count($notification->directives) === 1
                && $notification->directives[0]['title'] === $directive->title,
        );
    }

    public function test_the_digest_still_sends_when_a_workspace_has_no_directives(): void
    {
        Notification::fake();

        $organization = Organization::factory()->create();
        $member = User::factory()->create([
            'organization_id' => $organization->id,
            'settings' => ['notifications' => ['weekly_digest' => true]],
        ]);
        $pipeline = Pipeline::factory()->create(['organization_id' => $organization->id]);
        PipelineRun::factory()->create([
            'organization_id' => $organization->id,
            'pipeline_id' => $pipeline->id,
            'started_at' => now()->subDay(),
        ]);

        $this->artisan('notifications:digest')->assertSuccessful();

        Notification::assertSentTo(
            $member,
            WeeklyDigest::class,
            fn (WeeklyDigest $notification): bool => $notification->directives === [],
        );
    }
}
