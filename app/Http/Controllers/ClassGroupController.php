<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\ClassGroup;
use App\Models\ClassTeacherAssignment;
use App\Models\Department;
use App\Models\User;
use App\Support\DepartmentAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Class groups (Department + Session + Period + optional Division) and their class teachers.
 * Super Admin can work on every department; an Admin (HOD) only on their own.
 */
class ClassGroupController extends Controller
{
    private const NO_DEPARTMENT_MESSAGE = 'Your account is not assigned to a department yet. Ask the Super Admin to assign one.';

    private const RETRY_MESSAGE = 'Another change was made to this class at the same time. Please check the page and try again.';

    // ==========================================
    // CLASS GROUPS
    // ==========================================

    public function index(Request $request)
    {
        $user = Auth::user();

        // null = every department (Super Admin); a list = only those; empty = a HOD without a department.
        // The list shows a department when the user may manage its class groups OR assign its class teachers.
        $manageIds = DepartmentAccess::departmentIds($user, 'manage_class_groups');
        $assignIds = DepartmentAccess::departmentIds($user, 'assign_class_teachers');
        $allowed = $this->unionOf($manageIds, $assignIds);

        if ($allowed === []) {
            return redirect()->route('admin.dashboard')->with('error', self::NO_DEPARTMENT_MESSAGE);
        }

        $departments = $this->visibleDepartments($allowed);
        $manageDepartments = $this->visibleDepartments($manageIds);

        $filters = [
            'department_id' => $request->query('department_id'),
            'academic_session_id' => $request->query('academic_session_id'),
            'period_number' => $request->query('period_number'),
            'division' => $request->query('division'),
        ];

        $query = ClassGroup::query()
            ->with(['department', 'academicSession', 'activeAssignment.teacher'])
            ->orderByDesc('academic_session_id')
            ->orderBy('department_id')
            ->orderBy('period_number')
            ->orderBy('division');

        // Anyone but the Super Admin only ever sees their own department(s), whatever the URL says.
        // With several departments they may narrow the list to one of them.
        if ($allowed !== null) {
            $query->whereIn('department_id', $allowed);
            if (filled($filters['department_id']) && in_array((int) $filters['department_id'], $allowed, true)) {
                $query->where('department_id', (int) $filters['department_id']);
            }
        } elseif (filled($filters['department_id'])) {
            $query->where('department_id', (int) $filters['department_id']);
        }

        if (filled($filters['academic_session_id'])) {
            $query->where('academic_session_id', (int) $filters['academic_session_id']);
        }
        if (filled($filters['period_number'])) {
            $query->where('period_number', (int) $filters['period_number']);
        }
        if ($filters['division'] === 'none') {
            $query->whereNull('division');
        } elseif (filled($filters['division'])) {
            $query->where('division', ClassGroup::normalizeDivision($filters['division']));
        }

        $classGroups = $query->get();

        $divisionQuery = ClassGroup::query()->whereNotNull('division');
        if ($allowed !== null) {
            $divisionQuery->whereIn('department_id', $allowed);
        }
        $divisions = $divisionQuery->distinct()->orderBy('division')->pluck('division');

        return view('admin.class-groups', [
            'classGroups' => $classGroups,
            'departments' => $departments,
            'sessions' => AcademicSession::query()->orderByDesc('id')->get(),
            'openSessions' => AcademicSession::query()->openForClassGroups()->orderByDesc('id')->get(),
            'divisions' => $divisions,
            'filters' => $filters,
            'manageIds' => $manageIds,
            'assignIds' => $assignIds,
            'manageDepartments' => $manageDepartments,
            'showDepartmentFilter' => $allowed === null || count($allowed) > 1,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();

        $data = $request->validate([
            'department_id' => 'nullable|integer',
            'academic_session_id' => 'required|integer',
            'period_number' => 'required|integer|min:1',
            'division' => 'nullable|string|max:10',
        ]);

        $departmentId = $this->resolveDepartmentId($user, $data['department_id'] ?? null);
        if ($departmentId === null) {
            return back()->with('error', self::NO_DEPARTMENT_MESSAGE);
        }

        $department = Department::find($departmentId);
        $session = AcademicSession::find($data['academic_session_id']);
        $division = $this->checkedDivision($data['division'] ?? null);

        $this->assertValidClass($department, $session, (int) $data['period_number'], $division, null, true);

        try {
            $group = ClassGroup::create([
                'department_id' => $department->id,
                'academic_session_id' => $session->id,
                'period_number' => (int) $data['period_number'],
                'division' => $division,
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            // the database refused a duplicate that slipped past the check above
            throw ValidationException::withMessages(['period_number' => $this->duplicateMessage()]);
        }

        $group->load(['department', 'academicSession']);
        $this->logActivity('Created class group: ' . $group->fullLabel());

        return back()->with('success', 'Class group added.');
    }

    public function update(Request $request, $id)
    {
        $group = $this->groupOrFail($id, 'manage_class_groups');

        $data = $request->validate([
            'academic_session_id' => 'required|integer',
            'period_number' => 'required|integer|min:1',
            'division' => 'nullable|string|max:10',
        ]);

        $session = AcademicSession::find($data['academic_session_id']);
        $division = $this->checkedDivision($data['division'] ?? null);
        $sessionChanged = (int) $data['academic_session_id'] !== (int) $group->academic_session_id;

        // The department never changes after a class group is created
        $this->assertValidClass($group->department, $session, (int) $data['period_number'], $division, $group->id, $sessionChanged);

        $group->fill([
            'academic_session_id' => $session->id,
            'period_number' => (int) $data['period_number'],
            'division' => $division,
        ]);

        if (!$group->isDirty()) {
            return back()->with('warning', 'Nothing was changed.');
        }

        try {
            $group->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['period_number' => $this->duplicateMessage()]);
        }

        $group->load(['department', 'academicSession']);
        $this->logActivity('Updated class group: ' . $group->fullLabel());

        return back()->with('success', 'Class group updated.');
    }

    public function toggle($id)
    {
        $group = $this->groupOrFail($id, 'manage_class_groups');

        if (!$group->is_active && !$group->department->is_active) {
            return back()->with('error', 'Activate the department first. Its class groups cannot be active while it is inactive.');
        }

        $group->update(['is_active' => !$group->is_active]);

        $this->logActivity(($group->is_active ? 'Activated' : 'Deactivated') . ' class group: ' . $group->fullLabel());

        return back()->with('success', $group->is_active ? 'Class group activated.' : 'Class group deactivated.');
    }

    // ==========================================
    // CLASS TEACHER: HISTORY AND ASSIGNMENT
    // ==========================================

    public function history($id)
    {
        $group = $this->groupOrFail($id, 'assign_class_teachers');

        $assignments = ClassTeacherAssignment::query()
            ->with(['teacher', 'assignedBy'])
            ->where('class_group_id', $group->id)
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();

        $activeTeacherId = $assignments->first(fn ($a) => $a->ended_at === null)?->teacher_id;

        // Only active teachers of this class group's own department can be picked
        $eligibleTeachers = User::query()
            ->where('role', 'teacher')
            ->where('status', 'active')
            ->where('department_id', $group->department_id)
            ->when($activeTeacherId, fn ($q) => $q->where('id', '!=', $activeTeacherId))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        return view('admin.class-group-history', compact('group', 'assignments', 'eligibleTeachers'));
    }

    /**
     * Assign the first class teacher, or replace the current one.
     * Everything happens in one transaction; the class group row is locked so two requests
     * cannot interleave, and the unique index on class_teacher_assignments is the final guard.
     */
    public function assign(Request $request, $id)
    {
        $this->groupOrFail($id, 'assign_class_teachers'); // 404 / 403 before anything else

        $data = $request->validate(['teacher_id' => 'required|integer']);
        $actor = Auth::user();

        try {
            DB::transaction(function () use ($id, $data, $actor) {
                $group = ClassGroup::with(['department', 'academicSession'])->lockForUpdate()->findOrFail($id);

                if (!$group->is_active) {
                    throw ValidationException::withMessages(['teacher_id' => 'This class group is inactive. Activate it before assigning a class teacher.']);
                }

                $teacher = User::query()->lockForUpdate()->find($data['teacher_id']);

                if (!$teacher || $teacher->role !== 'teacher') {
                    throw ValidationException::withMessages(['teacher_id' => 'The selected user is not a teacher.']);
                }
                if ($teacher->status !== 'active') {
                    throw ValidationException::withMessages(['teacher_id' => 'This teacher is not active and cannot be made class teacher.']);
                }
                if ((int) $teacher->department_id !== (int) $group->department_id) {
                    throw ValidationException::withMessages(['teacher_id' => 'A class teacher must belong to the same department as the class group.']);
                }

                $open = ClassTeacherAssignment::with('teacher')
                    ->where('class_group_id', $group->id)
                    ->whereNull('ended_at')
                    ->lockForUpdate()
                    ->first();

                if ($open && (int) $open->teacher_id === (int) $teacher->id) {
                    throw ValidationException::withMessages(['teacher_id' => $this->nameOf($teacher) . ' is already the class teacher of this class group.']);
                }

                $now = now();

                // Close the old assignment first, so the "one open assignment" index is free for the new row
                $open?->update(['ended_at' => $now]);

                ClassTeacherAssignment::create([
                    'class_group_id' => $group->id,
                    'teacher_id' => $teacher->id,
                    'assigned_at' => $now,
                    'assigned_by' => $actor->id,
                ]);

                // Logged inside the transaction: if logging fails, the whole change is undone
                if ($open) {
                    $this->logActivity('Ended class teacher assignment: ' . $this->nameOf($open->teacher) . ' for ' . $group->fullLabel());
                    $this->logActivity('Replaced class teacher: ' . $this->nameOf($open->teacher) . ' with ' . $this->nameOf($teacher) . ' for ' . $group->fullLabel());
                } else {
                    $this->logActivity('Assigned class teacher: ' . $this->nameOf($teacher) . ' to ' . $group->fullLabel());
                }
            });
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', self::RETRY_MESSAGE);
        }

        return back()->with('success', 'Class teacher saved.');
    }

    // ==========================================
    // HELPERS
    // ==========================================

    /**
     * Find a class group. A HOD asking for another department's group gets 403 (this also covers
     * a HOD with no department), so direct URLs and guessed ids reveal nothing.
     */
    private function groupOrFail($id, string $permission): ClassGroup
    {
        $group = ClassGroup::with(['department', 'academicSession'])->findOrFail($id);

        abort_unless(Gate::allows('dept.' . $permission, (int) $group->department_id), 403);

        return $group;
    }

    /**
     * Both lists mean "departments the user may use" (null = every department, empty = none).
     * The result covers either list. Used for screens that serve two permissions.
     *
     * @param array<int, int>|null $a
     * @param array<int, int>|null $b
     * @return array<int, int>|null
     */
    private function unionOf(?array $a, ?array $b): ?array
    {
        if ($a === null || $b === null) {
            return null;
        }

        $ids = array_values(array_unique(array_merge($a, $b)));
        sort($ids);

        return $ids;
    }

    /**
     * @param array<int, int>|null $allowed department ids the user may use, or null for every department
     * @return \Illuminate\Support\Collection<int, Department>
     */
    private function visibleDepartments(?array $allowed)
    {
        return Department::query()
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))
            ->orderBy('name')
            ->get();
    }

    /** The department a new class group goes to. A HOD can only use their own. */
    private function resolveDepartmentId(User $user, $requested): ?int
    {
        $allowed = DepartmentAccess::departmentIds($user, 'manage_class_groups');

        if ($allowed === []) {
            return null; // no department, no rights
        }

        if (filled($requested)) {
            abort_unless(Gate::allows('dept.manage_class_groups', (int) $requested), 403);

            return (int) $requested;
        }

        $own = DepartmentAccess::singleDepartment($user, 'manage_class_groups');
        if ($own !== null) {
            return $own;
        }

        throw ValidationException::withMessages(['department_id' => 'Please choose a department.']);
    }

    /** Division is optional; when given it must be letters or digits (stored upper case). */
    private function checkedDivision(?string $raw): ?string
    {
        $division = ClassGroup::normalizeDivision($raw);

        if ($division !== null && !preg_match('/^[A-Z0-9]+$/', $division)) {
            throw ValidationException::withMessages(['division' => 'Division can only contain letters and numbers.']);
        }

        return $division;
    }

    /**
     * The rules every class group must meet. The period limit comes from the department's own
     * structure (Department::periodCount()), never from fixed numbers.
     */
    private function assertValidClass(?Department $department, ?AcademicSession $session, int $period, ?string $division, ?int $ignoreId, bool $checkSession): void
    {
        if (!$department) {
            throw ValidationException::withMessages(['department_id' => 'That department does not exist.']);
        }
        if (!$department->is_active) {
            throw ValidationException::withMessages(['department_id' => "{$department->name} is inactive. Activate the department first."]);
        }
        if (!$session) {
            throw ValidationException::withMessages(['academic_session_id' => 'That academic session does not exist.']);
        }
        if ($checkSession && !$session->isOpenForClassGroups()) {
            throw ValidationException::withMessages(['academic_session_id' => "{$session->name} is not the current session and has already ended, so it cannot take class groups."]);
        }

        $max = $department->periodCount();
        if ($period < 1 || $period > $max) {
            throw ValidationException::withMessages(['period_number' => "{$department->periodLabel()} must be between 1 and {$max} for {$department->name}."]);
        }

        $duplicate = ClassGroup::query()
            ->where('department_id', $department->id)
            ->where('academic_session_id', $session->id)
            ->where('period_number', $period)
            ->whereRaw("COALESCE(division, '') = ?", [$division ?? ''])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['period_number' => $this->duplicateMessage()]);
        }
    }

    private function duplicateMessage(): string
    {
        return 'This class group already exists for that department, session, period and division.';
    }

    private function nameOf(User $user): string
    {
        return trim($user->first_name . ' ' . $user->last_name);
    }
}
