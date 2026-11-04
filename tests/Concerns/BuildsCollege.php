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
