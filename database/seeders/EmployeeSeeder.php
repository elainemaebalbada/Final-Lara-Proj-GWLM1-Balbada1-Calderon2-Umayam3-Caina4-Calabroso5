<?php

namespace Database\Seeders;

use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'Demo employees may only be seeded in local or testing environments.'
            );
        }

        $employees = [
            ['AQ-EMP-0001', 'Maria', 'Santos', 'admin', null],
            ['AQ-EMP-0002', 'Daniel', 'Reyes', 'admin2', null],

            ['AQ-EMP-0003', 'Angela', 'Cruz', 'collector',
                StaffDesignation::COLLECTOR],

            ['AQ-EMP-0004', 'Mark', 'Garcia', 'collector2',
                StaffDesignation::COLLECTOR],

            ['AQ-EMP-0005', 'Sofia', 'Mendoza', 'collector3',
                StaffDesignation::COLLECTOR],

            ['AQ-EMP-0006', 'James', 'Flores', 'treasurer',
                StaffDesignation::TREASURER],

            ['AQ-EMP-0007', 'Patricia', 'Ramos', 'treasurer2',
                StaffDesignation::TREASURER],

            ['AQ-EMP-0008', 'John', 'Villanueva', 'reader',
                StaffDesignation::METER_READER],

            ['AQ-EMP-0009', 'Carlo', 'Bautista', 'reader2',
                StaffDesignation::METER_READER],

            ['AQ-EMP-0010', 'Andrea', 'Torres', 'reader3',
                StaffDesignation::METER_READER],
        ];

        DB::transaction(function () use ($employees) {
            foreach ($employees as $record) {
                [
                    $employeeNumber,
                    $firstName,
                    $lastName,
                    $username,
                    $designation,
                ] = $record;

                $email = $username.'@aquora.test';

                $existing = User::where(
                    'employee_number',
                    $employeeNumber
                )->first();

                if ($existing) {
                    if ($existing->email !== $email) {
                        throw new RuntimeException(
                            'Employee number conflict: '.$employeeNumber
                        );
                    }

                    continue;
                }

                if (User::where('email', $email)->exists()) {
                    throw new RuntimeException(
                        'Employee email conflict: '.$email
                    );
                }

                $employee = new User();

                $employee->forceFill([
                    'employee_number' => $employeeNumber,
                    'name' => $firstName.' '.$lastName,
                    'first_name' => $firstName,
                    'middle_name' => null,
                    'last_name' => $lastName,
                    'email' => $email,
                    'contact_number' => null,

                    'password' => Hash::make('AquoraDemo@'.substr($employeeNumber, -4)),

                    'role' => $designation === null
                        ? UserRole::ADMIN
                        : UserRole::STAFF,

                    'designation' => $designation,
                    'status' => UserStatus::ACTIVE,
                    'must_change_password' => true,
                    'email_verified_at' => now(),
                    'last_login_at' => null,
                ]);

                $employee->save();
            }
        });

        $this->command?->info(
            'AQUORA demonstration employee seeding completed.'
        );
    }
}
