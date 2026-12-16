<?php

namespace App\Support;

use App\Models\Department;
use App\Models\DepartmentRoleAssignment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives, changes and ends Vice HOD rights. A Vice HOD is a teacher with department permissions for a period.
 *
 * Rules:
 *  - Only the Super Admin, or the HOD of that department, may grant, change or end. A Vice HOD never can.
 *  - The person must be an active teacher, the department must be active, and at least one permission
 *    from DepartmentAccess::PERMISSIONS must be given.
 *  - A teacher cannot hold two overlapping roles in the same department.
 *  - Rows are never deleted. Ending a role sets ended_at. Changing permissions ends the old role and opens
 *    a new one in the same step, so the table keeps the full history.
 *  - Everything happens in one transaction together with the activity log entry.
 *
 * Throws AuthorizationException when the actor may not do it, and ValidationException when a rule is broken.
 */
class ViceHodRoles
{
    private const LOG_LIMIT = 255;

    /**
     * @param array<int, string> $permissions
     * @param CarbonInterface|null $startsAt default now; must not be in the past
     * @param CarbonInterface|null $endsAt   default no end; must be after the start
     */
    public function grant(User $actor, User $teacher, int $departmentId, array $permissions, ?CarbonInterface $startsAt = null, ?CarbonInterface $endsAt = null): DepartmentRoleAssignment
    {
        $this->authorizeActor($actor, $departmentId);

        $now = now();
        $startsAt = $this->inAppTimezone($startsAt) ?? $now;
        $endsAt = $this->inAppTimezone($endsAt);
        $permissions = $this->checkedPermissions($permissions);
        $this->checkDates($startsAt, $endsAt, $now);

        try {
            return DB::transaction(function () use ($actor, $teacher, $departmentId, $permissions, $startsAt, $endsAt) {
                $person = $this->lockedTeacher($actor, $teacher);
                $department = $this->activeDepartment($departmentId);

                $assignment = $this->insertAssignment($actor, $person, $department, $permissions, $startsAt, $endsAt);

                $period = $this->periodText($startsAt, $endsAt);
                $this->log($actor, $this->fit(
                    "Granted Vice HOD rights to {$person->email} in {$department->name}: " . implode(', ', $permissions) . $period,
                    "Granted Vice HOD rights to {$person->email} in {$department->name}: " . count($permissions) . " permissions (role #{$assignment->id})" . $period,
                ));

                return $assignment;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['teacher' => $this->overlapMessage()]);
        }
    }

    /**
     * End a role now, or on a future date. Ending one that has not started yet cancels it (it ends on its start date).
     */
    public function end(User $actor, DepartmentRoleAssignment $assignment, ?CarbonInterface $endsAt = null): DepartmentRoleAssignment
    {
        $this->authorizeActor($actor, (int) $assignment->department_id);

        $now = now();
        $endsAt = $this->inAppTimezone($endsAt);
        if ($endsAt !== null && $endsAt->lt($now->copy()->subMinute())) {
            throw ValidationException::withMessages(['ends_at' => 'The end date cannot be in the past.']);
        }

        return DB::transaction(function () use ($actor, $assignment, $endsAt, $now) {
            $locked = $this->lockedOpenAssignment($assignment, $now);
            $this->closeAssignment($actor, $locked, $endsAt ?? $now);

            $this->log($actor, "Ended Vice HOD rights of {$locked->user->email} in {$locked->department->name}");

            return $locked->refresh();
        });
    }

    /**
     * Replace the permissions of a role. The old role ends and a new one starts in the same step.
     *
     * @param array<int, string> $permissions
     */
    public function change(User $actor, DepartmentRoleAssignment $assignment, array $permissions): DepartmentRoleAssignment
    {
        $this->authorizeActor($actor, (int) $assignment->department_id);
        $permissions = $this->checkedPermissions($permissions);

        try {
            return DB::transaction(function () use ($actor, $assignment, $permissions) {
                $now = now();
                $old = $this->lockedOpenAssignment($assignment, $now);

                $oldPermissions = $old->permissionNames();
                if ($oldPermissions === $permissions) {
                    throw ValidationException::withMessages(['permissions' => 'These are already the permissions of this role. Nothing was changed.']);
                }

                // The new role starts where the old one stands: now, or on its start date if that is still ahead.
                $startsAt = $old->starts_at > $now ? $old->starts_at->copy() : $now;
                $plannedEnd = $old->ended_at !== null && $old->ended_at > $startsAt ? $old->ended_at->copy() : null;

                $this->closeAssignment($actor, $old, $startsAt);

                $new = $this->insertAssignment($actor, $old->user, $old->department, $permissions, $startsAt, $plannedEnd);

                $this->log($actor, $this->fit(
                    "Changed Vice HOD rights of {$old->user->email} in {$old->department->name}: " . implode(', ', $oldPermissions) . ' -> ' . implode(', ', $permissions),
                    "Changed Vice HOD rights of {$old->user->email} in {$old->department->name}: " . count($oldPermissions) . ' -> ' . count($permissions)
                        . " permissions (role #{$old->id} replaced by role #{$new->id})",
                ));

                return $new;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['teacher' => $this->overlapMessage()]);
        }
    }

    // ==========================================
    // CHECKS
    // ==========================================

    /** Only the Super Admin, or the HOD of that very department. Never a teacher, so never a Vice HOD. */
    private function authorizeActor(User $actor, int $departmentId): void
    {
        $allowed = $actor->status === 'active' && (
            $actor->role === 'super_admin'
            || ($actor->role === 'admin' && $actor->department_id !== null && (int) $actor->department_id === $departmentId)
        );

        if (!$allowed) {
            throw new AuthorizationException('Only the Super Admin or the HOD of this department can change Vice HOD rights.');
        }
    }

    /**
     * @param array<int, mixed> $permissions
     * @return array<int, string> unique names, sorted
     */
    private function checkedPermissions(array $permissions): array
    {
        if ($permissions === []) {
            throw ValidationException::withMessages(['permissions' => 'Choose at least one permission.']);
        }

        foreach ($permissions as $name) {
            if (!is_string($name) || !in_array($name, DepartmentAccess::PERMISSIONS, true)) {
                throw ValidationException::withMessages(['permissions' => 'One of the permissions is not a known permission.']);
            }
        }

        $unique = array_values(array_unique($permissions));
        sort($unique);

        return $unique;
    }

    private function checkDates(CarbonInterface $startsAt, ?CarbonInterface $endsAt, CarbonInterface $now): void
    {
        if ($startsAt->lt($now->copy()->subMinute())) {
            throw ValidationException::withMessages(['starts_at' => 'The start date cannot be in the past.']);
        }
        if ($endsAt !== null && $endsAt->lte($startsAt)) {
            throw ValidationException::withMessages(['ends_at' => 'The end date must be after the start date.']);
        }
    }

    /** The teacher row, locked so two requests for the same person cannot interleave. */
    private function lockedTeacher(User $actor, User $teacher): User
    {
        $person = User::query()->lockForUpdate()->find($teacher->id);

        if (!$person || $person->role !== 'teacher') {
            throw ValidationException::withMessages(['teacher' => 'Only a teacher can be made Vice HOD.']);
        }
        if ($person->status !== 'active') {
            throw ValidationException::withMessages(['teacher' => 'This teacher is not active, so they cannot be made Vice HOD.']);
        }
        if ($person->id === $actor->id) {
            throw ValidationException::withMessages(['teacher' => 'You cannot give Vice HOD rights to yourself.']);
        }

        return $person;
    }

    private function activeDepartment(int $departmentId): Department
    {
        $department = Department::find($departmentId);

        if (!$department) {
            throw ValidationException::withMessages(['department' => 'That department does not exist.']);
        }
        if (!$department->is_active) {
            throw ValidationException::withMessages(['department' => "{$department->name} is inactive. Activate the department first."]);
        }

        return $department;
    }

    /** The role row, locked, and still open (not ended in the past). */
    private function lockedOpenAssignment(DepartmentRoleAssignment $assignment, CarbonInterface $now): DepartmentRoleAssignment
    {
        $locked = DepartmentRoleAssignment::query()->with(['user', 'department'])->lockForUpdate()->findOrFail($assignment->id);

        if ($locked->ended_at !== null && $locked->ended_at <= $now) {
            throw ValidationException::withMessages(['assignment' => 'This Vice HOD role has already ended.']);
        }

        return $locked;
    }

    // ==========================================
    // WRITES
    // ==========================================

    /** @param array<int, string> $permissions already checked */
    private function insertAssignment(User $actor, User $person, Department $department, array $permissions, CarbonInterface $startsAt, ?CarbonInterface $endsAt): DepartmentRoleAssignment
    {
        $overlaps = DepartmentRoleAssignment::query()
            ->where('user_id', $person->id)
            ->where('department_id', $department->id)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $startsAt))
            ->when($endsAt !== null, fn ($q) => $q->where('starts_at', '<', $endsAt))
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages(['teacher' => $this->overlapMessage()]);
        }

