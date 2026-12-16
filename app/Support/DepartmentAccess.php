<?php

namespace App\Support;

use App\Models\DepartmentRoleAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The one place that answers: "may this person do this in this department?"
 *
 * Rules today:
 *  - Super Admin: every permission, in every department.
 *  - HOD (role `admin`): every permission, in their own department only.
 *    A HOD who has no department can do nothing here.
 *  - Vice HOD: a teacher who holds an open department role assignment (see ViceHodRoles) gets exactly the
 *    permissions listed on it, in that assignment's department only, from its start until its end.
 *    The database is asked on every request, so a change works at once.
 *  - Students, and teachers with no such assignment: nothing.
 *  - A permission name that is not in PERMISSIONS is always refused.
 *  - An account that is not `active` is always refused.
 *
 * Use it through Laravel Gates for a single check:  Gate::allows('dept.manage_teachers', $departmentId)
 * and through departmentIds() to limit a list to the departments the person may use.
 */
class DepartmentAccess
{
    /**
     * The permission names, from the roadmap. These nine are the agreed list (P1-07); a Vice HOD can be
     * given any of them. A Gate named "dept.<name>" exists for each one.
     */
    public const PERMISSIONS = [
        'manage_class_groups',
        'assign_class_teachers',
        'manage_teachers',
        'manage_students',
        'manage_subjects',
        'manage_timetable',
        'approve_corrections',
        'view_reports',
        'view_department_dashboard',
    ];

    /**
     * May this user use $permission in the department $departmentId?
     * A null department id means "a record that belongs to no department": only the Super Admin may.
     */
    public static function allows(User $user, string $permission, ?int $departmentId): bool
    {
        $ids = self::departmentIds($user, $permission);

        if ($ids === null) {
            return true; // Super Admin
        }

        return $departmentId !== null && in_array($departmentId, $ids, true);
    }

    /**
     * The departments this user may use $permission in.
     *
     * @return array<int, int>|null null = every department; otherwise the list (empty = none)
     */
    public static function departmentIds(User $user, string $permission): ?array
    {
        if (!in_array($permission, self::PERMISSIONS, true) || $user->status !== 'active') {
            return [];
        }

        if ($user->role === 'super_admin') {
            return null;
        }

        if ($user->role === 'admin' && $user->department_id !== null) {
            return [(int) $user->department_id];
        }

        if ($user->role === 'teacher') {
            return self::viceHodDepartments($user, $permission);
        }

        return [];
    }

    /**
     * Departments in which this teacher holds $permission through a Vice HOD assignment that is in effect right now.
     *
     * @return array<int, int> sorted department ids
     */
    private static function viceHodDepartments(User $user, string $permission): array
    {
        $now = now();

        return DB::table('department_role_assignments as a')
            ->join('department_role_permissions as p', 'p.assignment_id', '=', 'a.id')
            ->where('a.user_id', $user->id)
            ->where('a.role', DepartmentRoleAssignment::ROLE_VICE_HOD)
            ->where('a.starts_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('a.ended_at')->orWhere('a.ended_at', '>', $now))
            ->where('p.permission', $permission)
            ->distinct()
            ->orderBy('a.department_id')
            ->pluck('a.department_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * The one department a new record goes to when the user does not choose (a HOD's own department).
     * Null when the user has no single department (no rights, or the Super Admin who must choose).
     */
    public static function singleDepartment(User $user, string $permission): ?int
    {
        $ids = self::departmentIds($user, $permission);

        return $ids !== null && count($ids) === 1 ? $ids[0] : null;
    }
}
