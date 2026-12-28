<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditService;
use App\Support\ManilaDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ManilaDayTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_and_postgres_connection_use_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('UTC', config('database.connections.pgsql.timezone'));
    }

    public function test_manila_new_year_begins_on_previous_utc_date(): void
    {
        $this->assertSame('2026-12-31 16:00:00', ManilaDay::startUtc('2027-01-01')->toDateTimeString());
        $this->assertSame('2027-01-01 16:00:00', ManilaDay::nextStartUtc('2027-01-01')->toDateTimeString());
    }

    public function test_audit_filter_and_today_count_use_manila_midnight(): void
    {
        $admin = User::factory()->admin()->create();
        $ids = [];
        foreach (['2026-12-25 15:59:59', '2026-12-25 16:00:00', '2026-12-26 15:59:59', '2026-12-26 16:00:00'] as $time) {
            $this->travelTo(Carbon::parse($time, 'UTC'));
            $ids[] = app(AuditService::class)->record($admin, 'EMPLOYEE_UPDATED', 'users', $admin->id, 'Date check')->id;
        }
        $this->travelTo(Carbon::parse('2026-12-25 16:01:00', 'UTC'));
        $this->actingAs($admin)->get(route('activity-logs.index', [
            'date_from' => '2026-12-26', 'date_to' => '2026-12-26',
        ]))->assertOk()->assertViewHas('todayActivities', 2)
            ->assertViewHas('activities', fn ($page) => $page->getCollection()->modelKeys() === [$ids[2], $ids[1]]);
        $this->get(route('activity-logs.index', ['date_to' => '2026-12-25']))
            ->assertOk()->assertViewHas('activities', fn ($page) => $page->getCollection()->modelKeys() === [$ids[0]]);
    }

    public function test_correction_request_at_manila_midnight_belongs_to_new_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 16:00:00', 'UTC'));
        $staff = User::factory()->treasurer()->create(['middle_name' => 'Before']);
        $this->actingAs($staff)->post(route('staff-corrections.store'), [
            'field' => 'middle_name', 'value' => 'After', 'reason' => 'Verify date boundary',
        ])->assertRedirect(route('staff-corrections.index'))->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('correction-requests.index', ['date_to' => '2026-12-25']))
            ->assertOk()->assertViewHas('requests', fn ($page) => $page->total() === 0);
        $this->get(route('correction-requests.index', [
            'date_from' => '2026-12-26', 'date_to' => '2026-12-26',
        ]))->assertOk()->assertViewHas('requests', fn ($page) => $page->total() === 1);
    }
}
