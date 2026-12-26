<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\SystemSettingService;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemSettingControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SystemSettingSeeder::class);
    }

    public function test_administrator_sees_all_settings_and_one_editable_value(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('system-settings.index'))
            ->assertOk()
            ->assertViewIs('system-settings.index')
            ->assertSee('Payment allowance (calendar days)')
            ->assertSee('value="15"', false)
            ->assertSee('m³')
            ->assertSee('Asia/Manila')
            ->assertSee('PHP');

        foreach (app(SystemSettingService::class)->all() as $setting) {
            if (! $setting->isEditable()) {
                $response->assertSee($setting->description);
            }
        }

        $this->assertSame(1, substr_count($response->getContent(), 'name="setting_value"'));
    }

    public function test_admin_update_persists_and_records_one_audit_event(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->patch(route('system-settings.update'), [
            'setting_value' => '20',
            'reason' => 'Approved adjustment',
        ])->assertRedirect(route('system-settings.index'))->assertSessionHas('success');

        $this->assertSame(20, app(SystemSettingService::class)->paymentAllowanceDays());
        $log = ActivityLog::where('action', 'SYSTEM_SETTING_UPDATED')->sole();
        $this->assertEquals($admin->id, $log->user_id);
        $this->assertSame('payment_allowance_days', $log->entity_key);
        $this->assertSame(15, $log->old_values['setting_value']);
        $this->assertSame(20, $log->new_values['setting_value']);
        $this->assertSame('Approved adjustment', $log->reason);
        $this->get(route('system-settings.index'))->assertOk()
            ->assertSee('value="20"', false)->assertSee($admin->name);
    }

    public function test_reason_is_optional_and_repeat_save_does_not_duplicate_log(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach ([20, 20] as $days) {
            $this->patch(route('system-settings.update'), ['setting_value' => $days])
                ->assertSessionHasNoErrors()->assertRedirect(route('system-settings.index'));
        }
        $this->assertSame(1, ActivityLog::where('action', 'SYSTEM_SETTING_UPDATED')->count());
    }

    public function test_invalid_input_and_attempted_key_override_leave_settings_intact(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach ([0, -1, '1.5', 'abc', null, true, [15]] as $value) {
            $this->patchJson(route('system-settings.update'), ['setting_value' => $value])
                ->assertUnprocessable()->assertJsonValidationErrors('setting_value');
        }
        $this->patch(route('system-settings.update'), [
            'setting_key' => 'currency',
            'setting_value' => 25,
        ])->assertSessionHasErrors('setting_key');
        $this->assertSame('PHP', app(SystemSettingService::class)->get('currency'));
        $this->assertSame(15, app(SystemSettingService::class)->paymentAllowanceDays());
        $this->assertDatabaseMissing('activity_logs', ['action' => 'SYSTEM_SETTING_UPDATED']);
    }

    public function test_staff_cannot_view_or_update_settings(): void
    {
        foreach (['collector', 'treasurer', 'meterReader'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create());
            $this->get(route('system-settings.index'))->assertForbidden();
            $this->patch(route('system-settings.update'), ['setting_value' => 20])->assertForbidden();
        }
        $this->assertSame(15, app(SystemSettingService::class)->paymentAllowanceDays());
    }

    public function test_guests_cannot_access_settings(): void
    {
        $this->get(route('system-settings.index'))->assertRedirect(route('login'));
        $this->patch(route('system-settings.update'), ['setting_value' => 20])
            ->assertRedirect(route('login'));
    }

    public function test_inactive_admin_cannot_update_settings(): void
    {
        $this->actingAs(User::factory()->admin()->inactive()->create())
            ->patch(route('system-settings.update'), ['setting_value' => 20])
            ->assertRedirect(route('login'));
        $this->assertSame(15, app(SystemSettingService::class)->paymentAllowanceDays());
    }

    public function test_temporary_password_blocks_updates(): void
    {
        $this->actingAs(User::factory()->admin()->requiresPasswordChange()->create())
            ->patchJson(route('system-settings.update'), ['setting_value' => 20])
            ->assertForbidden();
        $this->assertSame(15, app(SystemSettingService::class)->paymentAllowanceDays());
    }
}
