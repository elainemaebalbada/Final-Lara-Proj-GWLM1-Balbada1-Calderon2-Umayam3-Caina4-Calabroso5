<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'setting_key' => 'payment_allowance_days',
                'setting_value' => 15,
                'description' => 'Number of days allowed for payment of newly issued water bills.',
                'is_editable' => true,
            ],
            [
                'setting_key' => 'application_name',
                'setting_value' => 'AQUORA',
                'description' => 'Official application name.',
                'is_editable' => false,
            ],
            [
                'setting_key' => 'currency',
                'setting_value' => 'PHP',
                'description' => 'Currency used for billing and financial transactions.',
                'is_editable' => false,
            ],
            [
                'setting_key' => 'timezone',
                'setting_value' => 'Asia/Manila',
                'description' => 'Operational timezone used for business dates and periods.',
                'is_editable' => false,
            ],
            [
                'setting_key' => 'consumption_unit',
                'setting_value' => 'm3',
                'description' => 'Standard unit of water consumption in cubic meters.',
                'is_editable' => false,
            ],
            [
                'setting_key' => 'abnormal_consumption_multiplier',
                'setting_value' => 2,
                'description' => 'Multiplier used when identifying potentially abnormal water consumption.',
                'is_editable' => false,
            ],
            [
                'setting_key' => 'abnormal_consumption_periods',
                'setting_value' => 3,
                'description' => 'Number of historical consumption periods used for abnormal consumption evaluation.',
                'is_editable' => false,
            ],
        ];

        DB::transaction(function () use ($settings): void {
            foreach ($settings as $setting) {
                SystemSetting::query()->firstOrCreate(
                    [
                        'setting_key' => $setting['setting_key'],
                    ],
                    [
                        'setting_value' => $setting['setting_value'],
                        'description' => $setting['description'],
                        'is_editable' => $setting['is_editable'],
                        'updated_by' => null,
                    ],
                );
            }
        });
    }
}
