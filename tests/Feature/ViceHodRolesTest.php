<?php

namespace Tests\Feature;

use App\Models\DepartmentRoleAssignment;
use App\Models\User;
use App\Support\DepartmentAccess;
use App\Support\ViceHodRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P1-07: the rules for giving, changing and ending Vice HOD rights.
 */
class ViceHodRolesTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptA;
    private int $deptB;
    private User $superAdmin;
    private User $hodA;
    private User $hodB;
    private User $teacher;
    private ViceHodRoles $roles;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-10 10:00:00');

        $this->seedCollege();
        $this->deptA = $this->dept('BCA');
        $this->deptB = $this->dept('MCA');
        $this->superAdmin = $this->user('super_admin');
        $this->hodA = $this->user('admin', $this->deptA);
        $this->hodB = $this->user('admin', $this->deptB);
        $this->teacher = $this->user('teacher', $this->deptA);
        $this->roles = new ViceHodRoles();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rows(): int
    {
        return DB::table('department_role_assignments')->count();
    }

    private function permissionRows(): int
    {
        return DB::table('department_role_permissions')->count();
    }

    private function logs(): array
    {
        return DB::table('activity_logs')->orderBy('id')->pluck('action')->all();
    }

    /** Runs $action and returns the keys of the validation errors it raised. */
    private function invalidKeys(callable $action): array
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }
        $this->fail('Expected a ValidationException but none was thrown.');
    }

    private function assertNothingWritten(int $rowsBefore, int $permissionRowsBefore, int $logsBefore): void
    {
        $this->assertSame($rowsBefore, $this->rows(), 'no assignment may be added');
        $this->assertSame($permissionRowsBefore, $this->permissionRows(), 'no permission may be added');
        $this->assertCount($logsBefore, $this->logs(), 'no log entry may be added');
    }

    // ---------- granting ----------

    public function test_the_super_admin_can_grant_in_any_department(): void
    {
        $role = $this->roles->grant($this->superAdmin, $this->teacher, $this->deptB, ['manage_teachers']);

        $this->assertSame($this->teacher->id, $role->user_id);
        $this->assertSame($this->deptB, $role->department_id);
        $this->assertSame('vice_hod', $role->role);
        $this->assertSame($this->superAdmin->id, $role->granted_by);
        $this->assertNull($role->ended_at);
        $this->assertTrue($role->starts_at->equalTo(now()));
        $this->assertSame(['manage_teachers'], $role->permissionNames());
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'manage_teachers', $this->deptB));
    }

    public function test_a_hod_can_grant_in_their_own_department(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports', 'manage_students']);

        $this->assertSame($this->hodA->id, $role->granted_by);
        $this->assertSame(['manage_students', 'view_reports'], $role->permissionNames());
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'manage_teachers', $this->deptA));
    }

    public function test_a_hod_can_make_a_teacher_from_another_department_their_vice_hod(): void
    {
        $outsider = $this->user('teacher', $this->deptB);

        $this->roles->grant($this->hodA, $outsider, $this->deptA, ['view_reports']);

        $this->assertTrue(DepartmentAccess::allows($outsider, 'view_reports', $this->deptA));
        $this->assertFalse(DepartmentAccess::allows($outsider, 'view_reports', $this->deptB), 'their own department gets nothing extra');
    }

    public function test_a_teacher_with_no_department_can_be_made_vice_hod(): void
    {
        $free = $this->user('teacher');

        $this->roles->grant($this->hodA, $free, $this->deptA, ['view_reports']);

        $this->assertTrue(DepartmentAccess::allows($free, 'view_reports', $this->deptA));
    }

    public function test_every_one_of_the_nine_permissions_can_be_granted(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, DepartmentAccess::PERMISSIONS);

        $expected = DepartmentAccess::PERMISSIONS;
        sort($expected);
        $this->assertSame($expected, $role->permissionNames());
    }

    public function test_permissions_are_deduplicated(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports', 'view_reports', 'manage_students']);

        $this->assertSame(['manage_students', 'view_reports'], $role->permissionNames());
        $this->assertSame(2, $this->permissionRows());
    }

    public function test_nothing_is_on_by_default(): void
    {
        $this->assertSame(['permissions'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, [])));
        $this->assertSame(0, $this->rows());
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    public function test_the_grant_is_written_to_the_activity_log_with_names_only(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports', 'manage_students']);

        $logs = $this->logs();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('Granted Vice HOD rights to ' . $this->teacher->email, $logs[0]);
        $this->assertStringContainsString('manage_students, view_reports', $logs[0]);
        $this->assertStringContainsString('BCA', $logs[0]);
        $this->assertStringNotContainsString('password', strtolower($logs[0]));
        $this->assertSame($this->hodA->id, DB::table('activity_logs')->value('user_id'));
    }

    public function test_a_grant_of_all_nine_permissions_fits_the_log_and_names_the_role(): void
    {
        // A fixed, realistic email: the factory's random one is sometimes short enough for the full text to fit.
        $this->teacher->forceFill(['email' => 'long.named.teacher.for.log.length.tests@example.org'])->save();

        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, DepartmentAccess::PERMISSIONS);

        $logs = $this->logs();
        $this->assertCount(1, $logs);
        $this->assertLessThanOrEqual(255, mb_strlen($logs[0]));
        $this->assertStringContainsString('9 permissions', $logs[0]);
        $this->assertStringContainsString("role #{$role->id}", $logs[0]);
        $this->assertStringContainsString($this->teacher->email, $logs[0]);
    }

    public function test_a_change_between_long_lists_fits_the_log_and_names_both_roles(): void
    {
        $old = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, DepartmentAccess::PERMISSIONS);
        $new = $this->roles->change($this->hodA, $old, array_slice(DepartmentAccess::PERMISSIONS, 0, 8));

        $logs = $this->logs();
        $this->assertCount(2, $logs);
        $this->assertLessThanOrEqual(255, mb_strlen($logs[1]));
        $this->assertStringContainsString('9 -> 8 permissions', $logs[1]);
        $this->assertStringContainsString("role #{$old->id} replaced by role #{$new->id}", $logs[1]);
    }

    public function test_a_very_long_department_name_never_stops_a_valid_grant(): void
    {
        $long = DB::table('departments')->insertGetId([
            'name' => str_repeat('Department of Advanced Studies ', 7), 'no_of_years' => 3, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $role = $this->roles->grant($this->superAdmin, $this->teacher, $long, ['view_reports']);

        $this->assertNotNull($role->id);
        $this->assertLessThanOrEqual(255, mb_strlen($this->logs()[0]));
        $this->assertStringContainsString('Granted Vice HOD rights to', $this->logs()[0]);
    }

    // ---------- who may grant ----------

    /** @return array<string, array{string}> */
    public static function refusedActors(): array
    {
        return [
            'hod of another department' => ['hodB'],
            'hod without a department' => ['hodNone'],
            'teacher' => ['plainTeacher'],
            'vice hod with every permission' => ['viceHod'],
            'student' => ['student'],
            'blacklisted super admin' => ['blockedSuper'],
            'blacklisted hod' => ['blockedHod'],
            'alumni hod' => ['alumniHod'],
        ];
    }

    private function actor(string $kind): User
    {
        return match ($kind) {
            'hodB' => $this->hodB,
            'hodNone' => $this->user('admin'),
            'plainTeacher' => $this->user('teacher', $this->deptA),
            'viceHod' => tap($this->user('teacher', $this->deptA), fn ($u) => $this->addViceHod($u->id, $this->deptA, DepartmentAccess::PERMISSIONS)),
            'student' => $this->user('student', $this->deptA),
            'blockedSuper' => $this->user('super_admin', null, ['status' => 'blacklisted']),
            'blockedHod' => $this->user('admin', $this->deptA, ['status' => 'blacklisted']),
            'alumniHod' => $this->user('admin', $this->deptA, ['status' => 'alumni']),
        };
    }

    #[DataProvider('refusedActors')]
    public function test_these_people_cannot_grant(string $kind): void
    {
        $actor = $this->actor($kind);
        $rows = $this->rows();
        $permissionRows = $this->permissionRows();
        $logs = count($this->logs());

        $this->expectException(AuthorizationException::class);
        try {
            $this->roles->grant($actor, $this->teacher, $this->deptA, ['view_reports']);
        } finally {
            $this->assertNothingWritten($rows, $permissionRows, $logs);
        }
    }

    #[DataProvider('refusedActors')]
    public function test_these_people_cannot_end_or_change(string $kind): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $actor = $this->actor($kind);
        $rows = $this->rows();
        $permissionRows = $this->permissionRows();
        $logs = count($this->logs());

        foreach ([
            fn () => $this->roles->end($actor, $role),
            fn () => $this->roles->change($actor, $role, ['manage_students']),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an AuthorizationException.');
            } catch (AuthorizationException) {
                $this->assertNothingWritten($rows, $permissionRows, $logs);
            }
        }

        $fresh = $role->fresh();
        $this->assertNull($fresh->ended_at);
        $this->assertSame(['view_reports'], $fresh->permissionNames());
    }

    public function test_a_vice_hod_cannot_raise_their_own_rights(): void
    {
        $viceHod = $this->user('teacher', $this->deptA);
        $role = $this->roles->grant($this->hodA, $viceHod, $this->deptA, ['view_reports']);

        foreach ([
            fn () => $this->roles->grant($viceHod, $viceHod, $this->deptA, DepartmentAccess::PERMISSIONS),
            fn () => $this->roles->change($viceHod, $role, DepartmentAccess::PERMISSIONS),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an AuthorizationException.');
            } catch (AuthorizationException) {
                // expected
            }
        }

        $this->assertSame(['view_reports'], $role->fresh()->permissionNames());
        $this->assertSame(1, $this->rows());
    }

    public function test_the_hod_of_another_department_cannot_touch_an_existing_role(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);

        $this->expectException(AuthorizationException::class);
        $this->roles->end($this->hodB, $role);
    }

    // ---------- who may receive ----------

    #[DataProvider('badTeachers')]
    public function test_only_an_active_teacher_can_be_made_vice_hod(string $role, string $status): void
    {
        $person = $this->user($role, $this->deptA, ['status' => $status]);

        $this->assertSame(['teacher'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $person, $this->deptA, ['view_reports'])));
        $this->assertSame(0, $this->rows());
        $this->assertSame([], $this->logs());
    }

    /** @return array<string, array{string, string}> */
    public static function badTeachers(): array
    {
        return [
            'student' => ['student', 'active'],
            'hod' => ['admin', 'active'],
            'super admin' => ['super_admin', 'active'],
            'blacklisted teacher' => ['teacher', 'blacklisted'],
            'alumni teacher' => ['teacher', 'alumni'],
        ];
    }

    public function test_a_missing_user_is_refused_without_a_crash(): void
    {
        $ghost = new User();
        $ghost->id = 999999;

        $this->assertSame(['teacher'], $this->invalidKeys(fn () => $this->roles->grant($this->superAdmin, $ghost, $this->deptA, ['view_reports'])));
    }

    // ---------- the department ----------

    public function test_a_department_that_does_not_exist_is_refused(): void
    {
        $this->assertSame(['department'], $this->invalidKeys(fn () => $this->roles->grant($this->superAdmin, $this->teacher, 999999, ['view_reports'])));
        $this->assertSame(0, $this->rows());
    }

    public function test_an_inactive_department_is_refused(): void
    {
        DB::table('departments')->where('id', $this->deptA)->update(['is_active' => false]);

        $this->assertSame(['department'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'])));
        $this->assertSame(0, $this->rows());
    }

    // ---------- the permissions ----------

    public function test_an_empty_list_is_refused(): void
    {
        $this->assertSame(['permissions'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, [])));
    }

    #[DataProvider('badPermissionLists')]
    public function test_a_list_with_an_unknown_name_is_refused_as_a_whole(array $list): void
    {
        $this->assertSame(['permissions'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, $list)));
        $this->assertSame(0, $this->rows());
        $this->assertSame(0, $this->permissionRows());
    }

    /** @return array<string, array{array<int, mixed>}> */
    public static function badPermissionLists(): array
    {
        return [
            'unknown name' => [['manage_everything']],
            'one good, one unknown' => [['view_reports', 'delete_college']],
            'wrong case' => [['View_Reports']],
            'with spaces' => [[' view_reports']],
            'a number' => [[1]],
            'null' => [[null]],
            'an array' => [[['view_reports']]],
            'the gate name' => [['dept.view_reports']],
        ];
    }

    // ---------- the dates ----------

    public function test_a_start_in_the_past_is_refused(): void
    {
        $this->assertSame(['starts_at'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], now()->subHour())));
        $this->assertSame(0, $this->rows());
    }

    public function test_a_start_a_few_seconds_ago_is_accepted(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], now()->subSeconds(30));

        $this->assertNotNull($role->id);
    }

    public function test_a_future_start_gives_nothing_until_then(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], now()->addDays(2));

        $this->assertTrue($role->starts_at->equalTo(now()->addDays(2)));
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));

        Carbon::setTestNow(now()->addDays(2));
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    public function test_dates_given_in_ist_are_stored_as_the_same_moment_in_utc(): void
    {
        // 12 March 00:00 IST is 11 March 18:30 UTC. Saving the IST wall time as-is would shift it by 5h30.
        $start = Carbon::parse('2026-03-12 00:00:00', 'Asia/Kolkata');
        $end = Carbon::parse('2026-03-20 00:00:00', 'Asia/Kolkata');

        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], $start, $end);

        $row = DB::table('department_role_assignments')->where('id', $role->id)->first();
        $this->assertSame('2026-03-11 18:30:00', $row->starts_at);
        $this->assertSame('2026-03-19 18:30:00', $row->ended_at);

        // the overlap check compares in the same zone: starting at the same instant, written in UTC, is an overlap
        $this->assertSame(['teacher'], $this->invalidKeys(fn () => $this->roles->grant(
            $this->hodA, $this->teacher, $this->deptA, ['manage_students'], Carbon::parse('2026-03-11 18:30:00', 'UTC'),
        )));

        // and ending on a date written in IST stores the matching UTC moment
        $ended = $this->roles->end($this->hodA, $role, Carbon::parse('2026-03-15 00:00:00', 'Asia/Kolkata'));
        $this->assertSame('2026-03-14 18:30:00', DB::table('department_role_assignments')->where('id', $ended->id)->value('ended_at'));
    }

    #[DataProvider('badEnds')]
    public function test_an_end_that_is_not_after_the_start_is_refused(int $endOffsetSeconds, int $startOffsetSeconds): void
    {
        $this->assertSame(['ends_at'], $this->invalidKeys(fn () => $this->roles->grant(
            $this->hodA, $this->teacher, $this->deptA, ['view_reports'],
            now()->addSeconds($startOffsetSeconds), now()->addSeconds($endOffsetSeconds),
        )));
        $this->assertSame(0, $this->rows());
    }

    /** @return array<string, array{int, int}> */
    public static function badEnds(): array
    {
        return [
            'end before now' => [-3600, 0],
            'end equals start' => [0, 0],
            'end equals a future start' => [86400, 86400],
            'end before a future start' => [3600, 86400],
        ];
    }

    public function test_a_future_end_date_keeps_the_role_in_effect_until_then(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], null, now()->addDays(7));

        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));

        Carbon::setTestNow(now()->addDays(7)->subSecond());
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));

        Carbon::setTestNow(now()->addSecond());
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    // ---------- overlap ----------

    public function test_a_second_open_role_in_the_same_department_is_refused(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $rows = $this->rows();
        $logs = count($this->logs());

        $this->assertSame(['teacher'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['manage_students'])));
        $this->assertNothingWritten($rows, $this->permissionRows(), $logs);
    }

    public function test_roles_in_two_departments_are_allowed_side_by_side(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $this->roles->grant($this->hodB, $this->teacher, $this->deptB, ['manage_students']);

        $this->assertSame(2, $this->rows());
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'manage_students', $this->deptB));
    }

    public function test_two_teachers_can_hold_roles_in_one_department(): void
    {
        $other = $this->user('teacher', $this->deptA);
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $this->roles->grant($this->hodA, $other, $this->deptA, ['view_reports']);

        $this->assertSame(2, $this->rows());
    }

    public function test_a_new_role_may_start_after_a_planned_end(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], null, now()->addDays(10));
        $second = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['manage_students'], now()->addDays(20));

        $this->assertNotNull($second->id);
        $this->assertSame(2, $this->rows());
    }

    public function test_a_new_role_starting_exactly_when_the_old_one_ends_is_allowed(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], null, now()->addDays(10));
        $second = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['manage_students'], now()->addDays(10));

        $this->assertNotNull($second->id);
    }

    public function test_a_new_role_starting_before_a_planned_end_is_refused(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], null, now()->addDays(10));

        $this->assertSame(['teacher'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['manage_students'], now()->addDays(9))));
    }

    public function test_an_open_ended_role_blocks_any_later_start(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);

        $this->assertSame(['teacher'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['manage_students'], now()->addDays(300))));
    }

    public function test_a_short_role_that_ends_before_a_later_one_starts_is_allowed(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], now()->addDays(20));
        $short = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['manage_students'], null, now()->addDays(10));

        $this->assertNotNull($short->id);
        $this->assertSame(2, $this->rows());
    }

    public function test_a_short_role_that_runs_into_a_later_one_is_refused(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], now()->addDays(5));

        $this->assertSame(['teacher'], $this->invalidKeys(fn () => $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['manage_students'], null, now()->addDays(10))));
    }

    public function test_after_a_role_ended_a_new_one_can_be_given(): void
    {
        $first = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $this->roles->end($this->hodA, $first);

        $second = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['manage_students']);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, $this->rows());
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'manage_students', $this->deptA));
    }

    // ---------- ending ----------

    public function test_ending_stops_the_rights_at_once_and_keeps_the_row(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, DepartmentAccess::PERMISSIONS);
        Carbon::setTestNow(now()->addHour());

        $ended = $this->roles->end($this->hodA, $role);

        $this->assertTrue($ended->ended_at->equalTo(now()));
        $this->assertSame($this->hodA->id, $ended->ended_by);
        $this->assertSame(1, $this->rows());
        $this->assertSame(9, $this->permissionRows(), 'the history keeps its permission rows');
        foreach (DepartmentAccess::PERMISSIONS as $permission) {
            $this->assertFalse(DepartmentAccess::allows($this->teacher, $permission, $this->deptA));
        }
    }

    public function test_the_super_admin_can_end_a_role_the_hod_gave(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        Carbon::setTestNow(now()->addMinute());

        $ended = $this->roles->end($this->superAdmin, $role);

        $this->assertSame($this->superAdmin->id, $ended->ended_by);
        $this->assertSame($this->hodA->id, $ended->granted_by);
    }

    public function test_ending_on_a_future_date_keeps_the_rights_until_then(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);

        $this->roles->end($this->hodA, $role, now()->addDays(3));

        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
        Carbon::setTestNow(now()->addDays(3));
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    public function test_an_end_date_in_the_past_is_refused(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        Carbon::setTestNow(now()->addDay());

        $this->assertSame(['ends_at'], $this->invalidKeys(fn () => $this->roles->end($this->hodA, $role, now()->subHours(2))));
        $this->assertNull($role->fresh()->ended_at);
    }

    public function test_ending_a_role_that_has_not_started_cancels_it_on_its_start_date(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], now()->addDays(5));

        $ended = $this->roles->end($this->hodA, $role);

        $this->assertTrue($ended->ended_at->equalTo($ended->starts_at));
        Carbon::setTestNow(now()->addDays(6));
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    public function test_ending_a_role_twice_is_refused(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        Carbon::setTestNow(now()->addMinute());
        $this->roles->end($this->hodA, $role);
        $logs = count($this->logs());
        $endedAt = $role->fresh()->ended_at;

        Carbon::setTestNow(now()->addHour());
        $this->assertSame(['assignment'], $this->invalidKeys(fn () => $this->roles->end($this->hodA, $role)));

        $this->assertCount($logs, $this->logs());
        $this->assertTrue($role->fresh()->ended_at->equalTo($endedAt), 'the first end time must not be overwritten');
    }

    public function test_the_end_is_written_to_the_activity_log(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $this->roles->end($this->hodA, $role);

        $logs = $this->logs();
        $this->assertCount(2, $logs);
        $this->assertStringContainsString('Ended Vice HOD rights of ' . $this->teacher->email . ' in BCA', $logs[1]);
    }

    // ---------- changing ----------

    public function test_changing_ends_the_old_role_and_opens_a_new_one(): void
    {
        $old = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports', 'manage_students']);
        Carbon::setTestNow(now()->addDay());

        $new = $this->roles->change($this->hodA, $old, ['manage_teachers']);

        $this->assertNotSame($old->id, $new->id);
        $this->assertSame(2, $this->rows());

        $old = $old->fresh();
        $this->assertTrue($old->ended_at->equalTo(now()));
        $this->assertSame($this->hodA->id, $old->ended_by);
        $this->assertSame(['manage_students', 'view_reports'], $old->permissionNames(), 'the old permissions stay as history');

        $this->assertTrue($new->starts_at->equalTo(now()));
        $this->assertNull($new->ended_at);
        $this->assertSame(['manage_teachers'], $new->permissionNames());
        $this->assertSame($this->hodA->id, $new->granted_by);
    }

    public function test_after_a_change_only_the_new_permissions_work_and_there_is_no_gap(): void
    {
        $old = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        Carbon::setTestNow(now()->addDay());

        $this->roles->change($this->hodA, $old, ['manage_students']);

        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'manage_students', $this->deptA), 'the new role works at the same second');
    }

    public function test_changing_to_the_same_permissions_is_refused_whatever_the_order(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports', 'manage_students']);
        $logs = count($this->logs());

        $this->assertSame(['permissions'], $this->invalidKeys(fn () => $this->roles->change($this->hodA, $role, ['view_reports', 'manage_students'])));
        $this->assertSame(['permissions'], $this->invalidKeys(fn () => $this->roles->change($this->hodA, $role, ['manage_students', 'view_reports', 'view_reports'])));

        $this->assertSame(1, $this->rows());
        $this->assertCount($logs, $this->logs());
        $this->assertNull($role->fresh()->ended_at);
    }

    public function test_changing_to_an_empty_or_unknown_list_is_refused_and_changes_nothing(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);

        $this->assertSame(['permissions'], $this->invalidKeys(fn () => $this->roles->change($this->hodA, $role, [])));
        $this->assertSame(['permissions'], $this->invalidKeys(fn () => $this->roles->change($this->hodA, $role, ['bogus'])));

        $this->assertSame(1, $this->rows());
        $this->assertSame(['view_reports'], $role->fresh()->permissionNames());
    }

    public function test_a_change_keeps_a_planned_end_date_on_the_new_role(): void
    {
        $old = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], null, now()->addDays(30));
        Carbon::setTestNow(now()->addDays(2));

        $new = $this->roles->change($this->hodA, $old, ['manage_students']);

        $this->assertTrue($new->ended_at->equalTo($old->ended_at));
        Carbon::setTestNow($old->ended_at);
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'manage_students', $this->deptA));
    }

    public function test_changing_a_role_that_has_not_started_keeps_its_start_date(): void
    {
        $old = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], now()->addDays(5));

        $new = $this->roles->change($this->hodA, $old, ['manage_students']);

        $this->assertTrue($new->starts_at->equalTo($old->starts_at));
        $this->assertTrue($old->fresh()->ended_at->equalTo($old->starts_at));
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'manage_students', $this->deptA));
        Carbon::setTestNow(now()->addDays(5));
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'manage_students', $this->deptA));
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    public function test_an_ended_role_cannot_be_changed(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        Carbon::setTestNow(now()->addMinute());
        $this->roles->end($this->hodA, $role);
        $rows = $this->rows();

        Carbon::setTestNow(now()->addMinute());
        $this->assertSame(['assignment'], $this->invalidKeys(fn () => $this->roles->change($this->hodA, $role, ['manage_students'])));
        $this->assertSame($rows, $this->rows());
    }

    public function test_the_change_is_written_to_the_activity_log(): void
    {
        $old = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $this->roles->change($this->hodA, $old, ['manage_students', 'manage_teachers']);

        $logs = $this->logs();
        $this->assertCount(2, $logs);
        $this->assertStringContainsString('Changed Vice HOD rights of ' . $this->teacher->email . ' in BCA: view_reports -> manage_students, manage_teachers', $logs[1]);
    }

    // ---------- all or nothing ----------

    private function failWhenLogging(): void
    {
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'activity_logs') && str_starts_with(strtolower($query->sql), 'insert')) {
                throw new \RuntimeException('log write failed');
            }
        });
    }

    public function test_a_failed_log_write_undoes_a_grant(): void
    {
        $this->failWhenLogging();

        try {
            $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
            $this->fail('Expected the log failure to surface.');
        } catch (\RuntimeException $e) {
            $this->assertSame('log write failed', $e->getMessage());
        }

        $this->assertSame(0, $this->rows());
        $this->assertSame(0, $this->permissionRows());
        $this->assertFalse(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    public function test_a_failed_log_write_undoes_an_end(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $this->failWhenLogging();
        Carbon::setTestNow(now()->addMinute());

        try {
            $this->roles->end($this->hodA, $role);
            $this->fail('Expected the log failure to surface.');
        } catch (\RuntimeException) {
        }

        $fresh = $role->fresh();
        $this->assertNull($fresh->ended_at);
        $this->assertNull($fresh->ended_by);
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    public function test_a_failed_log_write_undoes_a_change(): void
    {
        $role = $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports']);
        $this->failWhenLogging();
        Carbon::setTestNow(now()->addMinute());

        try {
            $this->roles->change($this->hodA, $role, ['manage_students']);
            $this->fail('Expected the log failure to surface.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(1, $this->rows());
        $this->assertSame(1, $this->permissionRows());
        $fresh = $role->fresh();
        $this->assertNull($fresh->ended_at);
        $this->assertSame(['view_reports'], $fresh->permissionNames());
        $this->assertTrue(DepartmentAccess::allows($this->teacher, 'view_reports', $this->deptA));
    }

    // ---------- other people are not touched ----------

    public function test_granting_does_not_change_the_teacher_account(): void
    {
        $before = DB::table('users')->where('id', $this->teacher->id)->first();

        $this->roles->grant($this->superAdmin, $this->teacher, $this->deptB, ['view_reports']);

        $this->assertEquals($before, DB::table('users')->where('id', $this->teacher->id)->first(), 'role, status, department and password stay as they were');
    }

    public function test_the_model_scope_matches_the_access_check(): void
    {
        $this->roles->grant($this->hodA, $this->teacher, $this->deptA, ['view_reports'], null, now()->addDays(2));
        $future = $this->roles->grant($this->hodB, $this->teacher, $this->deptB, ['view_reports'], now()->addDays(3));

        $effective = DepartmentRoleAssignment::query()->effectiveAt(now())->pluck('department_id')->all();

        $this->assertSame([$this->deptA], $effective);
        $this->assertFalse($future->isEffectiveAt(now()));
        $this->assertTrue($future->isEffectiveAt(now()->addDays(4)));
    }
}
