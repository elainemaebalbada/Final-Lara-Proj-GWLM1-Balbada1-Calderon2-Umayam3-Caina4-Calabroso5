<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            EmployeeSeeder::class,
            SystemSettingSeeder::class,
            ClassificationSeeder::class,
        ]);
    }
}
