<?php

namespace Tests\Feature;

use App\Support\ErrorPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_address_shows_the_branded_404_page(): void
    {
        $this->get('/gibt-es-nicht')
            ->assertNotFound()
            ->assertSee('Seite nicht gefunden')
            ->assertSee('Zur Startseite')
            ->assertSee('idp-login-card', false)
            ->assertDontSee('The route');
    }

    public function test_forbidden_page_shows_the_message_given_by_the_application(): void
    {
        Route::get('/_test/verboten', fn () => abort(403, 'Nur für Administratoren.'));

        $this->get('/_test/verboten')
            ->assertForbidden()
            ->assertSee('Kein Zugriff')
            ->assertSee('Nur für Administratoren.');
    }

    public function test_server_errors_do_not_leak_details(): void
    {
        Route::get('/_test/kaputt', fn () => throw new \RuntimeException('geheimes Detail'));

        config(['app.debug' => false]);

        $this->get('/_test/kaputt')
            ->assertStatus(500)
            ->assertSee('Es ist ein Fehler aufgetreten')
            ->assertDontSee('geheimes Detail');
    }

    public function test_json_requests_keep_the_json_answer(): void
    {
        $this->getJson('/gibt-es-nicht')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_hint_hides_framework_texts(): void
    {
        $this->assertNull(ErrorPage::hint(new HttpException(403, 'This action is unauthorized.')));
        $this->assertNull(ErrorPage::hint(new HttpException(404, 'No query results for model [App\Models\User] 5')));
        $this->assertNull(ErrorPage::hint(new HttpException(405, 'The GET method is not supported for route x.')));
        $this->assertNull(ErrorPage::hint(new HttpException(403)));
        $this->assertSame('Eigene Meldung', ErrorPage::hint(new HttpException(403, 'Eigene Meldung')));
        $this->assertNull(ErrorPage::hint(new \RuntimeException('intern')));
    }
}
