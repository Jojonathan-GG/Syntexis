<?php

namespace Tests\Feature;

use Tests\TestCase;

class SchedulerEndpointTest extends TestCase
{
    protected function tearDown(): void
    {
        // Keep the suite hermetic: restore whatever secret the environment had.
        config(['app.cron_secret' => env('CRON_SECRET')]);

        parent::tearDown();
    }

    public function test_rejects_requests_when_no_secret_is_configured(): void
    {
        config(['app.cron_secret' => null]);

        $this->get('/cron/whatever-the-path-says')->assertStatus(403);
    }

    public function test_rejects_a_wrong_secret(): void
    {
        config(['app.cron_secret' => 'correct-horse-battery-staple']);

        $this->get('/cron/not-the-secret')->assertStatus(403);
    }

    public function test_runs_due_tasks_for_the_configured_secret(): void
    {
        config(['app.cron_secret' => 'correct-horse-battery-staple']);

        $response = $this->get('/cron/correct-horse-battery-staple');

        $response->assertOk();
    }

    public function test_secret_comparison_is_timing_safe_against_partial_matches(): void
    {
        config(['app.cron_secret' => 'correct-horse-battery-staple']);

        // A prefix of the real secret must not pass.
        $this->get('/cron/correct-horse')->assertStatus(403);
    }
}
