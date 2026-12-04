<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XsrfCookieTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_xsrf_cookie_is_readable_by_script(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $organization->id, 'role' => 'admin']);
        session(['current_organization_id' => $organization->id]);

        $response = $this->actingAs($user)->get('/connections/create');

        $xsrf = null;

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === 'XSRF-TOKEN') {
                $xsrf = $cookie;
            }
        }

        $this->assertNotNull($xsrf, 'The XSRF-TOKEN cookie must be sent for AJAX uploads.');
        $this->assertSame(
            session()->token(),
            $xsrf->getValue(),
            'The XSRF cookie must be the plain token, not an encrypted payload, so the dropzone can send it back.'
        );
        $this->assertFalse($xsrf->isHttpOnly(), 'JavaScript must be able to read the XSRF cookie.');
    }
}
