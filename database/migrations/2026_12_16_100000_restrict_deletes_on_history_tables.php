<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records that say "what happened" must never vanish because a parent row is deleted.
     * These foreign keys used ON DELETE CASCADE. They become RESTRICT, so the database refuses
     * to delete a user, department, academic session, subject, batch or lecture that history points to.
     *
     * Not changed on purpose:
     *  - batches.subject_id and subjects.department_id: structure tables; the history below them is protected.
     *  - class_teachers: the older class teacher table, handled when it is reconciled with
     *    class_teacher_assignments (plan task P2-01).
     *  - SET NULL keys (activity_logs.user_id and similar): intended behaviour.
     *
     * Each entry: table => [column => referenced table].
     */
    private const KEYS = [
        'student_details' => ['user_id' => 'users', 'department_id' => 'departments'],
        'batch_student' => ['batch_id' => 'batches', 'student_id' => 'users'],
        'lectures' => [
            'teacher_id' => 'users',
            'subject_id' => 'subjects',
            'academic_session_id' => 'academic_sessions',
            'batch_id' => 'batches',
        ],
        'attendances' => ['lecture_id' => 'lectures', 'student_id' => 'users'],
        'blacklists' => ['student_id' => 'users', 'blacklisted_by' => 'users'],
        'student_academic_history' => ['student_id' => 'users', 'academic_session_id' => 'academic_sessions'],
    ];

    public function up(): void
    {
        $this->replaceKeys(restrict: true);
    }

    public function down(): void
    {
        $this->replaceKeys(restrict: false);
    }

    private function replaceKeys(bool $restrict): void
    {
        foreach (self::KEYS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $column => $referenced) {
                    // The key keeps its default name ({table}_{column}_foreign), so the old one is dropped by column.
                    $blueprint->dropForeign([$column]);
                }
            });

            Schema::table($table, function (Blueprint $blueprint) use ($columns, $restrict) {
                foreach ($columns as $column => $referenced) {
                    $key = $blueprint->foreign($column)->references('id')->on($referenced);
                    $restrict ? $key->restrictOnDelete() : $key->cascadeOnDelete();
                }
            });
        }
    }
};
