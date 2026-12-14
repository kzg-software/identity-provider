<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\UpdateChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsNewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('installed', '1');
        Cache::flush();

        config([
            'app.version' => 'v1.0.0',
            'updates.repository' => 'kzg-software/identity-provider',
            'updates.repository_url' => 'https://github.com/kzg-software/identity-provider',
            'updates.token' => null,
        ]);

        $this->admin = User::factory()->create(['auth_source' => 'local', 'is_admin' => true, 'is_active' => true]);

        Http::fake([
            'api.github.com/repos/*/releases/tags/v1.1.0' => Http::response([
                'tag_name' => 'v1.1.0', 'name' => 'v1.1.0', 'body' => "## Neu\n- Hinweisfenster für Administratoren",
                'html_url' => 'https://github.com/kzg-software/identity-provider/releases/tag/v1.1.0', 'published_at' => '2026-10-01T10:00:00Z',
            ], 200),
            'api.github.com/repos/*/releases/latest' => Http::response([
                'tag_name' => 'v1.1.0', 'name' => 'v1.1.0', 'body' => "## Neu\n- Hinweisfenster für Administratoren",
                'html_url' => 'https://github.com/kzg-software/identity-provider/releases/tag/v1.1.0', 'published_at' => '2026-10-01T10:00:00Z',
            ], 200),
            'api.github.com/*' => Http::response('nicht gefunden', 404),
        ]);
    }

    public function test_the_first_visit_shows_nothing_and_only_remembers_the_version(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertDontSee('whats-new-title');

        $this->assertSame('v1.0.0', $this->admin->fresh()->whatsnew_version);
    }

    public function test_after_an_update_the_admin_gets_the_changelog_once(): void
    {
        $this->admin->forceFill(['whatsnew_version' => 'v1.0.0'])->save();
        config(['app.version' => 'v1.1.0']);

        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('whats-new-title');

        $this->actingAs($this->admin)->getJson(route('admin.whats-new.show'))
            ->assertOk()
            ->assertJson(['ok' => true, 'kind' => 'installed', 'title' => 'Neu in v1.1.0'])
            ->assertJsonFragment(['published_at' => '01.10.2026']);

        $this->assertStringContainsString(
            'Hinweisfenster für Administratoren',
            $this->actingAs($this->admin)->getJson(route('admin.whats-new.show'))->json('html')
        );

        $this->actingAs($this->admin)->postJson(route('admin.whats-new.dismiss'), ['kind' => 'installed'])->assertOk();

        $this->assertSame('v1.1.0', $this->admin->fresh()->whatsnew_version);
        $this->actingAs($this->admin)->get(route('admin.settings.edit'))->assertDontSee('whats-new-title');
        $this->actingAs($this->admin)->getJson(route('admin.whats-new.show'))->assertJson(['ok' => false]);
    }

    public function test_an_available_update_is_announced_once_per_version(): void
    {
        $this->admin->forceFill(['whatsnew_version' => 'v1.0.0'])->save();
        UpdateChecker::refresh();

        $this->actingAs($this->admin)->getJson(route('admin.whats-new.show'))
            ->assertJson(['ok' => true, 'kind' => 'available', 'title' => 'Version v1.1.0 ist verfügbar']);

        $this->actingAs($this->admin)->postJson(route('admin.whats-new.dismiss'), ['kind' => 'available'])->assertOk();

        $this->assertSame('v1.1.0', $this->admin->fresh()->update_notice_version);
        $this->actingAs($this->admin)->getJson(route('admin.whats-new.show'))->assertJson(['ok' => false]);
    }

    public function test_an_older_version_after_a_restore_is_not_announced(): void
    {
        $this->admin->forceFill(['whatsnew_version' => 'v1.5.0'])->save();

        $this->actingAs($this->admin)->getJson(route('admin.whats-new.show'))->assertJson(['ok' => false]);

        $this->assertSame('v1.0.0', $this->admin->fresh()->whatsnew_version);
    }

    public function test_development_versions_never_show_it(): void
    {
        config(['app.version' => 'dev']);
        $this->admin->forceFill(['whatsnew_version' => 'v1.0.0'])->save();

        $this->actingAs($this->admin)->getJson(route('admin.whats-new.show'))->assertJson(['ok' => false]);
    }

    public function test_it_is_for_administrators_only(): void
    {
        $user = User::factory()->create(['is_admin' => false, 'is_active' => true]);

        $this->actingAs($user)->getJson(route('admin.whats-new.show'))->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.whats-new.dismiss'), ['kind' => 'installed'])->assertForbidden();
    }

    public function test_missing_release_notes_do_not_break_the_notice(): void
    {
        // v1.2.0 hat im Fake kein Release: GitHub antwortet mit 404.
        $this->admin->forceFill(['whatsnew_version' => 'v1.0.0'])->save();
        config(['app.version' => 'v1.2.0']);

        $this->actingAs($this->admin)->getJson(route('admin.whats-new.show'))
            ->assertOk()
            ->assertJson(['ok' => true, 'html' => null]);
    }
}
