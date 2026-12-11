<?php

namespace Tests\Unit\A2ui;

use App\Services\A2ui\Catalog;
use App\Services\A2ui\Data\QueryRegistry;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    public function test_catalog_declares_the_expected_components(): void
    {
        $this->assertEqualsCanonicalizing([
            'anomaly', 'chart', 'container', 'control', 'freshness', 'list',
            'metric', 'run_volume', 'section', 'stats', 'table', 'text', 'unavailable',
        ], array_keys(Catalog::components()));
    }

    public function test_only_container_and_section_accept_children(): void
    {
        foreach (Catalog::components() as $name => $spec) {
            $this->assertSame(in_array($name, ['container', 'section'], true), $spec->isContainer, $name);
        }
    }

    public function test_every_declared_binding_is_a_registered_query(): void
    {
        $registryNames = (new QueryRegistry(1))->names();

        foreach (Catalog::components() as $name => $spec) {
            foreach ($spec->bindings as $binding) {
                $this->assertContains($binding, $registryNames, $name);
            }
        }
    }

    public function test_every_registered_query_is_reachable_from_some_component(): void
    {
        $reachable = [];

        foreach (Catalog::components() as $spec) {
            $reachable = [...$reachable, ...$spec->bindings];
        }

        $this->assertEqualsCanonicalizing((new QueryRegistry(1))->names(), array_unique($reachable));
    }

    public function test_control_targets_only_declared_functions(): void
    {
        $spec = Catalog::components()['control'];

        $this->assertArrayHasKey('function', $spec->props);
        $this->assertEqualsCanonicalizing(array_keys(Catalog::functions()), $spec->props['function']['values']);
    }

    public function test_unavailable_is_system_only_and_binds_nothing(): void
    {
        $spec = Catalog::components()['unavailable'];

        $this->assertTrue($spec->isSystemOnly);
        $this->assertSame([], $spec->bindings);
        $this->assertArrayHasKey('reason', $spec->props);
    }

    public function test_acknowledge_alert_requires_user_activation(): void
    {
        $functions = Catalog::functions();

        $this->assertArrayHasKey('acknowledge_alert', $functions);
        $this->assertTrue($functions['acknowledge_alert']->requiresUserActivation);
        $this->assertArrayHasKey('target', $functions['acknowledge_alert']->arguments);
    }

    public function test_has_reports_membership(): void
    {
        $this->assertTrue(Catalog::has('metric'));
        $this->assertFalse(Catalog::has('iframe'));
    }

    public function test_for_client_serializes_the_version_components_and_functions(): void
    {
        $client = Catalog::forClient();

        $this->assertSame(Catalog::VERSION, $client['version']);
        $this->assertSame(1, Catalog::VERSION);
        $this->assertArrayHasKey('metric', $client['components']);
        $this->assertArrayHasKey('acknowledge_alert', $client['functions']);
        $this->assertSame('metric', $client['components']['metric']['name']);
    }
}
