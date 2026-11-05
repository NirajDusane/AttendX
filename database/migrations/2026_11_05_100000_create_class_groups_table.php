<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A class group is one class of one course in one academic session:
     * Department + Academic Session + Period (semester or year) + optional Division.
     */
    public function up(): void
    {
        Schema::create('class_groups', function (Blueprint $table) {
            $table->id();

            // RESTRICT on purpose: a department or session with classes can never be deleted by accident.
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();

            // Semester or year number; the upper limit comes from the department (validated in the application).
            $table->unsignedSmallInteger('period_number');
            $table->string('division', 10)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // A UNIQUE index treats every NULL as different, so "no division" would never clash.
            // This generated column turns NULL into '' so the index also stops two no-division groups.
            $table->string('division_key', 10)->storedAs("COALESCE(`division`, '')");

            $table->unique(
                ['department_id', 'academic_session_id', 'period_number', 'division_key'],
                'class_groups_unique_class'
            );
            $table->index(['department_id', 'is_active']);
        });

        DB::statement('ALTER TABLE class_groups ADD CONSTRAINT class_groups_period_positive CHECK (period_number >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('class_groups');
    }
};
