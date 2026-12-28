<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('concessionaire_classifications', function (Blueprint $table) {
            $table->id();

            $table->string('code', 20)->unique();
            $table->string('name', 100)->unique();

            $table->text('description')->nullable();

            $table->string('status', 20)->default('ACTIVE');

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampsTz();
        });

        // PostgreSQL-specific database constraint.
        // SQLite tests use application-level validation.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE concessionaire_classifications
                ADD CONSTRAINT concessionaire_classifications_status_check
                CHECK (status IN ('ACTIVE', 'INACTIVE'))
            ");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE concessionaire_classifications
                DROP CONSTRAINT IF EXISTS concessionaire_classifications_status_check
            ");
        }

        Schema::dropIfExists('concessionaire_classifications');
    }
};
