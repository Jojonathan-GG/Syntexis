<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ZiggyPropTest extends TestCase
{
    public function test_shared_props_expose_ziggy_routes_for_client_navigation(): void
    {
        $this->get('/login')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page
                ->has('ziggy')
                ->has('ziggy.routes')
                ->etc()
        );

        // Route keys contain dots (e.g. "connections.index"), which Arr::has
        // treats as nesting — so assert the exact key via the raw page props.
        $page = $this->get('/login')->viewData('page');
        $routes = $page['props']['ziggy']['routes'];

        foreach (['dashboard', 'connections.index', 'pipelines.index', 'datasets.index', 'insights.index', 'admin.index'] as $name) {
            $this->assertArrayHasKey($name, $routes, "Route [$name] missing from shared ziggy props");
        }
    }
}
