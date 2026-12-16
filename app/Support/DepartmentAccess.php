<?php

namespace App\Support;

use App\Models\User;

/**
 * The one place that answers: "may this person do this in this department?"
 *
 * Rules today:
 *  - Super Admin: every permission, in every department.
 *  - HOD (role `admin`): every permission, in their own department only.
 *    A HOD who has no department can do nothing here.
 *  - Teachers and students: nothing. (Vice HOD rights for teachers are added here later, in P1-07.)
 *  - A permission name that is not in PERMISSIONS is always refused.
 *  - An account that is not `active` is always refused.
 *
 * Use it through Laravel Gates for a single check:  Gate::allows('dept.manage_teachers', $departmentId)
 * and through departmentIds() to limit a list to the departments the person may use.
 */
class DepartmentAccess
{
    /**
     * The starting set of permission names, from the roadmap. P1-07 agrees the final list.
     * A Gate named "dept.<name>" exists for each one.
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

        return [];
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
