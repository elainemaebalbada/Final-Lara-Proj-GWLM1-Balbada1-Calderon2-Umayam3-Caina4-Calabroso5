<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogControllerTest extends TestCase
{
    use RefreshDatabase;

    private function entry(User $actor, string $action = 'EMPLOYEE_UPDATED'): ActivityLog
    {
        return app(AuditService::class)->record(
            $actor, $action, 'users', $actor->id, 'Employee record reviewed',
            reason: 'Verified <record>',
        );
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('activity-logs.index'))->assertRedirect(route('login'));
        $this->get(route('activity-logs.show', 1))->assertRedirect(route('login'));
    }

    public function test_all_staff_designations_are_denied_even_for_their_own_logs(): void
    {
        foreach (['collector', 'treasurer', 'meterReader'] as $role) {
            $staff = User::factory()->{$role}()->create();
            $log = $this->entry($staff);
            $this->actingAs($staff)->get(route('activity-logs.index'))->assertForbidden();
            $this->get(route('activity-logs.show', $log))->assertForbidden();
        }
    }

    public function test_admin_can_read_details_and_user_text_is_escaped(): void
    {
        $admin = User::factory()->admin()->create();
        $log = $this->entry($admin);
        $this->actingAs($admin)->get(route('activity-logs.show', $log))
            ->assertOk()->assertViewIs('activity-logs.show')
            ->assertViewHas('activity', fn ($row) => $row->is($log))
            ->assertSee('Employee record reviewed')->assertSee('Verified <record>')
            ->assertDontSee('Verified <record>', false);
        $this->assertDatabaseCount('activity_logs', 1);
    }

    public function test_combined_filters_exclude_wrong_action_and_role(): void
    {
        $admin = User::factory()->admin()->create();
        $match = $this->entry($admin);
        $this->entry($admin, 'EMPLOYEE_CREATED');
        $this->entry(User::factory()->collector()->create());
        $this->actingAs($admin)->get(route('activity-logs.index', [
            'actor_role' => 'ADMIN', 'action' => 'EMPLOYEE_UPDATED', 'entity_type' => 'users',
        ]))->assertOk()->assertViewIs('activity-logs.index')
            ->assertViewHas('activities', fn ($page) => $page->getCollection()->modelKeys() === [$match->id]);
    }

    public function test_pagination_preserves_filter_and_returns_oldest_record_last(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->entry($admin);
        for ($i = 0; $i < 15; $i++) {
            $this->entry($admin);
        }
        $this->actingAs($admin)->get(route('activity-logs.index', ['page' => 2, 'actor_role' => 'ADMIN']))
            ->assertOk()->assertViewHas('activities', fn ($page) => $page->total() === 16
                && $page->getCollection()->modelKeys() === [$first->id]
                && str_contains($page->url(1), 'actor_role=ADMIN'));
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->getJson(route('activity-logs.index', [
                'actor_role' => 'UNKNOWN', 'date_from' => '2026-12-02', 'date_to' => '2026-12-01',
                'search' => str_repeat('x', 151),
            ]))->assertUnprocessable()->assertJsonValidationErrors(['actor_role', 'date_to', 'search']);
    }

    public function test_missing_log_returns_404(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('activity-logs.show', 999999))->assertNotFound();
    }
}
