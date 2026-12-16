<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P0-03: app:create-super-admin and app:rotate-super-admin-password.
 * A password must never appear in output, in the database as plain text, or in any log.
 */
class SuperAdminCommandTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private const GOOD = 'Tr1cky-Blue-Lantern!';
    private const OTHER = 'Orbit-Maple-Quartz-77';

    private const Q_NEW = 'New password (what you type is hidden)';
    private const Q_REPEAT = 'Repeat the new password';

    private function create(array $options = [], string $password = self::GOOD)
    {
        $options = array_merge([
            '--email' => 'principal@college.test',
            '--first-name' => 'Asha',
            '--last-name' => 'Patil',
        ], $options);

        return $this->artisan('app:create-super-admin', $options)
            ->expectsQuestion(self::Q_NEW, $password)
            ->expectsQuestion(self::Q_REPEAT, $password);
    }

    private function superAdmin(string $password = self::GOOD): User
    {
        return $this->user('super_admin', null, ['email' => 'owner@college.test', 'password' => $password]);
    }

    private function rotate(User $user, string $new = self::OTHER)
    {
        return $this->artisan('app:rotate-super-admin-password', ['--email' => $user->email])
            ->expectsConfirmation("Change the password for {$user->email}? Every place they are signed in will be signed out.", 'yes')
            ->expectsQuestion(self::Q_NEW, $new)
            ->expectsQuestion(self::Q_REPEAT, $new);
    }

    private function addSession(int $userId, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'x',
            'last_activity' => time(),
        ]);
    }

    // ==========================================
    // app:create-super-admin
    // ==========================================

    public function test_create_makes_a_super_admin_who_can_log_in(): void
    {
        $this->seedCollege();

        // assertSuccessful() runs the command, so every output check must come before it.
        // The positive check uses a different line than the email line: if one printed line matches both
        // an expected and an unexpected text, Laravel counts only the expected one.
        $this->create()
            ->expectsOutputToContain('was not shown and is not stored anywhere in plain text')
            ->doesntExpectOutputToContain(self::GOOD)
            ->assertSuccessful();

        $user = User::where('email', 'principal@college.test')->firstOrFail();
        $this->assertSame('super_admin', $user->role);
        $this->assertSame('active', $user->status);
        $this->assertNull($user->department_id);
        $this->assertSame('Asha', $user->first_name);

        // Only a hash is stored
        $this->assertNotSame(self::GOOD, $user->password);
        $this->assertTrue(Hash::check(self::GOOD, $user->password));

        $this->post(route('login.post'), ['email' => 'principal@college.test', 'password' => self::GOOD])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_create_never_leaves_the_password_in_the_database_or_the_activity_log(): void
    {
        $this->create()->assertSuccessful();

        $logs = DB::table('activity_logs')->get();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('principal@college.test', $logs[0]->action);
        $this->assertNull($logs[0]->user_id);

        $everything = json_encode([
            DB::table('activity_logs')->get(),
            DB::table('users')->get()->map(fn ($u) => collect((array) $u)->except('password')),
            DB::table('sessions')->get(),
        ]);
        $this->assertStringNotContainsString(self::GOOD, $everything);
    }

    public function test_the_commands_accept_no_password_argument_or_option(): void
    {
        foreach (['app:create-super-admin', 'app:rotate-super-admin-password'] as $name) {
            $definition = Artisan::all()[$name]->getDefinition();

            foreach (array_keys($definition->getArguments()) as $argument) {
                $this->assertStringNotContainsStringIgnoringCase('pass', $argument, "$name has an argument named $argument");
            }
            foreach (array_keys($definition->getOptions()) as $option) {
                $this->assertStringNotContainsStringIgnoringCase('pass', $option, "$name has an option named $option");
            }
        }
    }

    public function test_create_stores_the_email_in_lower_case(): void
    {
        $this->create(['--email' => '  New.Admin@College.TEST '])->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'new.admin@college.test', 'role' => 'super_admin']);
    }

    public function test_create_stores_an_optional_mobile_number(): void
    {
        $this->create(['--mobile' => '9876543210'])->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'principal@college.test', 'mobile' => '9876543210']);
    }

    public function test_create_refuses_an_email_that_already_exists_and_never_asks_for_a_password(): void
    {
        $existing = $this->user('teacher', null, ['email' => 'principal@college.test']);
        $oldHash = $existing->password;

        $this->artisan('app:create-super-admin', ['--email' => 'principal@college.test', '--first-name' => 'A', '--last-name' => 'B'])
            ->expectsOutputToContain('already been taken')
            ->assertFailed();

        $existing->refresh();
        $this->assertSame('teacher', $existing->role);
        $this->assertSame($oldHash, $existing->password);
        $this->assertSame(1, User::count());
    }

    public function test_create_refuses_a_mobile_number_that_already_exists(): void
    {
        $this->user('teacher', null, ['mobile' => '9876543210']);

        $this->artisan('app:create-super-admin', ['--email' => 'principal@college.test', '--first-name' => 'A', '--last-name' => 'B', '--mobile' => '9876543210'])
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'principal@college.test']);
    }

    public function test_create_refuses_an_invalid_email(): void
    {
        $this->artisan('app:create-super-admin', ['--email' => "bad@college.test\r\nBcc: x@evil.test", '--first-name' => 'A', '--last-name' => 'B'])
            ->assertFailed();

        $this->artisan('app:create-super-admin', ['--email' => 'not-an-email', '--first-name' => 'A', '--last-name' => 'B'])
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_create_asks_for_a_missing_name_and_refuses_an_empty_one(): void
    {
        $this->artisan('app:create-super-admin', ['--email' => 'principal@college.test', '--last-name' => 'Patil'])
            ->expectsQuestion('First name', '')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public static function unsuitablePasswords(): array
    {
        return [
            'too short' => ['Short-1!'],
            'common word' => ['MyPassword-2026-xyz'],
            'common pattern' => ['abc-1234567-xyz'],
            'too few different characters' => ['aaaaaaaaaaaa1'],
            'contains the email name' => ['principal-Rocks-9!'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unsuitablePasswords')]
    public function test_create_rejects_an_unsuitable_password_then_accepts_a_good_one(string $bad): void
    {
        $this->artisan('app:create-super-admin', ['--email' => 'principal@college.test', '--first-name' => 'Asha', '--last-name' => 'Patil'])
            ->expectsQuestion(self::Q_NEW, $bad)
            ->expectsQuestion(self::Q_REPEAT, $bad)
            ->expectsQuestion(self::Q_NEW, self::GOOD)
            ->expectsQuestion(self::Q_REPEAT, self::GOOD)
            ->doesntExpectOutputToContain($bad)
            ->doesntExpectOutputToContain(self::GOOD)
            ->assertSuccessful();

        $user = User::where('email', 'principal@college.test')->firstOrFail();
        $this->assertTrue(Hash::check(self::GOOD, $user->password));
        $this->assertFalse(Hash::check($bad, $user->password));
    }

    public function test_create_rejects_two_entries_that_do_not_match(): void
    {
        $this->artisan('app:create-super-admin', ['--email' => 'principal@college.test', '--first-name' => 'Asha', '--last-name' => 'Patil'])
            ->expectsQuestion(self::Q_NEW, self::GOOD)
            ->expectsQuestion(self::Q_REPEAT, self::OTHER)
            ->expectsQuestion(self::Q_NEW, self::GOOD)
            ->expectsQuestion(self::Q_REPEAT, self::GOOD)
            ->expectsOutputToContain('do not match')
            ->assertSuccessful();

        $this->assertTrue(Hash::check(self::GOOD, User::where('email', 'principal@college.test')->value('password')));
    }

    public function test_create_gives_up_after_three_unsuitable_passwords_and_creates_nothing(): void
    {
        $command = $this->artisan('app:create-super-admin', ['--email' => 'principal@college.test', '--first-name' => 'Asha', '--last-name' => 'Patil']);

        foreach (range(1, 3) as $ignored) {
            $command->expectsQuestion(self::Q_NEW, 'short')->expectsQuestion(self::Q_REPEAT, 'short');
        }

        $command->expectsOutputToContain('Too many unsuitable passwords')->assertFailed();

        $this->assertSame(0, User::count());
        $this->assertSame(0, DB::table('activity_logs')->count());
    }

    public function test_create_cannot_run_without_interaction(): void
    {
        $this->artisan('app:create-super-admin', ['--email' => 'principal@college.test', '--first-name' => 'A', '--last-name' => 'B', '--no-interaction' => true])
            ->expectsOutputToContain('cannot run with --no-interaction')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    // ==========================================
    // app:rotate-super-admin-password
    // ==========================================

    public function test_rotate_changes_the_password_and_ends_only_that_users_sessions(): void
    {
        $this->seedCollege();
        $owner = $this->superAdmin();
        $other = $this->user('teacher');
        $oldToken = $owner->remember_token;
        $this->addSession($owner->id, 'owner-session-1');
        $this->addSession($owner->id, 'owner-session-2');
        $this->addSession($other->id, 'teacher-session');
        $otherHash = $other->password;

        $this->rotate($owner)
            ->doesntExpectOutputToContain(self::OTHER)
            ->doesntExpectOutputToContain(self::GOOD)
            ->assertSuccessful();

        $owner->refresh();
        $this->assertTrue(Hash::check(self::OTHER, $owner->password));
        $this->assertFalse(Hash::check(self::GOOD, $owner->password));
        $this->assertNotSame($oldToken, $owner->remember_token);

        // Only the Super Admin's sessions are gone
        $this->assertSame(0, DB::table('sessions')->where('user_id', $owner->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());

        // Nobody else was touched
        $this->assertSame($otherHash, $other->fresh()->password);

        // The new password works, the old one does not
        $this->post(route('login.post'), ['email' => $owner->email, 'password' => self::GOOD])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post(route('login.post'), ['email' => $owner->email, 'password' => self::OTHER])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($owner);
    }

    public function test_rotate_writes_an_activity_log_entry_without_the_password(): void
    {
        $owner = $this->superAdmin();

        $this->rotate($owner)->assertSuccessful();

        $logs = DB::table('activity_logs')->get();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('Rotated Super Admin password', $logs[0]->action);
        $this->assertStringContainsString($owner->email, $logs[0]->action);
        $this->assertStringNotContainsString(self::OTHER, json_encode($logs));
        $this->assertStringNotContainsString(self::GOOD, json_encode($logs));
    }

    public function test_rotate_refuses_an_unknown_email_and_asks_nothing_more(): void
    {
        $this->artisan('app:rotate-super-admin-password', ['--email' => 'nobody@college.test'])
            ->expectsOutputToContain('No Super Admin account was found')
            ->assertFailed();

        $this->assertSame(0, DB::table('activity_logs')->count());
    }

    public function test_rotate_refuses_accounts_that_are_not_super_admins(): void
    {
        foreach (['admin', 'teacher', 'student'] as $role) {
            $user = $this->user($role, $role === 'student' ? null : $this->dept("Dept $role"), ['password' => self::GOOD]);
            $hash = $user->password;

            $this->artisan('app:rotate-super-admin-password', ['--email' => $user->email])
                ->expectsOutputToContain('No Super Admin account was found')
                ->assertFailed();

            $this->assertSame($hash, $user->fresh()->password, "A $role password must never be changed by this command");
        }
    }

    public function test_rotate_changes_nothing_when_the_confirmation_is_declined(): void
    {
        $owner = $this->superAdmin();
        $hash = $owner->password;
        $this->addSession($owner->id, 'keep-me');

        $this->artisan('app:rotate-super-admin-password', ['--email' => $owner->email])
            ->expectsConfirmation("Change the password for {$owner->email}? Every place they are signed in will be signed out.", 'no')
            ->assertFailed();

        $this->assertSame($hash, $owner->fresh()->password);
        $this->assertSame(1, DB::table('sessions')->where('user_id', $owner->id)->count());
        $this->assertSame(0, DB::table('activity_logs')->count());
    }

    public function test_rotate_refuses_to_reuse_the_current_password(): void
    {
        $owner = $this->superAdmin();

        $this->artisan('app:rotate-super-admin-password', ['--email' => $owner->email])
            ->expectsConfirmation("Change the password for {$owner->email}? Every place they are signed in will be signed out.", 'yes')
            ->expectsQuestion(self::Q_NEW, self::GOOD)
            ->expectsQuestion(self::Q_REPEAT, self::GOOD)
            ->expectsQuestion(self::Q_NEW, self::OTHER)
            ->expectsQuestion(self::Q_REPEAT, self::OTHER)
            ->expectsOutputToContain('different from the current one')
            ->assertSuccessful();

        $this->assertTrue(Hash::check(self::OTHER, $owner->fresh()->password));
    }

    public function test_rotate_gives_up_after_three_unsuitable_passwords_and_changes_nothing(): void
    {
        $owner = $this->superAdmin();
        $hash = $owner->password;

        $command = $this->artisan('app:rotate-super-admin-password', ['--email' => $owner->email])
            ->expectsConfirmation("Change the password for {$owner->email}? Every place they are signed in will be signed out.", 'yes');

        foreach (range(1, 3) as $ignored) {
            $command->expectsQuestion(self::Q_NEW, 'short')->expectsQuestion(self::Q_REPEAT, 'short');
        }

        $command->assertFailed();

        $this->assertSame($hash, $owner->fresh()->password);
    }

    public function test_rotate_cannot_run_without_interaction(): void
    {
        $owner = $this->superAdmin();
        $hash = $owner->password;

        $this->artisan('app:rotate-super-admin-password', ['--email' => $owner->email, '--no-interaction' => true])
            ->expectsOutputToContain('cannot run with --no-interaction')
            ->assertFailed();

        $this->assertSame($hash, $owner->fresh()->password);
    }

    // ==========================================
    // Seeder
    // ==========================================

    public function test_the_seeder_creates_defaults_but_no_user_and_prints_no_password(): void
    {
        $this->artisan('db:seed')
            ->doesntExpectOutputToContain('Password')
            ->expectsOutputToContain('app:create-super-admin')
            ->assertSuccessful();

        $this->assertSame(0, User::count());
        $this->assertSame(1, DB::table('college_settings')->count());
        $this->assertSame(1, DB::table('academic_sessions')->count());

        $source = file_get_contents(database_path('seeders/DatabaseSeeder.php'));
        $this->assertStringNotContainsString('Hash::', $source);
        $this->assertStringNotContainsString("'password'", $source);
        $this->assertStringNotContainsString('super_admin', $source);
    }
}
