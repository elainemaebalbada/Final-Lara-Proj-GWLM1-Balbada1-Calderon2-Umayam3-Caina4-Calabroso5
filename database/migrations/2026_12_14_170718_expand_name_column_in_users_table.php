<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 320)->change();
        });
    }

    public function down(): void
    {
        $hasLongNames = DB::table('users')
            ->whereRaw('length(name) > ?', [255])
            ->exists();

        if ($hasLongNames) {
            throw new RuntimeException(
                'Cannot reduce name length while longer names exist.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 255)->change();
        });
    }
};
