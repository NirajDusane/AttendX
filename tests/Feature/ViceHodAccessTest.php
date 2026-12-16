<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DepartmentAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P1-07: a teacher with an open Vice HOD role gets exactly the permissions on it,
 * in that department only, while it is in effect.
 */
class ViceHodAccessTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptA;
    private int $deptB;
    private int $deptC;
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
        $this->deptA = $this->dept('BCA');
        $this->deptB = $this->dept('MCA');
        $this->deptC = $this->dept('BBA');
        $this->teacher = $this->user('teacher', $this->deptA);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function permissions(): array
    {
        return array_combine(DepartmentAccess::PERMISSIONS, array_map(fn ($p) => [$p], DepartmentAccess::PERMISSIONS));
    }

    private function allowedHere(User $user, string $permission, int $department): bool
    {
        return DepartmentAccess::allows($user, $permission, $department);
    }

    // ---------- no role, no rights ----------

    #[DataProvider('permissions')]
    public function test_a_teacher_without_a_role_has_no_rights(string $permission): void
    {
        foreach ([$this->deptA, $this->deptB, $this->deptC] as $department) {
            $this->assertFalse($this->allowedHere($this->teacher, $permission, $department));
        }
        $this->assertSame([], DepartmentAccess::departmentIds($this->teacher, $permission));
        $this->assertNull(DepartmentAccess::singleDepartment($this->teacher, $permission));
    }

    // ---------- each permission on its own ----------

    #[DataProvider('permissions')]
    public function test_a_vice_hod_gets_only_the_permission_that_was_given(string $given): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, [$given]);

        foreach (DepartmentAccess::PERMISSIONS as $permission) {
            $expected = $permission === $given;
            $this->assertSame($expected, $this->allowedHere($this->teacher, $permission, $this->deptB), "$permission in B, given only $given");
            $this->assertFalse($this->allowedHere($this->teacher, $permission, $this->deptA), "$permission must not reach the teacher's own department A");
            $this->assertFalse($this->allowedHere($this->teacher, $permission, $this->deptC), "$permission must not reach department C");
            $this->assertSame($expected ? [$this->deptB] : [], DepartmentAccess::departmentIds($this->teacher, $permission));
        }
    }

    public function test_all_nine_permissions_work_in_the_department_of_the_role_only(): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, DepartmentAccess::PERMISSIONS);

        foreach (DepartmentAccess::PERMISSIONS as $permission) {
            $this->assertTrue($this->allowedHere($this->teacher, $permission, $this->deptB));
            $this->assertFalse($this->allowedHere($this->teacher, $permission, $this->deptC));
            $this->assertSame($this->deptB, DepartmentAccess::singleDepartment($this->teacher, $permission));
        }
    }

    public function test_a_role_never_lets_the_teacher_act_on_a_record_with_no_department(): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, DepartmentAccess::PERMISSIONS);

        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'manage_teachers', null));
    }

    // ---------- several departments ----------

    public function test_roles_in_two_departments_keep_their_own_permissions(): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, ['manage_teachers', 'view_reports']);
        $this->addViceHod($this->teacher->id, $this->deptC, ['view_reports']);

        $this->assertSame([$this->deptB], DepartmentAccess::departmentIds($this->teacher, 'manage_teachers'));
        $this->assertSame([$this->deptB, $this->deptC], DepartmentAccess::departmentIds($this->teacher, 'view_reports'));
        $this->assertSame([], DepartmentAccess::departmentIds($this->teacher, 'manage_students'));

        $this->assertNull(DepartmentAccess::singleDepartment($this->teacher, 'view_reports'), 'two departments: the person must choose');
        $this->assertSame($this->deptB, DepartmentAccess::singleDepartment($this->teacher, 'manage_teachers'));
        $this->assertTrue($this->allowedHere($this->teacher, 'view_reports', $this->deptC));
        $this->assertFalse($this->allowedHere($this->teacher, 'manage_teachers', $this->deptC));
    }

    public function test_the_same_permission_from_two_roles_in_one_department_counts_once(): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, ['view_reports'], now()->subDays(3)->toDateTimeString(), now()->subDay()->toDateTimeString());
        $this->addViceHod($this->teacher->id, $this->deptB, ['view_reports']);

        $this->assertSame([$this->deptB], DepartmentAccess::departmentIds($this->teacher, 'view_reports'));
    }

    public function test_one_teachers_role_does_not_help_another_teacher(): void
    {
        $other = $this->user('teacher', $this->deptA);
        $this->addViceHod($this->teacher->id, $this->deptB, ['manage_teachers']);

        $this->assertFalse($this->allowedHere($other, 'manage_teachers', $this->deptB));
    }

    // ---------- the Gates ----------

    #[DataProvider('permissions')]
    public function test_gates_follow_the_role(string $given): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, [$given]);

        $this->assertTrue(Gate::forUser($this->teacher)->allows('dept.' . $given, $this->deptB));
        $this->assertTrue(Gate::forUser($this->teacher)->allows('dept.' . $given, (string) $this->deptB));
        $this->assertFalse(Gate::forUser($this->teacher)->allows('dept.' . $given, $this->deptA));
        foreach (array_diff(DepartmentAccess::PERMISSIONS, [$given]) as $other) {
            $this->assertFalse(Gate::forUser($this->teacher)->allows('dept.' . $other, $this->deptB), "$other must not be granted by $given");
        }
    }

    // ---------- time ----------

    public function test_a_role_that_has_not_started_gives_nothing_until_it_starts(): void
    {
        Carbon::setTestNow('2026-03-10 10:00:00');
        $this->addViceHod($this->teacher->id, $this->deptB, ['manage_teachers'], '2026-03-11 00:00:00');

        $this->assertFalse($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));

        Carbon::setTestNow('2026-03-10 23:59:59');
        $this->assertFalse($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));

        Carbon::setTestNow('2026-03-11 00:00:00'); // the very second it starts
        $this->assertTrue($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));
    }

    public function test_a_role_stops_the_second_it_ends(): void
    {
        Carbon::setTestNow('2026-03-10 10:00:00');
        $this->addViceHod($this->teacher->id, $this->deptB, ['manage_teachers'], '2026-03-01 00:00:00', '2026-03-12 12:00:00');

        $this->assertTrue($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB), 'a future end date means it is still in effect');

        Carbon::setTestNow('2026-03-12 11:59:59');
        $this->assertTrue($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));

        Carbon::setTestNow('2026-03-12 12:00:00');
        $this->assertFalse($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));
    }

    public function test_an_ended_role_gives_nothing(): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, DepartmentAccess::PERMISSIONS, now()->subDays(5)->toDateTimeString(), now()->subDay()->toDateTimeString());

        foreach (DepartmentAccess::PERMISSIONS as $permission) {
            $this->assertFalse($this->allowedHere($this->teacher, $permission, $this->deptB));
        }
    }

    public function test_a_change_in_the_database_works_at_once_without_any_cache(): void
    {
        $role = $this->addViceHod($this->teacher->id, $this->deptB, ['manage_teachers']);
        $this->assertTrue($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));

        DB::table('department_role_assignments')->where('id', $role)->update(['ended_at' => now()->subSecond()]);
        $this->assertFalse($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));

        DB::table('department_role_permissions')->insert(['assignment_id' => $role, 'permission' => 'view_reports', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('department_role_assignments')->where('id', $role)->update(['ended_at' => null]);
        $this->assertTrue($this->allowedHere($this->teacher, 'view_reports', $this->deptB));

        DB::table('department_role_permissions')->where('assignment_id', $role)->where('permission', 'manage_teachers')->delete();
        $this->assertFalse($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));
    }

    // ---------- the person must still qualify ----------

    #[DataProvider('permissions')]
    public function test_a_teacher_who_is_not_active_loses_the_rights(string $permission): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, DepartmentAccess::PERMISSIONS);

        foreach (['blacklisted', 'alumni'] as $status) {
            DB::table('users')->where('id', $this->teacher->id)->update(['status' => $status]);
            $this->assertFalse($this->allowedHere(User::find($this->teacher->id), $permission, $this->deptB), $status);
        }

        DB::table('users')->where('id', $this->teacher->id)->update(['status' => 'active']);
        $this->assertTrue($this->allowedHere(User::find($this->teacher->id), $permission, $this->deptB), 'active again');
    }

    public function test_a_role_row_on_someone_who_is_not_a_teacher_gives_nothing(): void
    {
        $student = $this->user('student', $this->deptA);
        $superAdmin = $this->user('super_admin');
        $this->addViceHod($student->id, $this->deptB, DepartmentAccess::PERMISSIONS);

        $this->assertFalse($this->allowedHere($student, 'manage_teachers', $this->deptB));
        $this->assertSame([], DepartmentAccess::departmentIds($student, 'manage_teachers'));

        // a teacher who later becomes a student loses the rights at once
        $this->addViceHod($this->teacher->id, $this->deptB, ['manage_teachers']);
        $this->assertTrue($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));
        DB::table('users')->where('id', $this->teacher->id)->update(['role' => 'student']);
        $this->assertFalse($this->allowedHere(User::find($this->teacher->id), 'manage_teachers', $this->deptB));

        $this->assertNull(DepartmentAccess::departmentIds($superAdmin, 'manage_teachers'), 'the Super Admin rule is unchanged');
    }

    public function test_a_stray_role_row_does_not_change_what_a_hod_may_do(): void
    {
        $hod = $this->user('admin', $this->deptA);
        $this->addViceHod($hod->id, $this->deptB, DepartmentAccess::PERMISSIONS);

        $this->assertTrue($this->allowedHere($hod, 'manage_teachers', $this->deptA));
        $this->assertFalse($this->allowedHere($hod, 'manage_teachers', $this->deptB));
        $this->assertSame([$this->deptA], DepartmentAccess::departmentIds($hod, 'manage_teachers'));
    }

    public function test_a_name_outside_the_list_gives_nothing_even_if_a_row_holds_it(): void
    {
        $this->addViceHod($this->teacher->id, $this->deptB, ['manage_everything']);

        $this->assertFalse($this->allowedHere($this->teacher, 'manage_everything', $this->deptB));
        $this->assertSame([], DepartmentAccess::departmentIds($this->teacher, 'manage_everything'));
        $this->assertFalse(Gate::has('dept.manage_everything'));
    }

    public function test_a_row_with_another_role_name_gives_nothing(): void
    {
        $role = $this->addViceHod($this->teacher->id, $this->deptB, ['manage_teachers']);
        $this->assertTrue($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));

        // The database CHECK refuses other names, so prove the access query itself also looks at the role name.
        DB::statement('ALTER TABLE department_role_assignments DROP CONSTRAINT department_role_assignments_role_known');
        DB::table('department_role_assignments')->where('id', $role)->update(['role' => 'principal']);

        $this->assertFalse($this->allowedHere($this->teacher, 'manage_teachers', $this->deptB));
    }

    // ---------- no screen opens yet ----------

    public function test_the_existing_screens_stay_closed_to_a_teacher_even_with_every_permission(): void
    {
        $this->addViceHod($this->teacher->id, $this->deptA, DepartmentAccess::PERMISSIONS);
        $group = $this->classGroup($this->deptA);

        $this->actingAs($this->teacher)->get(route('class-groups.index'))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('class-groups.history', $group))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('teacher.manage'))->assertForbidden();
        $this->actingAs($this->teacher)->post(route('teacher.store'), ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@b.example'])->assertForbidden();
        $this->actingAs($this->teacher)->get(route('admin.logs'))->assertForbidden();
    }
}
