<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('issued_at');
            $table->jsonb('snapshot');
            $table->string('status', 20)->default('VALID');
            $table->foreignId('supersedes_receipt_id')->nullable()->constrained('receipts')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['payment_id', 'status']);
            $table->index('issued_at');
            $table->index('supersedes_receipt_id');
        });
        // Both production PostgreSQL and isolated SQLite enforce one valid receipt.
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX receipts_one_valid_per_payment ON receipts (payment_id) WHERE status = 'VALID'");
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE receipts ADD CONSTRAINT receipts_number_check CHECK (number ~ '^AQ-RCT-[0-9]{4}(0[1-9]|1[0-2])-[0-9]{5}$' AND right(number, 5) <> '00000')");
            DB::statement("ALTER TABLE receipts ADD CONSTRAINT receipts_status_check CHECK ((status = 'VALID' AND void_reason IS NULL AND voided_by IS NULL AND voided_at IS NULL) OR (status = 'VOIDED' AND void_reason IS NOT NULL AND length(trim(void_reason)) > 0 AND voided_by IS NOT NULL AND voided_at IS NOT NULL AND voided_at >= issued_at))");
            DB::statement('ALTER TABLE receipts ADD CONSTRAINT receipts_supersedes_check CHECK (supersedes_receipt_id IS NULL OR supersedes_receipt_id <> id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
