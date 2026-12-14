<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);

        Route::middleware('web')
            ->get('/_error-test/{code}', function (int $code) {
                abort($code);
            });
    }

    public function test_forbidden_page_is_branded(): void
    {
        $this->get('/_error-test/403')
            ->assertForbidden()
            ->assertSee('AQUORA')
            ->assertSee('Access Denied');
    }

    public function test_missing_page_is_branded(): void
    {
        $this->get('/nonexistent-aquora-page')
            ->assertNotFound()
            ->assertSee('Page Not Found')
            ->assertSee('Return to Sign In');
    }

    public function test_expired_session_page_is_branded(): void
    {
        $this->get('/_error-test/419')
            ->assertStatus(419)
            ->assertSee('Session Expired');
    }

    public function test_rate_limit_page_is_branded(): void
    {
        $this->get('/_error-test/429')
            ->assertStatus(429)
            ->assertSee('Too Many Requests');
    }

    public function test_internal_error_page_is_branded(): void
    {
        $this->get('/_error-test/500')
            ->assertStatus(500)
            ->assertSee('Something Went Wrong');
    }

    public function test_unavailable_page_is_branded(): void
    {
        $this->get('/_error-test/503')
            ->assertStatus(503)
            ->assertSee('Service Unavailable');
    }

    public function test_authenticated_employee_can_return_to_dashboard(): void
    {
        $employee = User::factory()->collector()->create();

        $this->actingAs($employee)
            ->get('/_error-test/403')
            ->assertForbidden()
            ->assertSee('Return to Dashboard');
    }
}
