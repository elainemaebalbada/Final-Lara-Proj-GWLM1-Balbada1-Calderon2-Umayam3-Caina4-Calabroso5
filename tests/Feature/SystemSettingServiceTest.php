<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettingService;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;
use UnexpectedValueException;

class SystemSettingServiceTest extends TestCase
{
    use RefreshDatabase;

    private SystemSettingService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemSettingSeeder::class);

        $this->service = app(SystemSettingService::class);
    }

    public function test_seeder_creates_seven_settings(): void
    {
        $this->assertDatabaseCount('system_settings', 7);
    }

    public function test_default_setting_values_are_correct(): void
    {
        $expected = [
            'payment_allowance_days' => 15,
            'application_name' => 'AQUORA',
            'currency' => 'PHP',
            'timezone' => 'Asia/Manila',
            'consumption_unit' => 'm3',
            'abnormal_consumption_multiplier' => 2,
            'abnormal_consumption_periods' => 3,
        ];

        foreach ($expected as $key => $value) {
            $this->assertSame(
                $value,
                $this->service->get($key)
            );
        }
    }

    public function test_only_payment_allowance_is_editable(): void
    {
        $this->assertSame(
            ['payment_allowance_days'],
            SystemSetting::query()
                ->editable()
                ->pluck('setting_key')
                ->all()
        );

        $this->assertSame(
            6,
            SystemSetting::query()->readOnly()->count()
        );
    }

    public function test_repeated_seeding_does_not_duplicate_settings(): void
    {
        $this->seed(SystemSettingSeeder::class);

        $this->assertDatabaseCount('system_settings', 7);
    }

    public function test_repeated_seeding_preserves_modified_setting(): void
    {
        $admin = User::factory()->admin()->create();

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 30,
        );

        $this->seed(SystemSettingSeeder::class);

        $this->assertSame(
            30,
            $this->service->paymentAllowanceDays()
        );

        $setting = SystemSetting::query()
            ->where('setting_key', 'payment_allowance_days')
            ->firstOrFail();

        $this->assertEquals(
            $admin->id,
            $setting->updated_by
        );
    }

    public function test_payment_allowance_can_be_retrieved(): void
    {
        $this->assertSame(
            15,
            $this->service->paymentAllowanceDays()
        );
    }

    public function test_abnormal_consumption_multiplier_can_be_retrieved(): void
    {
        $this->assertSame(
            2,
            $this->service->abnormalConsumptionMultiplier()
        );
    }

    public function test_abnormal_consumption_periods_can_be_retrieved(): void
    {
        $this->assertSame(
            3,
            $this->service->abnormalConsumptionPeriods()
        );
    }

    public function test_all_settings_can_be_retrieved(): void
    {
        $this->assertCount(
            7,
            $this->service->all()
        );
    }

    public function test_missing_setting_raises_exception(): void
    {
        $this->expectException(
            ModelNotFoundException::class
        );

        $this->service->get('unknown_setting');
    }

    public function test_administrator_can_update_payment_allowance(): void
    {
        $admin = User::factory()->admin()->create();

        $setting = $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 30,
        );

        $this->assertSame(
            30,
            $setting->setting_value
        );

        $this->assertEquals(
            $admin->id,
            $setting->updated_by
        );

        $this->assertSame(
            30,
            $this->service->paymentAllowanceDays()
        );
    }

    public function test_numeric_string_is_normalized_to_integer(): void
    {
        $admin = User::factory()->admin()->create();

        $setting = $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: '20',
        );

        $this->assertSame(
            20,
            $setting->setting_value
        );
    }

    public function test_collector_cannot_update_settings(): void
    {
        $collector = User::factory()
            ->collector()
            ->create();

        $this->expectException(
            AuthorizationException::class
        );

        $this->service->update(
            actor: $collector,
            key: 'payment_allowance_days',
            value: 30,
        );
    }

    public function test_treasurer_cannot_update_settings(): void
    {
        $treasurer = User::factory()
            ->treasurer()
            ->create();

        $this->expectException(
            AuthorizationException::class
        );

        $this->service->update(
            actor: $treasurer,
            key: 'payment_allowance_days',
            value: 30,
        );
    }

    public function test_meter_reader_cannot_update_settings(): void
    {
        $reader = User::factory()
            ->meterReader()
            ->create();

        $this->expectException(
            AuthorizationException::class
        );

        $this->service->update(
            actor: $reader,
            key: 'payment_allowance_days',
            value: 30,
        );
    }

    public function test_inactive_administrator_cannot_update_settings(): void
    {
        $admin = User::factory()
            ->admin()
            ->inactive()
            ->create();

        $this->expectException(
            AuthorizationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 30,
        );
    }

    public function test_administrator_with_temporary_password_cannot_update_settings(): void
    {
        $admin = User::factory()
            ->admin()
            ->requiresPasswordChange()
            ->create();

        $this->expectException(
            AuthorizationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 30,
        );
    }

    public function test_read_only_setting_cannot_be_updated(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(
            ValidationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'currency',
            value: 'USD',
        );
    }

    public function test_zero_payment_allowance_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(
            ValidationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 0,
        );
    }

    public function test_negative_payment_allowance_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(
            ValidationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: -5,
        );
    }

    public function test_decimal_payment_allowance_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(
            ValidationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 15.5,
        );
    }

    public function test_non_numeric_payment_allowance_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(
            ValidationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 'invalid',
        );
    }

    public function test_boolean_payment_allowance_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(
            ValidationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: true,
        );
    }

    public function test_null_payment_allowance_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(
            ValidationException::class
        );

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: null,
        );
    }

    public function test_setting_update_creates_audit_record(): void
    {
        $admin = User::factory()->admin()->create();

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 30,
            reason: 'Approved payment allowance adjustment.',
            ipAddress: '127.0.0.1',
        );

        $audit = ActivityLog::query()
            ->where('action', 'SYSTEM_SETTING_UPDATED')
            ->firstOrFail();

        $this->assertEquals(
            $admin->id,
            $audit->user_id
        );

        $this->assertSame(
            'system_settings',
            $audit->entity_type
        );

        $this->assertSame(
            'payment_allowance_days',
            $audit->entity_key
        );

        $this->assertSame(
            15,
            $audit->old_values['setting_value']
        );

        $this->assertSame(
            30,
            $audit->new_values['setting_value']
        );

        $this->assertSame(
            'Approved payment allowance adjustment.',
            $audit->reason
        );

        $this->assertSame(
            '127.0.0.1',
            $audit->ip_address
        );
    }

    public function test_unchanged_value_does_not_create_audit_record(): void
    {
        $admin = User::factory()->admin()->create();

        $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 15,
        );

        $this->assertDatabaseMissing(
            'activity_logs',
            [
                'action' => 'SYSTEM_SETTING_UPDATED',
            ]
        );
    }

    public function test_setting_update_rolls_back_when_audit_fails(): void
    {
        $admin = User::factory()->admin()->create();

        try {
            $this->service->update(
                actor: $admin,
                key: 'payment_allowance_days',
                value: 30,
                ipAddress: 'invalid-ip',
            );

            $this->fail(
                'An invalid IP address should cause audit failure.'
            );
        } catch (InvalidArgumentException) {
            $this->assertSame(
                15,
                $this->service->paymentAllowanceDays()
            );

            $setting = SystemSetting::query()
                ->where(
                    'setting_key',
                    'payment_allowance_days'
                )
                ->firstOrFail();

            $this->assertNull(
                $setting->updated_by
            );

            $this->assertDatabaseMissing(
                'activity_logs',
                [
                    'action' => 'SYSTEM_SETTING_UPDATED',
                ]
            );
        }
    }

    public function test_setting_key_cannot_be_modified(): void
    {
        $setting = SystemSetting::query()
            ->where(
                'setting_key',
                'payment_allowance_days'
            )
            ->firstOrFail();

        $this->expectException(
            LogicException::class
        );

        $setting->update([
            'setting_key' => 'new_setting_key',
        ]);
    }

    public function test_setting_editability_cannot_be_modified(): void
    {
        $setting = SystemSetting::query()
            ->where('setting_key', 'currency')
            ->firstOrFail();

        $this->expectException(
            LogicException::class
        );

        $setting->update([
            'is_editable' => true,
        ]);
    }

    public function test_read_only_value_cannot_be_modified_directly(): void
    {
        $setting = SystemSetting::query()
            ->where('setting_key', 'currency')
            ->firstOrFail();

        $this->expectException(
            LogicException::class
        );

        $setting->update([
            'setting_value' => 'USD',
        ]);
    }

    public function test_system_setting_cannot_be_deleted(): void
    {
        $setting = SystemSetting::query()
            ->where('setting_key', 'currency')
            ->firstOrFail();

        $this->expectException(
            LogicException::class
        );

        $setting->delete();
    }

    public function test_updated_by_relationship_is_available(): void
    {
        $admin = User::factory()->admin()->create();

        $setting = $this->service->update(
            actor: $admin,
            key: 'payment_allowance_days',
            value: 25,
        );

        $this->assertTrue(
            $setting->updatedBy->is($admin)
        );
    }

    public function test_invalid_stored_integer_value_is_detected(): void
    {
        $setting = SystemSetting::query()
            ->where(
                'setting_key',
                'payment_allowance_days'
            )
            ->firstOrFail();

        $setting->update([
            'setting_value' => 'invalid',
        ]);

        $this->expectException(
            UnexpectedValueException::class
        );

        $this->service->paymentAllowanceDays();
    }
}
