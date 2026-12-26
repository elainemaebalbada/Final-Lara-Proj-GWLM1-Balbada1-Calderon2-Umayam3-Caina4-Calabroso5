<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeding_creates_employees_and_settings(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 10);
        $this->assertDatabaseCount('system_settings', 7);
        $this->assertSame(15, app(SystemSettingService::class)->paymentAllowanceDays());
    }

    public function test_reseeding_preserves_custom_allowance_and_audit_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->admin()->create();
        $service = app(SystemSettingService::class);
        $service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 20,
        );

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 11);
        $this->assertDatabaseCount('system_settings', 7);
        $this->assertSame(20, $service->paymentAllowanceDays());
        $this->assertEquals($admin->id, SystemSetting::where('setting_key', 'payment_allowance_days')->firstOrFail()->updated_by);
        $this->assertDatabaseCount('activity_logs', 1);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'SYSTEM_SETTING_UPDATED',
            'entity_key' => 'payment_allowance_days',
            'user_id' => $admin->id,
        ]);
    }
}