        $assignment = DepartmentRoleAssignment::create([
            'user_id' => $person->id,
            'department_id' => $department->id,
            'role' => DepartmentRoleAssignment::ROLE_VICE_HOD,
            'starts_at' => $startsAt,
            'ended_at' => $endsAt,
            'granted_by' => $actor->id,
        ]);

        $assignment->permissions()->createMany(array_map(fn ($name) => ['permission' => $name], $permissions));

        return $assignment;
    }

    private function closeAssignment(User $actor, DepartmentRoleAssignment $assignment, CarbonInterface $endsAt): void
    {
        // The database refuses an end before the start, so a role that has not started ends on its start date.
        $end = $endsAt < $assignment->starts_at ? $assignment->starts_at : $endsAt;

        $assignment->forceFill(['ended_at' => $end, 'ended_by' => $actor->id])->save();
    }

    /**
     * Dates are stored and compared in the application timezone (UTC). A date given in another zone
     * (for example IST from a form) is converted first, so it is never saved as the wrong time of day.
     */
    private function inAppTimezone(?CarbonInterface $date): ?CarbonInterface
    {
        return $date?->copy()->setTimezone(config('app.timezone'));
    }

    private function overlapMessage(): string
    {
        return 'This teacher already has a Vice HOD role in this department for that period. End it first or change its permissions.';
    }

    private function periodText(CarbonInterface $startsAt, ?CarbonInterface $endsAt): string
    {
        $text = ' (from ' . $startsAt->copy()->utc()->format('Y-m-d H:i') . ' UTC';
        if ($endsAt !== null) {
            $text .= ' until ' . $endsAt->copy()->utc()->format('Y-m-d H:i') . ' UTC';
        }

        return $text . ')';
    }

    /**
     * activity_logs.action holds 255 characters. A full list of nine permissions can be longer, so a short form
     * (count and role number) is used then. The complete list is always kept in the role rows themselves.
     */
    private function fit(string $full, string $short): string
    {
        return mb_strlen($full) <= self::LOG_LIMIT ? $full : $short;
    }

    /** Logged inside the transaction: if logging fails, the whole change is undone. */
    private function log(User $actor, string $action): void
    {
        // Last safeguard: a very long email or department name must never stop a valid change.
        $action = mb_substr($action, 0, self::LOG_LIMIT);

        DB::table('activity_logs')->insert([
            'user_id' => $actor->id,
            'action' => $action,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
