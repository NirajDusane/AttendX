<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\DepartmentRoleAssignment;
use App\Models\User;
use App\Support\ViceHodRoles;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The screen where the Super Admin, or the HOD of a department, gives, changes and ends Vice HOD rights.
 * All the rules (who may act, what may be given, overlaps, history, logging) live in ViceHodRoles.
 * This controller only turns the form into those calls. A Vice HOD can never reach it.
 *
 * Dates on the form are whole days in IST. A start date means the start of that day, and an empty start means now.
 * An end date is the LAST day included, so the rights stop at the end of that day.
 */
class ViceHodController extends Controller
{
    private const NO_DEPARTMENT_MESSAGE = 'Your account is not assigned to a department yet. Ask the Super Admin to assign one.';

    private const NO_TEACHER_MESSAGE = 'No active teacher was found for that choice.';

    private const IST = 'Asia/Kolkata';

    /**
     * What each permission means in plain words, and whether a screen for it exists yet.
     * @var array<string, array{0: string, 1: bool}>
     */
    public const PERMISSION_LABELS = [
        'manage_class_groups' => ['Add, edit and switch class groups on or off', true],
        'assign_class_teachers' => ['Choose class teachers', true],
        'manage_teachers' => ['Add teachers, reset their passwords, delete them', true],
        'manage_students' => ['Manage students', false],
        'manage_subjects' => ['Manage subjects', false],
        'manage_timetable' => ['Manage the timetable', false],
        'approve_corrections' => ['Approve attendance corrections and excused absences', false],
        'view_reports' => ['View reports', false],
        'view_department_dashboard' => ['View the department dashboard', false],
    ];

