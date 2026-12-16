<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UserSessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P1-04: sessions end when an account's password is reset or the account is deleted,
 * and a signed-in user whose account stops being active is signed out on the next request.
 */
class SessionEndingTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptA;
    private int $deptB;
    private User $su;
    private User $hod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
        $this->seedTemplates();

        $this->deptA = $this->dept('BCA');
        $this->deptB = $this->dept('BBA');
        $this->su = $this->user('super_admin');
        $this->hod = $this->user('admin', $this->deptA);
    }

    /** One row in the database sessions table for this user. Returns the session id. */
    private function addSession(?int $userId): string
    {
        $id = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        return $id;
    }

    private function sessionCount(?int $userId): int
    {
        return DB::table('sessions')->where('user_id', $userId)->count();
    }

    private function logActions(): array
    {
        return DB::table('activity_logs')->pluck('action')->all();
    }

    // ---------- the helper ----------

    public function test_helper_ends_only_that_users_sessions(): void
    {
        $other = $this->user('admin', $this->deptA);
        $this->addSession($this->hod->id);
        $this->addSession($this->hod->id);
        $this->addSession($other->id);
        $this->addSession(null); // a guest session

        $this->assertSame(2, UserSessions::endFor($this->hod->id));

        $this->assertSame(0, $this->sessionCount($this->hod->id));
        $this->assertSame(1, $this->sessionCount($other->id));
        $this->assertSame(1, $this->sessionCount(null));
    }

    public function test_helper_returns_zero_when_there_is_nothing_to_end(): void
    {
        $this->addSession($this->su->id);

        $this->assertSame(0, UserSessions::endFor($this->hod->id));
        $this->assertSame(1, $this->sessionCount($this->su->id));
    }

    // ---------- password reset ----------

    public function test_super_admin_reset_ends_the_hod_sessions_only(): void
    {
        $other = $this->user('admin', $this->deptB);
        $this->addSession($this->hod->id);
        $this->addSession($this->hod->id);
        $this->addSession($other->id);
        $this->addSession($this->su->id);

        $this->actingAs($this->su)->post(route('admin.reset', $this->hod->id))->assertSessionHas('success');

        $this->assertSame(0, $this->sessionCount($this->hod->id));
        $this->assertSame(1, $this->sessionCount($other->id), 'another HOD must stay signed in');
        $this->assertSame(1, $this->sessionCount($this->su->id), 'the person who did the reset must stay signed in');
        $this->assertContains("Ended 2 sign-in session(s) for {$this->hod->email} after password reset", $this->logActions());
    }

    public function test_hod_reset_ends_the_teacher_sessions(): void
    {
        $teacher = $this->user('teacher', $this->deptA);
        $this->addSession($teacher->id);
        $this->addSession($this->hod->id);

        $this->actingAs($this->hod)->post(route('teacher.reset', $teacher->id))->assertSessionHas('success');

        $this->assertSame(0, $this->sessionCount($teacher->id));
        $this->assertSame(1, $this->sessionCount($this->hod->id));
    }

    public function test_hod_cannot_end_sessions_of_a_teacher_in_another_department(): void
    {
        $theirs = $this->user('teacher', $this->deptB);
        $this->addSession($theirs->id);

        $this->actingAs($this->hod)->post(route('teacher.reset', $theirs->id))->assertNotFound();

        $this->assertSame(1, $this->sessionCount($theirs->id));
    }

    public function test_nothing_is_logged_when_there_were_no_sessions_to_end(): void
    {
        $teacher = $this->user('teacher', $this->deptA);

        $this->actingAs($this->hod)->post(route('teacher.reset', $teacher->id))->assertSessionHas('success');

        $this->assertSame([], array_values(array_filter($this->logActions(), fn ($a) => str_starts_with($a, 'Ended '))));
    }

    public function test_reset_that_cannot_send_the_email_keeps_the_password_and_the_sessions(): void
    {
        $teacher = $this->user('teacher', $this->deptA);
        $this->addSession($teacher->id);
        Mail::shouldReceive('html')->andThrow(new \RuntimeException('smtp down'));

        $this->actingAs($this->hod)->post(route('teacher.reset', $teacher->id))->assertSessionHas('error');

        $this->assertSame($teacher->password, DB::table('users')->where('id', $teacher->id)->value('password'));
        $this->assertSame(1, $this->sessionCount($teacher->id), 'sessions must survive when nothing changed');
    }

    public function test_reset_with_a_missing_template_keeps_the_sessions(): void
    {
        DB::table('email_templates')->where('slug', 'admin-credentials')->delete();
        $this->addSession($this->hod->id);

        $this->actingAs($this->su)->post(route('admin.reset', $this->hod->id))->assertSessionHas('error');

        $this->assertSame(1, $this->sessionCount($this->hod->id));
    }

    // ---------- delete ----------

    public function test_deleting_a_hod_ends_their_sessions(): void
    {
        $this->addSession($this->hod->id);
        $this->addSession($this->su->id);

        $this->actingAs($this->su)->delete(route('admin.delete', $this->hod->id))->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $this->hod->id]);
        $this->assertSame(0, $this->sessionCount($this->hod->id));
        $this->assertSame(1, $this->sessionCount($this->su->id));
        $this->assertContains("Ended 1 sign-in session(s) for {$this->hod->email} after the account was deleted", $this->logActions());
    }

    public function test_deleting_a_teacher_ends_their_sessions(): void
    {
        $teacher = $this->user('teacher', $this->deptA);
        $this->addSession($teacher->id);

        $this->actingAs($this->hod)->delete(route('teacher.delete', $teacher->id))->assertSessionHas('success');

        $this->assertSame(0, $this->sessionCount($teacher->id));
    }

    public function test_a_delete_that_is_refused_keeps_the_sessions(): void
    {
        // A teacher with class teacher history cannot be deleted, so they must stay signed in.
        $teacher = $this->user('teacher', $this->deptA);
        $group = $this->classGroup($this->deptA);
        $this->addAssignment($group, $teacher->id);
        $this->addSession($teacher->id);

        $this->actingAs($this->hod)->delete(route('teacher.delete', $teacher->id))->assertSessionHas('error');
        $this->assertSame(1, $this->sessionCount($teacher->id));

        // Same for a HOD that a restrict rule protects (named as blacklisted_by).
        $student = $this->user('student', $this->deptA);
        DB::table('blacklists')->insert([
            'student_id' => $student->id, 'blacklisted_by' => $this->hod->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->addSession($this->hod->id);

        $this->actingAs($this->su)->delete(route('admin.delete', $this->hod->id))->assertSessionHas('error');
        $this->assertSame(1, $this->sessionCount($this->hod->id));
    }

    public function test_session_ids_never_appear_in_the_activity_log(): void
    {
        $id = $this->addSession($this->hod->id);

        $this->actingAs($this->su)->post(route('admin.reset', $this->hod->id));

        foreach ($this->logActions() as $action) {
            $this->assertStringNotContainsString($id, $action);
        }
    }

    // ---------- signed-in users whose account is no longer active ----------

    public function test_a_signed_in_user_who_gets_blacklisted_is_signed_out_on_the_next_request(): void
    {
        $this->actingAs($this->hod)->get(route('admin.dashboard'))->assertOk();

        DB::table('users')->where('id', $this->hod->id)->update(['status' => 'blacklisted']);

        $this->actingAs(User::find($this->hod->id))->get(route('admin.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Your account has been blacklisted. Contact Admin.']);
        $this->assertGuest();
        $this->assertContains('Signed out automatically: account status is blacklisted', $this->logActions());
        $this->assertSame($this->hod->id, (int) DB::table('activity_logs')->where('action', 'like', 'Signed out automatically%')->value('user_id'));
    }

    public function test_an_alumni_account_gets_the_not_active_message(): void
    {
        $teacher = $this->user('teacher', $this->deptA, ['status' => 'alumni']);

        $this->actingAs($teacher)->get(route('my-class-groups'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Your account is no longer active. Contact Admin.']);
        $this->assertGuest();
    }

    public function test_every_protected_area_checks_the_status(): void
    {
        $blocked = $this->user('admin', $this->deptA, ['status' => 'blacklisted']);
        $blockedSu = $this->user('super_admin', null, ['status' => 'alumni']);

        $this->actingAs($blocked)->get(route('teacher.manage'))->assertRedirect(route('login'));
        $this->actingAs($blockedSu)->get(route('admin.manage'))->assertRedirect(route('login'));
        $this->actingAs($blockedSu)->post(route('setup.save'), ['college_name' => 'X', 'address' => 'Y'])->assertRedirect(route('login'));
        $this->assertNotSame('X', DB::table('college_settings')->value('college_name'), 'the blocked user must not change anything');
    }

    public function test_an_inactive_user_can_still_log_out(): void
    {
        $blocked = $this->user('admin', $this->deptA, ['status' => 'blacklisted']);

        $this->actingAs($blocked)->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_active_users_are_not_affected(): void
    {
        $this->actingAs($this->hod)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($this->su)->get(route('dashboard'))->assertOk();
        $this->assertDatabaseMissing('activity_logs', ['action' => 'Signed out automatically: account status is active']);
        $this->assertSame([], array_values(array_filter($this->logActions(), fn ($a) => str_starts_with($a, 'Signed out automatically'))));
    }

    public function test_the_login_page_stays_open_to_guests(): void
    {
        $this->get(route('login'))->assertOk();
        $this->assertGuest();
    }

    public function test_login_still_refuses_inactive_accounts_with_the_same_messages(): void
    {
        $black = $this->user('admin', $this->deptA, ['status' => 'blacklisted', 'email' => 'black@example.com']);
        $alum = $this->user('admin', $this->deptA, ['status' => 'alumni', 'email' => 'alum@example.com']);

        $this->post(route('login.post'), ['email' => 'black@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Your account has been blacklisted. Contact Admin.']);
        $this->post(route('login.post'), ['email' => 'alum@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Your account is no longer active. Contact Admin.']);
        $this->assertGuest();
    }

    // ---------- the real thing: database sessions, real cookie ----------

    /** Every real request starts a fresh PHP process. In a test the app lives on, so forget what it remembers. */
    private function freshRequest(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->app['auth']->forgetGuards();
        $this->app['session.store']->flush(); // the Store object lives on between test requests and would be merged into the next one
    }

    public function test_old_browser_cookie_stops_working_after_a_password_reset(): void
    {
        config(['session.driver' => 'database']);
        $cookieName = config('session.cookie');

        // The HOD signs in for real and gets a session cookie.
        $this->freshRequest();
        $login = $this->post(route('login.post'), ['email' => $this->hod->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $cookie = $login->getCookie($cookieName, false);
        $this->assertNotNull($cookie, 'the login must set a session cookie');
        $this->assertSame(1, $this->sessionCount($this->hod->id), 'one database session for the HOD');

        // The cookie works.
        $this->freshRequest();
        $this->withUnencryptedCookie($cookieName, $cookie->getValue())
            ->get(route('admin.dashboard'))->assertOk();

        // The Super Admin resets the HOD's password (no HOD cookie on this request).
        $this->freshRequest();
        $this->actingAs($this->su)->post(route('admin.reset', $this->hod->id))->assertSessionHas('success');
        $this->assertSame(0, $this->sessionCount($this->hod->id));

        // The old cookie no longer opens anything.
        $this->freshRequest();
        $this->withUnencryptedCookie($cookieName, $cookie->getValue())
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_the_cookie_of_a_user_who_is_blacklisted_after_login_stops_working(): void
    {
        config(['session.driver' => 'database']);
        $cookieName = config('session.cookie');

        $this->freshRequest();
        $cookie = $this->post(route('login.post'), ['email' => $this->hod->email, 'password' => 'password'])
            ->getCookie($cookieName, false);

        $this->freshRequest();
        $this->withUnencryptedCookie($cookieName, $cookie->getValue())->get(route('admin.dashboard'))->assertOk();

        DB::table('users')->where('id', $this->hod->id)->update(['status' => 'blacklisted']);

        $this->freshRequest();
        $this->withUnencryptedCookie($cookieName, $cookie->getValue())->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));

        // and the same cookie stays dead
        $this->freshRequest();
        $this->withUnencryptedCookie($cookieName, $cookie->getValue())->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));
    }
}
