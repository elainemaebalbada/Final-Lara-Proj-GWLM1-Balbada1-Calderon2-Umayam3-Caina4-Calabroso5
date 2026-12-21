<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_connections', function (Blueprint $table) {
            $table->id();

            $table->string('connection_number', 40)->unique();
            $table->text('service_address');
            $table->string('barangay', 100);
            $table->date('connection_date');
            $table->string('status', 20)->default('ACTIVE');

            $table->foreignId('registered_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->integer('current_ownership_version')->default(1);

            $table->timestampsTz();
        });

        // PostgreSQL-specific database constraints.
        // SQLite test databases skip these statements.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE service_connections
                ADD CONSTRAINT service_connections_status_check
                CHECK (status IN ('ACTIVE', 'DISCONNECTED', 'INACTIVE'))
            ");

            DB::statement('
                ALTER TABLE service_connections
                ADD CONSTRAINT service_connections_ownership_version_check
                CHECK (current_ownership_version > 0)
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_connections');
    }
};
