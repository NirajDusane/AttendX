<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P1-07: the database itself refuses wrong Vice HOD data, whatever the code does.
 */
class ViceHodDatabaseTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptA;
    private int $deptB;
    private User $teacher;
    private User $hodA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
        $this->deptA = $this->dept('BCA');
        $this->deptB = $this->dept('MCA');
        $this->teacher = $this->user('teacher', $this->deptA);
        $this->hodA = $this->user('admin', $this->deptA);
    }

    private function insertRole(array $attributes = []): int
    {
        return DB::table('department_role_assignments')->insertGetId(array_merge([
            'user_id' => $this->teacher->id,
            'department_id' => $this->deptB,
            'role' => 'vice_hod',
            'starts_at' => '2026-01-01 00:00:00',
            'ended_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function insertPermission(int $assignmentId, string $permission = 'view_reports'): int
    {
        return DB::table('department_role_permissions')->insertGetId([
            'assignment_id' => $assignmentId,
            'permission' => $permission,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_the_tables_and_their_columns_exist(): void
    {
        $this->assertTrue(Schema::hasTable('department_role_assignments'));
        $this->assertTrue(Schema::hasTable('department_role_permissions'));
        $this->assertTrue(Schema::hasColumns('department_role_assignments', [
            'id', 'user_id', 'department_id', 'role', 'starts_at', 'ended_at', 'granted_by', 'ended_by', 'open_key', 'created_at', 'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('department_role_permissions', ['id', 'assignment_id', 'permission', 'created_at', 'updated_at']));
    }

    // ---------- one open role per teacher and department ----------

    public function test_a_teacher_cannot_have_two_open_roles_in_one_department(): void
    {
        $this->insertRole();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->insertRole(['starts_at' => '2026-02-01 00:00:00']);
    }

    public function test_open_roles_in_different_departments_or_for_different_teachers_are_fine(): void
    {
        $other = $this->user('teacher', $this->deptA);

        $this->insertRole();
        $this->insertRole(['department_id' => $this->deptA]);
        $this->insertRole(['user_id' => $other->id]);

        $this->assertSame(3, DB::table('department_role_assignments')->count());
    }

    public function test_ended_roles_do_not_block_a_new_open_one_and_can_repeat(): void
    {
        $this->insertRole(['ended_at' => '2026-02-01 00:00:00']);
        $this->insertRole(['starts_at' => '2026-02-01 00:00:00', 'ended_at' => '2026-03-01 00:00:00']);
        $this->insertRole(['starts_at' => '2026-03-01 00:00:00']);

        $this->assertSame(3, DB::table('department_role_assignments')->count());
        $this->assertSame(1, DB::table('department_role_assignments')->whereNotNull('open_key')->count());
    }

    public function test_closing_a_role_frees_the_slot_for_a_new_open_one(): void
    {
        $first = $this->insertRole();
        DB::table('department_role_assignments')->where('id', $first)->update(['ended_at' => '2026-02-01 00:00:00']);

        $this->assertNotNull($this->insertRole(['starts_at' => '2026-02-01 00:00:00']));
    }

    public function test_the_open_key_is_made_by_the_database(): void
    {
        $open = $this->insertRole();
        $closed = $this->insertRole(['department_id' => $this->deptA, 'ended_at' => '2026-02-01 00:00:00']);

        $this->assertSame(1, (int) DB::table('department_role_assignments')->where('id', $open)->value('open_key'));
        $this->assertNull(DB::table('department_role_assignments')->where('id', $closed)->value('open_key'));
    }

    // ---------- checks ----------

    public function test_an_end_before_the_start_is_refused(): void
    {
        $this->expectException(QueryException::class);
        $this->insertRole(['starts_at' => '2026-02-01 00:00:00', 'ended_at' => '2026-01-31 23:59:59']);
    }

    public function test_an_end_equal_to_the_start_is_allowed(): void
    {
        $id = $this->insertRole(['starts_at' => '2026-02-01 00:00:00', 'ended_at' => '2026-02-01 00:00:00']);

        $this->assertNotNull($id);
    }

    public function test_moving_the_end_before_the_start_by_update_is_refused(): void
    {
        $id = $this->insertRole(['starts_at' => '2026-02-01 00:00:00']);

        $this->expectException(QueryException::class);
        DB::table('department_role_assignments')->where('id', $id)->update(['ended_at' => '2026-01-01 00:00:00']);
    }

    public function test_only_the_vice_hod_role_name_is_accepted(): void
    {
        $this->assertNotNull($this->insertRole());

        $this->expectException(QueryException::class);
        $this->insertRole(['department_id' => $this->deptA, 'role' => 'principal']);
    }

    public function test_the_default_role_name_is_vice_hod(): void
    {
        $id = DB::table('department_role_assignments')->insertGetId([
            'user_id' => $this->teacher->id, 'department_id' => $this->deptB, 'starts_at' => '2026-01-01 00:00:00',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame('vice_hod', DB::table('department_role_assignments')->where('id', $id)->value('role'));
    }

    public function test_a_start_date_is_required(): void
    {
        $this->expectException(QueryException::class);
        $this->insertRole(['starts_at' => null]);
    }

    // ---------- permission rows ----------

    public function test_the_same_permission_cannot_be_on_one_role_twice(): void
    {
        $role = $this->insertRole();
        $this->insertPermission($role, 'view_reports');
        $this->insertPermission($role, 'manage_students');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->insertPermission($role, 'view_reports');
    }

    public function test_the_same_permission_may_be_on_different_roles(): void
    {
        $one = $this->insertRole();
        $two = $this->insertRole(['department_id' => $this->deptA]);

        $this->insertPermission($one);
        $this->insertPermission($two);

        $this->assertSame(2, DB::table('department_role_permissions')->count());
    }

    public function test_a_permission_row_needs_a_real_role(): void
    {
        $this->expectException(QueryException::class);
        $this->insertPermission(999999);
    }

    // ---------- links that keep history ----------

    public function test_a_teacher_with_a_role_row_cannot_be_deleted_from_the_database(): void
    {
        $this->insertRole();

        try {
            DB::table('users')->where('id', $this->teacher->id)->delete();
            $this->fail('The delete should have been refused.');
        } catch (QueryException $e) {
            $this->assertSame(1451, $e->errorInfo[1] ?? null);
        }

        $this->assertDatabaseHas('users', ['id' => $this->teacher->id]);
    }

    public function test_a_department_with_a_role_row_cannot_be_deleted_from_the_database(): void
    {
        $this->insertRole();

        try {
            DB::table('departments')->where('id', $this->deptB)->delete();
            $this->fail('The delete should have been refused.');
        } catch (QueryException $e) {
            $this->assertSame(1451, $e->errorInfo[1] ?? null);
        }

        $this->assertDatabaseHas('departments', ['id' => $this->deptB]);
    }

    public function test_a_role_row_with_permissions_cannot_be_deleted(): void
    {
        $role = $this->insertRole();
        $this->insertPermission($role);

        try {
            DB::table('department_role_assignments')->where('id', $role)->delete();
            $this->fail('The delete should have been refused.');
        } catch (QueryException $e) {
            $this->assertSame(1451, $e->errorInfo[1] ?? null);
        }

        $this->assertDatabaseHas('department_role_assignments', ['id' => $role]);
    }

    public function test_the_hod_screen_message_appears_when_a_teacher_with_a_role_is_deleted(): void
    {
        $this->insertRole();

        $this->actingAs($this->hodA)->delete(route('teacher.delete', $this->teacher->id))
            ->assertRedirect()
            ->assertSessionHas('error')
            ->assertSessionMissing('success');

        $this->assertDatabaseHas('users', ['id' => $this->teacher->id]);
        $this->assertSame(1, DB::table('department_role_assignments')->count());
    }

    public function test_deleting_the_person_who_granted_keeps_the_role_and_clears_the_link(): void
    {
        $role = $this->insertRole(['granted_by' => $this->hodA->id, 'ended_by' => $this->hodA->id, 'ended_at' => '2026-02-01 00:00:00']);

        DB::table('users')->where('id', $this->hodA->id)->delete();

        $row = DB::table('department_role_assignments')->where('id', $role)->first();
        $this->assertNotNull($row, 'the history row stays');
        $this->assertNull($row->granted_by);
        $this->assertNull($row->ended_by);
    }

    public function test_the_granted_by_link_must_point_to_a_real_user(): void
    {
        $this->expectException(QueryException::class);
        $this->insertRole(['granted_by' => 999999]);
    }
}
