<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per teacher per period of time as class teacher of a class group.
     * Rows are never deleted: replacing a teacher sets ended_at on the old row and adds a new one.
     */
    public function up(): void
    {
        Schema::create('class_teacher_assignments', function (Blueprint $table) {
            $table->id();

            // RESTRICT on purpose: history must survive; a teacher or class group with history cannot be deleted.
            $table->foreignId('class_group_id')->constrained('class_groups')->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();

            // Stored in UTC like every other timestamp in the project, shown in IST.
            $table->dateTime('assigned_at');
            $table->dateTime('ended_at')->nullable();

            // Who made the change. If that account is deleted later the history row stays.
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Holds the class group id while the assignment is open and NULL once it has ended.
            // The UNIQUE index below lets the database refuse a second open assignment for the same group.
            $table->unsignedBigInteger('active_group_key')->nullable()
                ->storedAs('IF(`ended_at` IS NULL, `class_group_id`, NULL)');

            $table->unique('active_group_key', 'class_teacher_one_active_per_group');
            $table->index(['class_group_id', 'assigned_at']);
            $table->index(['teacher_id', 'ended_at']);
        });

        DB::statement('ALTER TABLE class_teacher_assignments ADD CONSTRAINT class_teacher_assignments_dates_ordered CHECK (ended_at IS NULL OR ended_at >= assigned_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('class_teacher_assignments');
    }
};
