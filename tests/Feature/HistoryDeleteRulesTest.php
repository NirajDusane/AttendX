<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P0-06: records of what happened (lectures, attendance, student details, batch members,
 * blacklist and academic history) must not vanish when a parent row is deleted.
 */
class HistoryDeleteRulesTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptId;
    private int $sessionId;
    private int $subjectId;
    private int $batchId;
    private int $lectureId;
    private \App\Models\User $teacher;
    private \App\Models\User $student;
    private \App\Models\User $hod;
    private \App\Models\User $su;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();

        $this->deptId = $this->dept('BCA');
        $this->sessionId = $this->currentSessionId();
        $this->su = $this->user('super_admin');
        $this->hod = $this->user('admin', $this->deptId);
        $this->teacher = $this->user('teacher', $this->deptId);
        $this->student = $this->user('student', $this->deptId);

        $now = now();
        $this->subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $this->deptId, 'semester_number' => 1, 'name' => 'PHP', 'type' => 'practical',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->batchId = DB::table('batches')->insertGetId([
            'subject_id' => $this->subjectId, 'name' => 'Batch A', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->lectureId = DB::table('lectures')->insertGetId([
            'teacher_id' => $this->teacher->id, 'subject_id' => $this->subjectId,
            'academic_session_id' => $this->sessionId, 'batch_id' => $this->batchId,
            'date' => '2025-01-10', 'start_time' => '10:00:00', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** Fill every history table with one row that points at the rows from setUp(). */
    private function addHistoryRows(): void
    {
        $now = now();
        DB::table('attendances')->insert([
            'lecture_id' => $this->lectureId, 'student_id' => $this->student->id, 'status' => 'present',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('batch_student')->insert([
            'batch_id' => $this->batchId, 'student_id' => $this->student->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->studentDetails($this->student, $this->deptId, 1, 'A');
        DB::table('blacklists')->insert([
            'student_id' => $this->student->id, 'blacklisted_by' => $this->hod->id, 'reason' => 'test',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('student_academic_history')->insert([
            'student_id' => $this->student->id, 'academic_session_id' => $this->sessionId, 'semester_number' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function historyCounts(): array
    {
        $counts = [];
        foreach (['lectures', 'attendances', 'batch_student', 'student_details', 'blacklists', 'student_academic_history', 'batches', 'subjects'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    /** The database must refuse with the "foreign key constraint fails" error (1451). */
    private function assertDeleteRefused(callable $statement, string $what): void
    {
        try {
            $statement();
        } catch (QueryException $e) {
            $this->assertSame(1451, $e->errorInfo[1] ?? null, "$what: refused, but not by a foreign key rule");

            return;
        }

        $this->fail("$what: the database allowed the delete.");
    }

    // ---------- the rules themselves ----------

    public function test_foreign_key_rules_on_history_tables_are_restrict(): void
    {
        $rules = DB::select(
            "SELECT TABLE_NAME t, CONSTRAINT_NAME n, DELETE_RULE r
             FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()"
        );
        $byName = [];
        foreach ($rules as $row) {
            $byName[$row->n] = $row->r;
        }

        $restricted = [
            'student_details_user_id_foreign', 'student_details_department_id_foreign',
            'batch_student_batch_id_foreign', 'batch_student_student_id_foreign',
            'lectures_teacher_id_foreign', 'lectures_subject_id_foreign',
            'lectures_academic_session_id_foreign', 'lectures_batch_id_foreign',
            'attendances_lecture_id_foreign', 'attendances_student_id_foreign',
            'blacklists_student_id_foreign', 'blacklists_blacklisted_by_foreign',
            'student_academic_history_student_id_foreign', 'student_academic_history_academic_session_id_foreign',
        ];
        foreach ($restricted as $name) {
            $this->assertSame('RESTRICT', $byName[$name] ?? null, "$name should be RESTRICT");
        }
    }

    public function test_only_the_known_structure_keys_still_cascade(): void
    {
        $cascading = collect(DB::select(
            "SELECT CONSTRAINT_NAME n FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND DELETE_RULE = 'CASCADE' ORDER BY CONSTRAINT_NAME"
        ))->pluck('n')->all();

        // Left alone on purpose (see the migration): two structure keys and the older class_teachers table.
        $this->assertSame([
            'batches_subject_id_foreign',
            'class_teachers_academic_session_id_foreign',
            'class_teachers_department_id_foreign',
            'class_teachers_teacher_id_foreign',
            // P1-02: set-password links go away together with their person
            'password_setup_tokens_user_id_foreign',
            'subjects_department_id_foreign',
        ], $cascading);
    }

    public function test_other_delete_rules_were_not_changed(): void
    {
        $rules = collect(DB::select(
            "SELECT CONSTRAINT_NAME n, DELETE_RULE r FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()"
        ))->pluck('r', 'n');

        foreach (['activity_logs_user_id_foreign', 'subjects_teacher_id_foreign', 'users_department_id_foreign', 'class_teacher_assignments_assigned_by_foreign'] as $name) {
            $this->assertSame('SET NULL', $rules[$name], "$name must stay SET NULL");
        }
        foreach (['class_groups_department_id_foreign', 'class_groups_academic_session_id_foreign', 'class_teacher_assignments_class_group_id_foreign', 'class_teacher_assignments_teacher_id_foreign'] as $name) {
            $this->assertSame('RESTRICT', $rules[$name], "$name must stay RESTRICT");
        }
    }

    // ---------- behaviour: parents with history cannot be deleted ----------

    public function test_a_user_with_lectures_cannot_be_deleted(): void
    {
        $before = $this->historyCounts();

        $this->assertDeleteRefused(fn () => DB::table('users')->where('id', $this->teacher->id)->delete(), 'teacher with lectures');

        $this->assertSame($before, $this->historyCounts());
        $this->assertDatabaseHas('users', ['id' => $this->teacher->id]);
    }

    public function test_a_student_with_history_cannot_be_deleted(): void
    {
        $this->addHistoryRows();
        $before = $this->historyCounts();

        $this->assertDeleteRefused(fn () => DB::table('users')->where('id', $this->student->id)->delete(), 'student with history');

        $this->assertSame($before, $this->historyCounts());
        $this->assertDatabaseHas('users', ['id' => $this->student->id]);
    }

    public function test_each_history_table_alone_blocks_deleting_the_student(): void
    {
        $now = now();
        $inserts = [
            'attendances' => fn () => DB::table('attendances')->insert([
                'lecture_id' => $this->lectureId, 'student_id' => $this->student->id, 'status' => 'present', 'created_at' => $now, 'updated_at' => $now,
            ]),
            'batch_student' => fn () => DB::table('batch_student')->insert([
                'batch_id' => $this->batchId, 'student_id' => $this->student->id, 'created_at' => $now, 'updated_at' => $now,
            ]),
            'student_details' => fn () => $this->studentDetails($this->student, $this->deptId, 1),
            'blacklists' => fn () => DB::table('blacklists')->insert([
                'student_id' => $this->student->id, 'blacklisted_by' => $this->hod->id, 'created_at' => $now, 'updated_at' => $now,
            ]),
            'student_academic_history' => fn () => DB::table('student_academic_history')->insert([
                'student_id' => $this->student->id, 'academic_session_id' => $this->sessionId, 'semester_number' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]),
        ];

        foreach ($inserts as $table => $insert) {
            $insert();
            $this->assertDeleteRefused(fn () => DB::table('users')->where('id', $this->student->id)->delete(), "student with only $table rows");
            DB::table($table)->delete(); // clear this table so the next one is tested alone
        }
    }

    public function test_the_person_who_blacklisted_cannot_be_deleted(): void
    {
        $this->addHistoryRows();

        $this->assertDeleteRefused(fn () => DB::table('users')->where('id', $this->hod->id)->delete(), 'user named in blacklists.blacklisted_by');
        $this->assertSame(1, DB::table('blacklists')->count());
    }

    public function test_department_session_subject_batch_and_lecture_with_history_cannot_be_deleted(): void
    {
        $this->addHistoryRows();
        $before = $this->historyCounts();

        $this->assertDeleteRefused(fn () => DB::table('departments')->where('id', $this->deptId)->delete(), 'department');
        $this->assertDeleteRefused(fn () => DB::table('academic_sessions')->where('id', $this->sessionId)->delete(), 'academic session');
        $this->assertDeleteRefused(fn () => DB::table('subjects')->where('id', $this->subjectId)->delete(), 'subject');
        $this->assertDeleteRefused(fn () => DB::table('batches')->where('id', $this->batchId)->delete(), 'batch');
        $this->assertDeleteRefused(fn () => DB::table('lectures')->where('id', $this->lectureId)->delete(), 'lecture with attendance');

        $this->assertSame($before, $this->historyCounts());
    }

    public function test_history_is_deleted_only_from_the_bottom_up(): void
    {
        $this->addHistoryRows();

        // Children first: now every parent can go, proving RESTRICT blocks only while history exists.
        foreach (['attendances', 'batch_student', 'student_details', 'blacklists', 'student_academic_history'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('lectures')->where('id', $this->lectureId)->delete();
        DB::table('batches')->where('id', $this->batchId)->delete();
        DB::table('users')->where('id', $this->student->id)->delete();

        $this->assertDatabaseMissing('users', ['id' => $this->student->id]);
        $this->assertDatabaseMissing('lectures', ['id' => $this->lectureId]);
    }

    public function test_a_user_with_no_history_can_still_be_deleted(): void
    {
        $free = $this->user('student', $this->deptId);

        DB::table('users')->where('id', $free->id)->delete();

        $this->assertDatabaseMissing('users', ['id' => $free->id]);
    }

    // ---------- behaviour: the screens show a message instead of crashing ----------

    public function test_hod_deleting_a_teacher_with_lectures_gets_a_message_and_the_account_stays(): void
    {
        $this->actingAs($this->hod)->delete(route('teacher.delete', $this->teacher->id))
            ->assertRedirect()
            ->assertSessionHas('error')
            ->assertSessionMissing('success');

        $this->assertDatabaseHas('users', ['id' => $this->teacher->id]);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'Deleted Teacher account: ' . $this->teacher->email]);
        $this->assertSame(1, DB::table('lectures')->count());
    }

    public function test_super_admin_deleting_a_hod_with_blacklist_history_gets_a_message_and_the_account_stays(): void
    {
        $this->addHistoryRows();

        $this->actingAs($this->su)->delete(route('admin.delete', $this->hod->id))
            ->assertRedirect()
            ->assertSessionHas('error')
            ->assertSessionMissing('success');

        $this->assertDatabaseHas('users', ['id' => $this->hod->id]);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'Deleted Admin account: ' . $this->hod->email]);
        $this->assertSame(1, DB::table('blacklists')->count());
    }

    public function test_deleting_accounts_without_history_still_works_from_the_screens(): void
    {
        $freeTeacher = $this->user('teacher', $this->deptId);
        $freeHod = $this->user('admin', $this->deptId);

        $this->actingAs($this->hod)->delete(route('teacher.delete', $freeTeacher->id))->assertSessionHas('success');
        $this->actingAs($this->su)->delete(route('admin.delete', $freeHod->id))->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $freeTeacher->id]);
        $this->assertDatabaseMissing('users', ['id' => $freeHod->id]);
    }
}
