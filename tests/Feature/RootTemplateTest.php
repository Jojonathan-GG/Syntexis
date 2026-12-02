<?php

namespace Tests\Feature;

use Tests\TestCase;

class RootTemplateTest extends TestCase
{
    public function test_root_template_restores_theme_before_first_paint(): void
    {
        $response = $this->get('/login');

        $response->assertOk()->assertSee('syntexis-theme', false);

        $content = $response->getContent();

        $themeScriptPosition = strpos($content, 'syntexis-theme');
        $inertiaRootPosition = strpos($content, 'id="app"');

        $this->assertNotFalse($themeScriptPosition);
        $this->assertNotFalse($inertiaRootPosition);
        $this->assertLessThan(
            $inertiaRootPosition,
            $themeScriptPosition,
            'The theme restoration script must render before the Inertia root element.',
        );
    }

    public function test_root_template_does_not_load_figtree(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('fonts.bunny.net', false);
    }
}
