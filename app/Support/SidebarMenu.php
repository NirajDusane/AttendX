<?php

namespace App\Support;

use App\Models\User;

/**
 * Where each role lands after sign-in, and which optional menu items it sees. The menu only decides what is
 * shown. Every page still checks the same rules itself, so hiding a link never gives or removes access.
 */
final class SidebarMenu
{
    /** The route a person goes to after signing in, or null for a role that has no panel. */
    public static function homeRoute(User $user): ?string
    {
        return match ($user->role) {
            'super_admin' => 'dashboard',
            'admin' => 'admin.dashboard',
            'teacher' => 'teacher.dashboard',
            'student' => 'my-class',
            default => null,
        };
    }

    /** Students have no dashboard page of their own yet: My Class is their only page. */
    public static function showDashboard(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin', 'teacher'], true);
    }

    /** Class Groups: the Super Admin, the HOD, and a teacher whose Vice HOD role is in effect with a matching permission. */
    public static function showClassGroups(User $user): bool
    {
        if (in_array($user->role, ['super_admin', 'admin'], true)) {
            return true;
        }

        return $user->role === 'teacher'
            && (DepartmentAccess::departmentIds($user, 'manage_class_groups') !== []
                || DepartmentAccess::departmentIds($user, 'assign_class_teachers') !== []);
    }

    /** Manage Teachers: the HOD, and a teacher whose Vice HOD role in effect has manage_teachers. */
    public static function showManageTeachers(User $user): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        return $user->role === 'teacher' && DepartmentAccess::departmentIds($user, 'manage_teachers') !== [];
    }

    /** Activity Logs and Vice HODs are for the Super Admin and the HOD only. */
    public static function isAdminSide(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin'], true);
    }
}
