<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DepartmentAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P1-06: one class answers "may this person do this in this department?", and every
 * department permission also exists as a Gate called "dept.<permission>".
 */
class DepartmentAccessTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptA;
    private int $deptB;
    private User $su;
    private User $hodA;
    private User $hodNone;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
        $this->deptA = $this->dept('BCA');
        $this->deptB = $this->dept('MCA');
        $this->su = $this->user('super_admin');
        $this->hodA = $this->user('admin', $this->deptA);
        $this->hodNone = $this->user('admin', null);
        $this->teacher = $this->user('teacher', $this->deptA);
        $this->student = $this->user('student', $this->deptA);
    }

    /** @return array<string, array{string}> */
    public static function permissions(): array
    {
        return array_combine(DepartmentAccess::PERMISSIONS, array_map(fn ($p) => [$p], DepartmentAccess::PERMISSIONS));
    }

    public function test_the_starter_permission_list_is_the_agreed_one(): void
    {
        $this->assertSame([
            'manage_class_groups', 'assign_class_teachers', 'manage_teachers', 'manage_students', 'manage_subjects',
            'manage_timetable', 'approve_corrections', 'view_reports', 'view_department_dashboard',
        ], DepartmentAccess::PERMISSIONS);
    }

    // ---------- the rules, for every permission ----------

    #[DataProvider('permissions')]
    public function test_super_admin_may_do_everything_in_every_department(string $permission): void
    {
        $this->assertTrue(DepartmentAccess::allows($this->su, $permission, $this->deptA));
        $this->assertTrue(DepartmentAccess::allows($this->su, $permission, $this->deptB));
        $this->assertTrue(DepartmentAccess::allows($this->su, $permission, null));
        $this->assertNull(DepartmentAccess::departmentIds($this->su, $permission), 'null means every department');
        $this->assertNull(DepartmentAccess::singleDepartment($this->su, $permission), 'the Super Admin must choose');
    }

    #[DataProvider('permissions')]
    public function test_a_hod_may_do_everything_in_their_own_department_only(string $permission): void
    {
        $this->assertTrue(DepartmentAccess::allows($this->hodA, $permission, $this->deptA));
        $this->assertFalse(DepartmentAccess::allows($this->hodA, $permission, $this->deptB));
        $this->assertFalse(DepartmentAccess::allows($this->hodA, $permission, null));
        $this->assertSame([$this->deptA], DepartmentAccess::departmentIds($this->hodA, $permission));
        $this->assertSame($this->deptA, DepartmentAccess::singleDepartment($this->hodA, $permission));
    }

    #[DataProvider('permissions')]
    public function test_a_hod_without_a_department_may_do_nothing(string $permission): void
    {
        foreach ([$this->deptA, $this->deptB, null] as $department) {
            $this->assertFalse(DepartmentAccess::allows($this->hodNone, $permission, $department));
        }
        $this->assertSame([], DepartmentAccess::departmentIds($this->hodNone, $permission));
        $this->assertNull(DepartmentAccess::singleDepartment($this->hodNone, $permission));
    }

    #[DataProvider('permissions')]
    public function test_teachers_and_students_may_do_nothing_yet(string $permission): void
    {
        foreach ([$this->teacher, $this->student] as $person) {
            foreach ([$this->deptA, $this->deptB, null] as $department) {
                $this->assertFalse(DepartmentAccess::allows($person, $permission, $department), "{$person->role} in " . var_export($department, true));
            }
            $this->assertSame([], DepartmentAccess::departmentIds($person, $permission));
        }
    }

    #[DataProvider('permissions')]
    public function test_accounts_that_are_not_active_may_do_nothing(string $permission): void
    {
        foreach (['blacklisted', 'alumni'] as $status) {
            $su = $this->user('super_admin', null, ['status' => $status]);
            $hod = $this->user('admin', $this->deptA, ['status' => $status]);

            $this->assertFalse(DepartmentAccess::allows($su, $permission, $this->deptA), "super admin $status");
            $this->assertFalse(DepartmentAccess::allows($hod, $permission, $this->deptA), "hod $status");
            $this->assertSame([], DepartmentAccess::departmentIds($su, $permission));
            $this->assertSame([], DepartmentAccess::departmentIds($hod, $permission));
        }
    }

    public function test_an_unknown_permission_is_always_refused_even_for_the_super_admin(): void
    {
        foreach (['', 'manage_everything', 'manage_class_groups ', 'MANAGE_TEACHERS', 'dept.manage_teachers'] as $name) {
            $this->assertFalse(DepartmentAccess::allows($this->su, $name, $this->deptA), "'$name' for super admin");
            $this->assertFalse(DepartmentAccess::allows($this->hodA, $name, $this->deptA), "'$name' for hod");
            $this->assertSame([], DepartmentAccess::departmentIds($this->su, $name));
            $this->assertNull(DepartmentAccess::singleDepartment($this->su, $name));
        }
    }

    // ---------- the Gates ----------

    #[DataProvider('permissions')]
    public function test_every_permission_has_a_gate_that_follows_the_class(string $permission): void
    {
        $gate = 'dept.' . $permission;
        $this->assertTrue(Gate::has($gate), "$gate is not defined");

        $this->assertTrue(Gate::forUser($this->su)->allows($gate, $this->deptB));
        $this->assertTrue(Gate::forUser($this->hodA)->allows($gate, $this->deptA));
        $this->assertFalse(Gate::forUser($this->hodA)->allows($gate, $this->deptB));
        $this->assertFalse(Gate::forUser($this->hodNone)->allows($gate, $this->deptA));
        $this->assertFalse(Gate::forUser($this->teacher)->allows($gate, $this->deptA));
        $this->assertFalse(Gate::forUser($this->student)->allows($gate, $this->deptA));
    }

    public function test_gates_accept_the_department_id_as_text_and_refuse_a_missing_one(): void
    {
        $this->assertTrue(Gate::forUser($this->hodA)->allows('dept.manage_teachers', (string) $this->deptA));
        $this->assertFalse(Gate::forUser($this->hodA)->allows('dept.manage_teachers', (string) $this->deptB));
        $this->assertFalse(Gate::forUser($this->hodA)->allows('dept.manage_teachers'), 'no department given');
        $this->assertTrue(Gate::forUser($this->su)->allows('dept.manage_teachers'), 'only the Super Admin may act on a record with no department');
    }

    public function test_a_guest_is_refused_by_every_gate(): void
    {
        foreach (DepartmentAccess::PERMISSIONS as $permission) {
            $this->assertFalse(Gate::allows('dept.' . $permission, $this->deptA));
        }
    }

    public function test_there_is_no_gate_for_a_name_outside_the_list(): void
    {
        $this->assertFalse(Gate::has('dept.manage_everything'));
    }

    // ---------- the controllers use it ----------

    public function test_the_class_group_controller_no_longer_checks_roles_by_hand(): void
    {
        $source = File::get(app_path('Http/Controllers/ClassGroupController.php'));

        $this->assertStringNotContainsString("role === 'admin'", $source);
        $this->assertStringNotContainsString("\$user->department_id", $source);
        $this->assertStringContainsString('DepartmentAccess::', $source);
        $this->assertStringContainsString("Gate::allows('dept.", $source);
    }

    public function test_the_teacher_screens_no_longer_read_the_hods_department_by_hand(): void
    {
        $source = File::get(app_path('Http/Controllers/AdminController.php'));

        $this->assertStringNotContainsString('$admin->department_id', $source);
        $this->assertStringContainsString("DepartmentAccess::singleDepartment(Auth::user(), 'manage_teachers')", $source);
    }
}