    public function __construct(private readonly ViceHodRoles $roles)
    {
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $departments = $this->managedDepartments($user);

        if ($user->role === 'admin' && $departments->isEmpty()) {
            return redirect()->route('admin.dashboard')->with('error', self::NO_DEPARTMENT_MESSAGE);
        }

        $isSuperAdmin = $user->role === 'super_admin';
        $filterId = $isSuperAdmin && filled($request->query('department_id')) && $departments->contains('id', (int) $request->query('department_id'))
            ? (int) $request->query('department_id')
            : null;

        $assignments = DepartmentRoleAssignment::query()
            ->with(['user', 'department', 'permissions', 'grantedBy', 'endedBy'])
            ->whereIn('department_id', $departments->pluck('id'))
            ->when($filterId, fn ($q) => $q->where('department_id', $filterId))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get();

        $now = now();
        $groups = ['current' => collect(), 'upcoming' => collect(), 'ended' => collect()];
        foreach ($assignments as $assignment) {
            $groups[$this->stateOf($assignment, $now)]->push($assignment);
        }

        return view('admin.vice-hods', [
            'current' => $groups['current'],
            'upcoming' => $groups['upcoming'],
            'ended' => $groups['ended'],
            'departments' => $departments,
            'teachers' => $this->pickableTeachers($user),
            'labels' => self::PERMISSION_LABELS,
            'isSuperAdmin' => $isSuperAdmin,
            'filterId' => $filterId,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();

        $data = $request->validate([
            'department_id' => 'nullable|integer',
            'teacher_id' => 'nullable|integer',
            'teacher_email' => 'nullable|string|max:255',
            'permissions' => 'required|array|min:1',
            'permissions.*' => 'string',
            'starts_on' => 'nullable|date_format:Y-m-d',
            'ends_on' => 'nullable|date_format:Y-m-d',
        ], [
            'permissions.required' => 'Choose at least one permission.',
            'permissions.min' => 'Choose at least one permission.',
            'starts_on.date_format' => 'The start date is not a valid date.',
            'ends_on.date_format' => 'The end date is not a valid date.',
        ]);

        $departmentId = $this->departmentFor($user, $data['department_id'] ?? null);
        $teacher = $this->chosenTeacher($user, $data['teacher_id'] ?? null, $data['teacher_email'] ?? null);

        $this->roles->grant(
            $user,
            $teacher,
            $departmentId,
            $data['permissions'],
            $this->startOf($data['starts_on'] ?? null),
            $this->lastDayToEnd($data['ends_on'] ?? null),
        );

        return back()->with('success', 'Vice HOD rights given to ' . $this->nameOf($teacher) . '.');
    }

    public function change(Request $request, $id)
    {
        $data = $request->validate([
            'permissions' => 'required|array|min:1',
            'permissions.*' => 'string',
        ], [
            'permissions.required' => 'Choose at least one permission.',
            'permissions.min' => 'Choose at least one permission.',
        ]);

        $assignment = DepartmentRoleAssignment::query()->findOrFail($id);

        $this->roles->change(Auth::user(), $assignment, $data['permissions']);

        return back()->with('success', 'The permissions were updated. The earlier permissions stay in the history.');
    }

    public function end(Request $request, $id)
    {
        $data = $request->validate([
            'when' => 'required|in:now,date',
            'ends_on' => 'required_if:when,date|nullable|date_format:Y-m-d',
        ], [
            'ends_on.required_if' => 'Choose the last day of the role.',
            'ends_on.date_format' => 'The end date is not a valid date.',
        ]);

        $assignment = DepartmentRoleAssignment::query()->findOrFail($id);
        $endsAt = $data['when'] === 'date' ? $this->lastDayToEnd($data['ends_on']) : null;

        $this->roles->end(Auth::user(), $assignment, $endsAt);

        return back()->with('success', $endsAt
            ? 'The role will end after ' . Carbon::createFromFormat('Y-m-d', $data['ends_on'], self::IST)->format('d-m-Y') . '.'
            : 'The role has ended.');
    }

    // ==========================================
    // HELPERS
    // ==========================================

    /** The departments this person may give Vice HOD rights in: all (Super Admin) or their own (HOD). */
    private function managedDepartments(User $user)
    {
        return Department::query()
            ->when($user->role === 'admin', fn ($q) => $q->where('id', $user->department_id ?? 0))
            ->orderBy('name')
            ->get();
    }

    /** A HOD always works in their own department, whatever the form says. The Super Admin must choose one. */
    private function departmentFor(User $user, $requested): int
    {
        if ($user->role === 'admin') {
            if ($user->department_id === null) {
                throw ValidationException::withMessages(['department' => self::NO_DEPARTMENT_MESSAGE]);
            }

            return (int) $user->department_id;
        }

        if (!filled($requested)) {
            throw ValidationException::withMessages(['department' => 'Please choose a department.']);
        }

        return (int) $requested;
    }

    /**
     * Active teachers the person can pick from a list: a HOD sees their own department only;
     * the Super Admin sees all. A teacher of another department is found by typing the exact email instead.
     */
    private function pickableTeachers(User $user)
    {
        return User::query()
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->where('users.role', 'teacher')
            ->where('users.status', 'active')
            ->when($user->role === 'admin', fn ($q) => $q->where('users.department_id', $user->department_id ?? 0))
            ->orderBy('departments.name')
            ->orderBy('users.first_name')
            ->orderBy('users.last_name')
            ->get(['users.id', 'users.first_name', 'users.last_name', 'users.email', 'departments.name as department_name']);
    }

    /** Exactly one of: a teacher picked from the list, or an exact email. Anything else gives the same plain message. */
    private function chosenTeacher(User $user, $teacherId, $email): User
    {
        $email = is_string($email) ? trim($email) : '';

        if (filled($teacherId) === ($email !== '')) {
            throw ValidationException::withMessages(['teacher' => 'Pick a teacher from the list, or type the email of a teacher. Use only one of the two.']);
        }

        $query = User::query()->where('role', 'teacher')->where('status', 'active');

        if ($email !== '') {
            $teacher = $query->where('email', $email)->first();
        } else {
            $teacher = $query
                ->when($user->role === 'admin', fn ($q) => $q->where('department_id', $user->department_id ?? 0))
                ->where('id', (int) $teacherId)
                ->first();
        }

        if (!$teacher) {
            throw ValidationException::withMessages(['teacher' => self::NO_TEACHER_MESSAGE]);
        }

        return $teacher;
    }

    /** Start of the chosen day in IST. Empty, or today, means "now". A day in the past is refused. */
    private function startOf(?string $day): ?CarbonInterface
    {
        if ($day === null || $day === '') {
            return null;
        }

        $start = Carbon::createFromFormat('Y-m-d', $day, self::IST)->startOfDay();

        if ($start->lte(now())) {
            if ($start->lt(now(self::IST)->startOfDay())) {
                throw ValidationException::withMessages(['starts_at' => 'The start date cannot be in the past.']);
            }

            return null;
        }

        return $start;
    }

    /** The last day included: the rights stop at the end of that day in IST. */
    private function lastDayToEnd(?string $day): ?CarbonInterface
    {
        if ($day === null || $day === '') {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $day, self::IST)->startOfDay()->addDay();
    }

    /** current = in effect now; upcoming = not started and not cancelled; ended = finished or cancelled before it started. */
    private function stateOf(DepartmentRoleAssignment $assignment, CarbonInterface $now): string
    {
        $ended = $assignment->ended_at !== null && ($assignment->ended_at <= $now || $assignment->ended_at <= $assignment->starts_at);

        if ($ended) {
            return 'ended';
        }

        return $assignment->starts_at > $now ? 'upcoming' : 'current';
    }

    private function nameOf(User $user): string
    {
        return trim($user->first_name . ' ' . $user->last_name);
    }
}
