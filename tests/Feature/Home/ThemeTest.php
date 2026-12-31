<?php

namespace Tests\Feature\Home;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Mode clair ou sombre : le réglage et son bouton sont sur toutes les pages. */
class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_full_page_loads_the_theme(): void
    {
        $pages = collect(File::allFiles(resource_path('views')))->filter(fn ($file) => str_contains($file->getContents(), '<!DOCTYPE html>'));

        $this->assertGreaterThan(9, $pages->count());
        foreach ($pages as $page) {
            $this->assertStringContainsString('<x-theme ', $page->getContents(), $page->getRelativePathname());
            // Les écrans de salle portent le bouton dans leur propre barre.
            if ($page->getRelativePathname() !== 'layouts/screen.blade.php') {
                $this->assertStringContainsString('<x-theme-toggle', $page->getContents(), $page->getRelativePathname());
            }
        }
        foreach (['desk', 'scoreboard', 'call-screen'] as $screen) {
            $this->assertStringContainsString('<x-theme-toggle hall', File::get(resource_path("views/competition/{$screen}.blade.php")), $screen);
        }
    }

    public function test_visitors_can_switch_the_theme_even_on_an_error_page(): void
    {
        foreach (['/' => 200, '/connexion' => 200, '/calendrier' => 200, '/page-inconnue' => 404] as $url => $status) {
            $this->get($url)->assertStatus($status)->assertSee('data-theme-toggle aria-pressed', false)->assertSee("localStorage.getItem('judo-mode')", false);
        }
    }
}
