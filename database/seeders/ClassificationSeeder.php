<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\ConcessionaireClassification;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClassificationSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()
            ->where('role', UserRole::ADMIN->value)
            ->where('status', 'ACTIVE')
            ->orderBy('id')
            ->first();

        if (! $admin) {
            throw new RuntimeException(
                'An active administrator account is required before seeding classifications.'
            );
        }

        $classifications = [
            [
                'code' => 'RES',
                'name' => 'Residential',
                'description' => 'Classification for residential water connections.',
            ],
            [
                'code' => 'COM',
                'name' => 'Commercial',
                'description' => 'Classification for commercial water connections.',
            ],
            [
                'code' => 'INS',
                'name' => 'Institutional',
                'description' => 'Classification for institutional water connections.',
            ],
            [
                'code' => 'IND',
                'name' => 'Industrial',
                'description' => 'Classification for industrial water connections.',
            ],
        ];

        DB::transaction(function () use ($classifications, $admin) {
            foreach ($classifications as $classification) {
                ConcessionaireClassification::updateOrCreate(
                    ['code' => $classification['code']],
                    [
                        'name' => $classification['name'],
                        'description' => $classification['description'],
                        'status' => ConcessionaireClassification::STATUS_ACTIVE,
                        'created_by' => $admin->id,
                    ]
                );
            }
        });

        $this->command?->info(
            'Four AQUORA classifications have been seeded successfully.'
        );
    }
}
