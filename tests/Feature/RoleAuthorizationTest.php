<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth', 'account.active'])
            ->prefix('_authorization-test')
            ->group(function () {

                Route::get('/admin', fn () => response('Allowed'))
                    ->middleware('role:ADMIN');

                Route::get('/staff', fn () => response('Allowed'))
                    ->middleware('role:STAFF');

                Route::get('/collector', fn () => response('Allowed'))
                    ->middleware('designation:COLLECTOR');

                Route::get('/treasurer', fn () => response('Allowed'))
                    ->middleware('designation:TREASURER');

                Route::get('/meter-reader', fn () => response('Allowed'))
                    ->middleware('designation:METER_READER');

                Route::get('/password-protected', fn () => response('Allowed'))
                    ->middleware('password.changed');
            });
    }

    public function test_guest_cannot_access_dashboard(): void
    {
        $this->get('/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_active_user_can_access_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_inactive_user_is_logged_out(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_access_profile(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_administrator_can_access_admin_route(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/admin')
            ->assertOk();
    }

    public function test_staff_cannot_access_admin_route(): void
    {
        $user = User::factory()->collector()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/admin')
            ->assertForbidden();
    }

    public function test_staff_can_access_staff_route(): void
    {
        $user = User::factory()->collector()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/staff')
            ->assertOk();
    }

    public function test_admin_cannot_access_staff_only_route(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/staff')
            ->assertForbidden();
    }

    public function test_collector_can_access_collector_route(): void
    {
        $user = User::factory()->collector()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/collector')
            ->assertOk();
    }

    public function test_collector_cannot_access_treasurer_route(): void
    {
        $user = User::factory()->collector()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/treasurer')
            ->assertForbidden();
    }

    public function test_treasurer_can_access_treasurer_route(): void
    {
        $user = User::factory()->treasurer()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/treasurer')
            ->assertOk();
    }

    public function test_treasurer_cannot_access_collector_route(): void
    {
        $user = User::factory()->treasurer()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/collector')
            ->assertForbidden();
    }

    public function test_meter_reader_can_access_reader_route(): void
    {
        $user = User::factory()->meterReader()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/meter-reader')
            ->assertOk();
    }

    public function test_meter_reader_cannot_access_financial_routes(): void
    {
        $user = User::factory()->meterReader()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/collector')
            ->assertForbidden();

        $this->get('/_authorization-test/treasurer')
            ->assertForbidden();
    }

    public function test_admin_does_not_automatically_bypass_designation(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/collector')
            ->assertForbidden();
    }

    public function test_temporary_password_blocks_json_request(): void
    {
        $user = User::factory()
            ->requiresPasswordChange()
            ->create();

        $this->actingAs($user)
            ->getJson('/_authorization-test/password-protected')
            ->assertForbidden();
    }

    public function test_changed_password_allows_protected_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/_authorization-test/password-protected')
            ->assertOk();
    }
}
