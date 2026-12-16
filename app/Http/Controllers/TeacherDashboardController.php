<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\DepartmentRoleAssignment;
use Illuminate\Support\Facades\Auth;

/**
 * The teacher's home page: who they are, their department, and any Vice HOD roles they hold or will hold.
 * Read-only, and it only ever shows the signed-in teacher's own information.
 */
class TeacherDashboardController extends Controller
{
    public function index()
    {
        $teacher = Auth::user();
        $department = $teacher->department_id ? Department::find($teacher->department_id) : null;
        $now = now();

        // Roles in effect now, and roles that start later. Finished and cancelled roles are not shown.
        $roles = DepartmentRoleAssignment::query()
            ->with(['department', 'permissions'])
            ->where('user_id', $teacher->id)
            ->where('role', DepartmentRoleAssignment::ROLE_VICE_HOD)
            ->openOrUpcoming($now)
            ->orderBy('starts_at')
            ->get()
            ->map(fn ($role) => (object) [
                'department' => $role->department->name ?? '-',
                'in_effect' => $role->isEffectiveAt($now),
                'starts_at' => $role->starts_at,
                'ended_at' => $role->ended_at,
                'permissions' => $role->permissions->pluck('permission')->sort()->values()
                    ->map(fn ($name) => ViceHodController::PERMISSION_LABELS[$name][0] ?? $name)->all(),
            ]);

        return view('teacher.dashboard', compact('teacher', 'department', 'roles'));
    }
}
