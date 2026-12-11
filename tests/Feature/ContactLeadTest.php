<?php

namespace Tests\Feature;

use App\Mail\LeadSubmitted;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactLeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_submit_an_enquiry(): void
    {
        Mail::fake();

        $response = $this->post('/contact', [
            'name' => 'Jane Doe',
            'email' => 'jane@acme.test',
            'company' => 'Acme',
            'need' => 'quote',
            'message' => 'We run three warehouses and want a weekly revenue view.',
        ]);

        $response->assertRedirect(route('contact.show'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('leads', [
            'email' => 'jane@acme.test',
            'company' => 'Acme',
            'need' => 'quote',
            'status' => 'new',
        ]);

        Mail::assertQueued(LeadSubmitted::class);
    }

    public function test_enquiry_is_stored_even_when_mail_fails(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $response = $this->post('/contact', [
            'name' => 'Sam',
            'email' => 'sam@acme.test',
            'message' => 'Please send pricing for a small team.',
        ]);

        $response->assertRedirect(route('contact.show'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('leads', ['email' => 'sam@acme.test']);
    }

    public function test_required_fields_are_validated(): void
    {
        $this->from(route('contact.show'))
            ->post('/contact', [])
            ->assertSessionHasErrors(['name', 'email', 'message']);

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_email_must_be_an_address(): void
    {
        $this->post('/contact', [
            'name' => 'X',
            'email' => 'not-an-email',
            'message' => 'This message is long enough to pass.',
        ])->assertSessionHasErrors('email');
    }

    public function test_need_must_be_a_known_category(): void
    {
        $this->post('/contact', [
            'name' => 'X',
            'email' => 'x@acme.test',
            'need' => 'not-a-category',
            'message' => 'This message is long enough to pass.',
        ])->assertSessionHasErrors('need');
    }

    public function test_contact_page_renders(): void
    {
        $this->get('/contact')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Landing/Contact')
                ->has('needs', count(Lead::needs()))
            );
    }

    public function test_submissions_are_rate_limited(): void
    {
        $payload = [
            'name' => 'Spam',
            'email' => 'spam@acme.test',
            'message' => 'This message is long enough to pass.',
        ];

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post('/contact', $payload)->assertRedirect();
        }

        $this->post('/contact', $payload)->assertStatus(429);
    }
}
