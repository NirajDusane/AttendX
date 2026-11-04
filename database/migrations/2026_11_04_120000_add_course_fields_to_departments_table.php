<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A department row doubles as the course (name + length), so course properties live here.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            // Optional short code, e.g. "BCA"
            $table->string('code', 20)->nullable()->unique()->after('name');

            // 'semester' = 2 periods per year, 'year' = 1 period per year (validated in the application)
            $table->string('structure_type', 10)->default('semester')->after('no_of_years');

            // Inactive departments stay in the database but accept no new HODs
            $table->boolean('is_active')->default(true)->after('structure_type');
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique('departments_code_unique');
            $table->dropColumn(['code', 'structure_type', 'is_active']);
        });
    }
};
