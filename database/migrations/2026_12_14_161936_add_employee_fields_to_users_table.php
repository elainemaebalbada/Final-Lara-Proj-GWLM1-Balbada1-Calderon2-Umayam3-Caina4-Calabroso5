<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->exists()) {
            throw new RuntimeException(
                'Existing users must be reviewed before applying the AQUORA employee migration.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_number', 30)->unique();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('contact_number', 20)->nullable();

            $table->string('role', 20);
            $table->string('designation', 30)->nullable();
            $table->string('status', 20)->default('INACTIVE');

            $table->boolean('must_change_password')->default(true);
            $table->timestampTz('last_login_at')->nullable();

            $table->index(['role', 'designation']);
            $table->index('status');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE users
                ADD CONSTRAINT users_role_designation_check
                CHECK (
                    (role = 'ADMIN' AND designation IS NULL)
                    OR
                    (
                        role = 'STAFF'
                        AND designation IS NOT NULL
                        AND designation IN (
                            'COLLECTOR',
                            'TREASURER',
                            'METER_READER'
                        )
                    )
                )
            ");

            DB::statement("
                ALTER TABLE users
                ADD CONSTRAINT users_status_check
                CHECK (status IN ('ACTIVE', 'INACTIVE'))
            ");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE users
                DROP CONSTRAINT IF EXISTS users_role_designation_check
            ");

            DB::statement("
                ALTER TABLE users
                DROP CONSTRAINT IF EXISTS users_status_check
            ");
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['employee_number']);
            $table->dropIndex(['role', 'designation']);
            $table->dropIndex(['status']);

            $table->dropColumn([
                'employee_number',
                'first_name',
                'middle_name',
                'last_name',
                'contact_number',
                'role',
                'designation',
                'status',
                'must_change_password',
                'last_login_at',
            ]);
        });
    }
};
