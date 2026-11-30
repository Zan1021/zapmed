<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Safety net for the admin area: every admin page must open for an admin, stay closed to everyone else, and be
 * reachable from the sidebar (so nothing new is built and then forgotten).
 */
class AdminPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** Admin routes that are downloads or sub-pages, so they are not menu items. */
    private const NOT_IN_MENU = [
        'admin.product-list.export',
        'admin.reports.export',
        'admin.staff-profile',
        'admin.question-bank.categories',
    ];

    /**
     * @return array<string, LaravelRoute> GET routes under /admin that need no URL parameters, keyed by route name.
     */
    private function adminPages(): array
    {
        $pages = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || ! in_array('GET', $route->methods(), true)) {
                continue;
            }
            if (! str_starts_with($route->uri(), 'admin')) {
                continue;
            }
            if (str_contains($route->uri(), '{') && ! str_contains($route->uri(), '{slug?}')) {
                continue;
            }
            $pages[$name] = $route;
        }

        return $pages;
    }

    public function test_every_admin_page_opens_for_an_admin(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->assertNotEmpty($this->adminPages());

        $failures = [];
        foreach ($this->adminPages() as $name => $route) {
            $response = $this->actingAs($admin)->get('/'.ltrim(str_replace('{slug?}', '', $route->uri()), '/'));
            if ($response->getStatusCode() !== 200) {
                $failures[] = $name.' returned '.$response->getStatusCode();
            }
        }

        $this->assertSame([], $failures, "These admin pages did not open:\n".implode("\n", $failures));
    }

    public function test_admin_pages_are_closed_to_patients_and_guests(): void
    {
        $patient = User::factory()->create(['role' => UserRole::Patient]);

        $leaks = [];
        foreach ($this->adminPages() as $name => $route) {
            $uri = '/'.ltrim(str_replace('{slug?}', '', $route->uri()), '/');
            // coach pages live under /admin for admins and coaches only; patients must still be refused.
            $asPatient = $this->actingAs($patient)->get($uri)->getStatusCode();
            if ($asPatient === 200) {
                $leaks[] = $name.' opened for a patient';
            }
            auth()->logout();
            $asGuest = $this->get($uri)->getStatusCode();
            if ($asGuest === 200) {
                $leaks[] = $name.' opened for a guest';
            }
        }

        $this->assertSame([], $leaks, implode("\n", $leaks));
    }

    public function test_every_admin_page_has_a_sidebar_link(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $html = $this->actingAs($admin)->get(route('admin.dashboard'))->getContent();

        $missing = [];
        foreach ($this->adminPages() as $name => $route) {
            if (in_array($name, self::NOT_IN_MENU, true)) {
                continue;
            }
            $uri = '/'.ltrim(str_replace('{slug?}', '', $route->uri()), '/');
            if (! str_contains($html, 'href="'.url($uri).'"') && ! str_contains($html, 'href="'.rtrim(url($uri), '/').'"')) {
                $missing[] = $name.' ('.$uri.')';
            }
        }

        $this->assertSame([], $missing, "No sidebar link for:\n".implode("\n", $missing));
    }
}
