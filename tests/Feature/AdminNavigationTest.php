<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\AdminNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');
        $this->admin = User::factory()->create(['auth_source' => 'local', 'is_admin' => true, 'is_active' => true]);
    }

    public function test_every_navigation_entry_points_to_an_existing_route(): void
    {
        foreach (AdminNavigation::sections() as $section) {
            foreach ($section['items'] as $item) {
                $this->assertNotEmpty(route($item['route']), $item['label']);
            }
        }
    }

    public function test_every_main_page_opens_and_shows_its_section_tabs(): void
    {
        foreach (AdminNavigation::sections() as $section) {
            foreach ($section['items'] as $item) {
                $response = $this->actingAs($this->admin)->get(route($item['route']));

                $response->assertOk();

                if (count($section['items']) > 1) {
                    foreach ($section['items'] as $sibling) {
                        $response->assertSee($sibling['label']);
                    }
                }
            }
        }
    }

    public function test_sidebar_lists_only_the_sections(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk();

        foreach (['Übersicht', 'Benutzer', 'Anmeldung', 'Anwendungen', 'Protokoll', 'System'] as $label) {
            $response->assertSee($label);
        }
    }

    public function test_detail_pages_have_no_section_tabs(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.show', $this->admin))
            ->assertOk()
            ->assertDontSee('aria-label="Benutzer"', false);

        $this->actingAs($this->admin)->get(route('admin.directories.create'))
            ->assertOk()
            ->assertDontSee('aria-label="Anmeldung"', false);
    }

    public function test_current_section_is_found_from_the_route(): void
    {
        $this->actingAs($this->admin)->get(route('admin.kerberos.index'));

        $current = AdminNavigation::current();

        $this->assertSame('login', $current['key']);
        $this->assertSame('Windows-Anmeldung', $current['item']['label']);
    }

    public function test_windows_login_is_only_switched_in_one_place(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertDontSee('name="windows_sso_enabled"', false);

        $this->actingAs($this->admin)->get(route('admin.kerberos.index'))
            ->assertOk()
            ->assertSee('name="windows_sso_enabled"', false);
    }
}
