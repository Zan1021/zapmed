<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The home page "Treatments" mega menu must be on every treatment page, built from the same list as the home page.
 */
class TreatmentMegaMenuTest extends TestCase
{
    use RefreshDatabase;

    private const CATEGORY_PAGES = ['weight-loss', 'womens-health', 'mens-health', 'sexual-health', 'hair-loss', 'skincare', 'general-health'];

    public function test_every_category_page_has_the_mega_menu_with_all_categories(): void
    {
        foreach (self::CATEGORY_PAGES as $slug) {
            $html = $this->get('/' . $slug)->assertOk()->getContent();

            $this->assertStringContainsString('data-zmx-trigger', $html, "{$slug}: no Treatments trigger");
            $this->assertStringContainsString('id="zmx-panel"', $html, "{$slug}: no mega panel");
            $this->assertSame(1, substr_count($html, 'data-zmx-trigger role='), "{$slug}: trigger should appear once");

            foreach (config('mega_menu.categories') as $cat) {
                $this->assertStringContainsString('href="' . $cat['href'] . '" class="zm-mega-tile"', $html, "{$slug}: missing {$cat['name']}");
            }
        }
    }

    public function test_the_old_plain_treatments_links_are_gone(): void
    {
        foreach (self::CATEGORY_PAGES as $slug) {
            $html = $this->get('/' . $slug)->getContent();

            $this->assertDoesNotMatchRegularExpression('/<a href="#(plans|options)">Treatments<\/a>/', $html, "{$slug}: plain Treatments link is back");
        }
    }

    public function test_the_trigger_sits_right_after_home_in_the_header_nav(): void
    {
        foreach (self::CATEGORY_PAGES as $slug) {
            $html = $this->get('/' . $slug)->getContent();

            $this->assertMatchesRegularExpression('/<a href="\/">Home<\/a>\s*<a href="\/" class="zmx-trigger"/', $html, "{$slug}: trigger not after Home");
        }
    }

    public function test_individual_treatment_pages_have_the_mega_menu_too(): void
    {
        $html = $this->get('/acne-treatment')->assertOk()->getContent();

        $this->assertStringContainsString('data-zmx-trigger', $html);
        $this->assertStringContainsString('id="zmx-panel"', $html);
        $this->assertStringContainsString('href="/weight-loss" class="zm-mega-tile"', $html);
    }

    public function test_home_page_menu_still_lists_the_same_categories(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach (config('mega_menu.categories') as $cat) {
            $this->assertStringContainsString('href="' . $cat['href'] . '" class="zm-mega-tile"', $html);
        }
    }
}