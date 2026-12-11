<?php

namespace Tests\Feature;

use App\Models\DemoRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_is_publicly_accessible(): void
    {
        $this->get('/')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('Landing')
        );
    }

    public function test_demo_request_requires_name_and_email(): void
    {
        $this->post(route('demo-request.store'), [])
            ->assertSessionHasErrors(['name', 'email']);

        $this->assertDatabaseCount('demo_requests', 0);
    }

    public function test_demo_request_is_stored_and_email_is_normalized(): void
    {
        $this->post(route('demo-request.store'), [
            'name' => 'Dana Okafor',
            'email' => 'DANA@Example.TEST',
            'company' => 'Northwind Industries',
            'team_size' => '11-50',
            'message' => 'Kami ingin menyatukan data dari tiga sistem.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('demo_requests', [
            'name' => 'Dana Okafor',
            'email' => 'dana@example.test',
            'company' => 'Northwind Industries',
            'team_size' => '11-50',
        ]);

        $this->assertSame(1, DemoRequest::count());
    }

    public function test_demo_request_rejects_honeypot_submissions(): void
    {
        $this->post(route('demo-request.store'), [
            'name' => 'Spam Bot',
            'email' => 'bot@example.test',
            'website' => 'https://spam.example.test',
        ])->assertSessionHasErrors('website');

        $this->assertDatabaseCount('demo_requests', 0);
    }
}
