<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

trait BuildsCollege
{
    protected function seedCollege(bool $setupDone = true, bool $withSession = true): void
    {
        DB::table('college_settings')->insert([
            'college_name' => $setupDone ? 'Test College' : null,
            'address' => $setupDone ? 'Nashik' : null,
            'setup_completed' => $setupDone,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($withSession) {
            DB::table('academic_sessions')->insert([
                'name' => '2024-2025',
                'is_current' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    protected function seedTemplates(): void
    {
        foreach (['Admin Credentials' => 'admin-credentials', 'Teacher Credentials' => 'teacher-credentials'] as $name => $slug) {
            DB::table('email_templates')->insert([
                'name' => $name,
                'slug' => $slug,
                'subject' => 'Welcome to {{college_name}}, {{first_name}}',
                'content' => '<p>Hi {{first_name}} {{last_name}}, login {{email}} / {{password}} at {{college_name}}</p>',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    protected function dept(string $name = 'BCA'): int
    {
        return DB::table('departments')->insertGetId([
            'name' => $name,
            'no_of_years' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A department with a chosen length and structure ('semester' or 'year'). */
    protected function course(string $name, int $years, string $structure = 'semester', bool $active = true): int
    {
        return DB::table('departments')->insertGetId([
            'name' => $name,
            'no_of_years' => $years,
            'structure_type' => $structure,
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** An academic session that is not current; pass dates through $attributes. */
    protected function makeSession(string $name, array $attributes = []): int
    {
        return DB::table('academic_sessions')->insertGetId(array_merge([
            'name' => $name,
            'is_current' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /** A class group, inserted directly. Uses the current session unless one is given. */
    protected function classGroup(int $departmentId, ?int $sessionId = null, int $period = 1, ?string $division = null, bool $active = true): int
    {
        return DB::table('class_groups')->insertGetId([
            'department_id' => $departmentId,
            'academic_session_id' => $sessionId ?? $this->currentSessionId(),
            'period_number' => $period,
            'division' => $division,
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A class teacher assignment row, inserted directly. Open when $endedAt is null. */
    protected function addAssignment(int $classGroupId, int $teacherId, ?string $assignedAt = null, ?string $endedAt = null, ?int $assignedBy = null): int
    {
        return DB::table('class_teacher_assignments')->insertGetId([
            'class_group_id' => $classGroupId,
            'teacher_id' => $teacherId,
            'assigned_at' => $assignedAt ?? now()->subDay()->toDateTimeString(),
            'ended_at' => $endedAt,
            'assigned_by' => $assignedBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * A Vice HOD role, inserted directly (no checks). Starts a day ago and has no end unless dates are given.
     *
     * @param array<int, string> $permissions
     */
    protected function addViceHod(int $userId, int $departmentId, array $permissions, ?string $startsAt = null, ?string $endsAt = null, ?int $grantedBy = null): int
    {
        $id = DB::table('department_role_assignments')->insertGetId([
            'user_id' => $userId,
            'department_id' => $departmentId,
            'role' => 'vice_hod',
            'starts_at' => $startsAt ?? now()->subDay()->toDateTimeString(),
            'ended_at' => $endsAt,
            'granted_by' => $grantedBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissions as $permission) {
            DB::table('department_role_permissions')->insert([
                'assignment_id' => $id, 'permission' => $permission, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    /** The student_details row that says which class a student is in. */
    protected function studentDetails(User $student, int $departmentId, int $period, ?string $division = null): void
    {
        DB::table('student_details')->insert([
            'user_id' => $student->id,
            'department_id' => $departmentId,
            'current_semester_number' => $period,
            'division' => $division,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function user(string $role, ?int $departmentId = null, array $attributes = []): User
    {
        return User::factory()->role($role, $departmentId)->create($attributes);
    }

    protected function currentSessionId(): int
    {
        return (int) DB::table('academic_sessions')->where('is_current', true)->value('id');
    }

    /** @return Collection<int, \Symfony\Component\Mime\Email> */
    protected function sentEmails(): Collection
    {
        return app('mailer')->getSymfonyTransport()->messages()
            ->map(fn ($sent) => $sent->getOriginalMessage());
    }
}
