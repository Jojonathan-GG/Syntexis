<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_serves_the_landing_page_to_guests(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_the_dashboard_redirects_guests_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }
}
