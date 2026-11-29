<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class UiIconTest extends TestCase
{
    public function test_an_animated_icon_is_hidden_from_assistive_tech(): void
    {
        $html = Blade::render('<x-ui-icon name="bell" class="h-4 w-4" />');

        $this->assertStringContainsString('animated-lucide-bell', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }

    public function test_the_static_fallback_icon_is_hidden_from_assistive_tech_too(): void
    {
        // «anchor» no tiene versión animada: se dibuja con blade-lucide-icons.
        $html = Blade::render('<x-ui-icon name="anchor" class="h-4 w-4" />');

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringNotContainsString('animated-lucide-', $html);
        $this->assertMatchesRegularExpression('/<svg[^>]*aria-hidden="true"/', $html);
        $this->assertStringContainsString('h-4 w-4', $html);
    }
}
