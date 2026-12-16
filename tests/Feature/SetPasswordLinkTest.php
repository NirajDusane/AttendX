<?php

namespace Tests\Feature;

use App\Support\PasswordPolicy;
use App\Support\PasswordSetupLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P1-02: emailed set-password links.
 *
 * New accounts and resets never send a password. They send a link that works once, for 72 hours, and
 * only the hash of the link is stored.
 */
class SetPasswordLinkTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private const GOOD = 'Blue-Mango-Train-42';

    private $su;
    private $hod;
    private int $dept;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
        $this->seedTemplates();
        $this->dept = $this->dept('BCA');
        $this->su = $this->user('super_admin');
        $this->hod = $this->user('admin', $this->dept);
        config(['app.url' => 'https://attend.example.org']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------- helpers ----------

    private function links(): PasswordSetupLinks
    {
        return app(PasswordSetupLinks::class);
    }

    /** A fresh link for a user, the way the app makes one. Returns the token (the secret part). */
    private function tokenFor($user, ?int $by = null): string
    {
        $url = $this->links()->issue($user->id, $by);
        preg_match('~/set-password/([a-f0-9]{64})$~', $url, $m);

        return $m[1];
    }

    private function tokenFromLastEmail(): string
    {
        $mail = $this->sentEmails()->last();
        $this->assertNotNull($mail, 'no email was sent');
        $this->assertSame(1, preg_match('~https://attend\.example\.org/set-password/([a-f0-9]{64})~', $mail->getHtmlBody(), $m), 'no link in the email');

        return $m[1];
    }

    private function setPassword(string $token, string $password = self::GOOD, ?string $repeat = null)
    {
        return $this->post(route('set-password.store', $token), [
            'password' => $password,
            'password_confirmation' => $repeat ?? $password,
        ]);
    }

    private function newAdminData(array $o = []): array
    {
        return array_merge([
            'first_name' => 'Asha', 'middle_name' => 'K', 'last_name' => 'Patil',
            'email' => 'asha@example.com', 'mobile' => '9000000001', 'department_id' => $this->dept,
        ], $o);
    }

    private function newTeacherData(array $o = []): array
    {
        return array_merge([
            'first_name' => 'Tara', 'middle_name' => 'M', 'last_name' => 'Rao',
            'email' => 'tara@example.com', 'mobile' => '9444444441',
        ], $o);
    }

    private function logActions(): array
    {
        return DB::table('activity_logs')->pluck('action')->all();
    }

    // ---------- the page ----------

    public function test_a_valid_link_shows_the_form_with_the_email(): void
    {
        $user = $this->user('teacher', $this->dept);
        $token = $this->tokenFor($user);

        $this->get(route('set-password.show', $token))
            ->assertOk()
            ->assertSee($user->email)
            ->assertSee('password_confirmation', false);
    }

    public function test_the_page_does_not_leak_the_link_or_get_cached(): void
    {
        $token = $this->tokenFor($this->user('teacher', $this->dept));

        $response = $this->get(route('set-password.show', $token))->assertOk();
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));

        $bad = $this->get(route('set-password.show', str_repeat('a', 64)))->assertNotFound();
        $this->assertSame('no-referrer', $bad->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('no-store', $bad->headers->get('Cache-Control'));
    }

    public function test_the_page_works_without_signing_in(): void
    {
        $token = $this->tokenFor($this->user('student'));

        $this->assertGuest();
        $this->get(route('set-password.show', $token))->assertOk();
    }

    // ---------- using a link ----------

    public function test_using_a_link_sets_the_password_and_sends_the_person_to_login(): void
    {
        $user = $this->user('teacher', $this->dept);
        $token = $this->tokenFor($user);

        $this->setPassword($token)->assertRedirect(route('login'))->assertSessionHas('success');

        $this->assertTrue(Hash::check(self::GOOD, DB::table('users')->where('id', $user->id)->value('password')));
        $this->assertGuest('web');
        $this->assertContains('Set a new password using a set-password link', $this->logActions());
    }

    public function test_the_new_password_works_for_login_and_the_old_one_does_not(): void
    {
        $user = $this->user('admin', $this->dept, ['email' => 'hod2@example.com']);
        $token = $this->tokenFor($user);

        $this->setPassword($token)->assertRedirect(route('login'));

        $this->post(route('login.post'), ['email' => 'hod2@example.com', 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->post(route('login.post'), ['email' => 'hod2@example.com', 'password' => self::GOOD])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs(\App\Models\User::find($user->id));
    }

    public function test_a_link_works_only_once(): void
    {
        $user = $this->user('teacher', $this->dept);
        $token = $this->tokenFor($user);

        $this->setPassword($token)->assertRedirect(route('login'));
        $hash = DB::table('users')->where('id', $user->id)->value('password');

        $this->setPassword($token, 'Another-Fine-Phrase-77')->assertNotFound();
        $this->get(route('set-password.show', $token))->assertNotFound();
        $this->assertSame($hash, DB::table('users')->where('id', $user->id)->value('password'));
        $this->assertNotNull(DB::table('password_setup_tokens')->where('user_id', $user->id)->value('used_at'));
    }

    public function test_using_a_link_ends_the_sessions_and_cancels_other_open_links(): void
    {
        $user = $this->user('teacher', $this->dept);
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'ip_address' => '1.1.1.1',
            'user_agent' => 'x', 'payload' => 'x', 'last_activity' => time()]);

        $first = $this->tokenFor($user);
        // Two open links at once can only exist if one was inserted directly; make that case on purpose
        $second = bin2hex(random_bytes(32));
        DB::table('password_setup_tokens')->insert([
            'user_id' => $user->id, 'kind' => 'emailed', 'token_hash' => hash('sha256', $second),
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->setPassword($first)->assertRedirect(route('login'));

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('password_setup_tokens')->where('user_id', $user->id)->whereNull('used_at')->whereNull('revoked_at')->count());
        $this->get(route('set-password.show', $second))->assertNotFound();
    }

    public function test_the_activity_log_never_holds_the_token_the_link_or_the_password(): void
    {
        $user = $this->user('teacher', $this->dept);
        $token = $this->tokenFor($user);
        $this->setPassword($token);

        $all = json_encode(DB::table('activity_logs')->get());
        $this->assertStringNotContainsString($token, $all);
        $this->assertStringNotContainsString(self::GOOD, $all);
        $this->assertStringNotContainsString('/set-password/', $all);
        $this->assertStringNotContainsString('https://', $all);
    }

    // ---------- a link that cannot be used ----------

    public function test_every_kind_of_bad_link_gives_the_same_answer(): void
    {
        $teacher = $this->user('teacher', $this->dept);
        $expired = $this->tokenFor($teacher);
        DB::table('password_setup_tokens')->where('user_id', $teacher->id)->update(['expires_at' => now()->subSecond()]);

        $revokedUser = $this->user('teacher', $this->dept);
        $revoked = $this->tokenFor($revokedUser);
        DB::table('password_setup_tokens')->where('user_id', $revokedUser->id)->update(['revoked_at' => now()]);

        $usedUser = $this->user('teacher', $this->dept);
        $used = $this->tokenFor($usedUser);
        DB::table('password_setup_tokens')->where('user_id', $usedUser->id)->update(['used_at' => now()]);

        $blocked = $this->user('teacher', $this->dept, ['status' => 'blacklisted']);
        $blacklisted = $this->tokenFor($blocked);
        $alum = $this->user('student', null, ['status' => 'alumni']);
        $alumni = $this->tokenFor($alum);

        $superToken = $this->tokenFor($this->su);

        $bodies = [];
        foreach ([
            'expired' => $expired, 'revoked' => $revoked, 'used' => $used, 'blacklisted' => $blacklisted,
            'alumni' => $alumni, 'super admin' => $superToken, 'unknown' => str_repeat('b', 64),
            'too short' => 'abc', 'wrong characters' => str_repeat('Z', 64), 'too long' => str_repeat('a', 65),
        ] as $why => $token) {
            $response = $this->get(route('set-password.show', $token));
            $response->assertNotFound();
            $this->assertStringContainsString('This link cannot be used', $response->getContent(), $why);
            $bodies[$why] = preg_replace('~\s+~', ' ', preg_replace('~name="_token" value="[^"]*"|content="[^"]*"~', '', $response->getContent()));

            $this->setPassword($token)->assertNotFound();
        }
        $this->assertCount(1, array_unique($bodies), 'bad links must not be told apart');

        foreach ([$teacher, $revokedUser, $usedUser, $blocked, $alum, $this->su] as $u) {
            $this->assertFalse(Hash::check(self::GOOD, DB::table('users')->where('id', $u->id)->value('password')));
        }
    }

    public function test_the_72_hour_edge(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $user = $this->user('teacher', $this->dept);
        $token = $this->tokenFor($user);

        Carbon::setTestNow('2026-12-19 09:59:59'); // 71 h 59 min 59 s
        $this->get(route('set-password.show', $token))->assertOk();

        Carbon::setTestNow('2026-12-19 10:00:00'); // exactly 72 h: over
        $this->get(route('set-password.show', $token))->assertNotFound();
    }

    public function test_a_link_stops_working_when_the_account_is_blocked_after_it_was_sent(): void
    {
        $user = $this->user('teacher', $this->dept);
        $token = $this->tokenFor($user);
        DB::table('users')->where('id', $user->id)->update(['status' => 'blacklisted']);

        $this->setPassword($token)->assertNotFound();
    }

    // ---------- password rules ----------

    public function test_a_weak_password_is_refused_and_the_link_is_not_used_up(): void
    {
        $user = $this->user('teacher', $this->dept);
        $token = $this->tokenFor($user);
        $hash = DB::table('users')->where('id', $user->id)->value('password');

        foreach (['short1A!', 'password-password', 'aaaaaaaaaaaaaaa', 'Qwerty-Qwerty-1'] as $weak) {
            $this->setPassword($token, $weak)->assertSessionHasErrors('password');
            $this->assertSame($hash, DB::table('users')->where('id', $user->id)->value('password'));
        }
        $this->setPassword($token, self::GOOD, 'Different-Phrase-99')->assertSessionHasErrors('password');
        $this->post(route('set-password.store', $token), [])->assertSessionHasErrors(['password', 'password_confirmation']);
        $this->assertNull(DB::table('password_setup_tokens')->where('user_id', $user->id)->value('used_at'));

        $this->setPassword($token)->assertRedirect(route('login')); // the link still works
    }

    public function test_a_password_with_the_email_name_is_refused(): void
    {
        $user = $this->user('teacher', $this->dept, ['email' => 'tarachandra@example.com']);
        $token = $this->tokenFor($user);

        $this->setPassword($token, 'Hello-tarachandra-9')->assertSessionHasErrors('password');
    }

    public function test_the_message_for_a_weak_password_never_repeats_it(): void
    {
        $token = $this->tokenFor($this->user('teacher', $this->dept));

        $response = $this->setPassword($token, 'short1A!');
        $this->assertStringNotContainsString('short1A!', json_encode(session('errors')->getBag('default')->all()));
        $response->assertSessionHasErrors('password');
    }

    public function test_the_password_policy_rules(): void
    {
        $this->assertNull(PasswordPolicy::problem(self::GOOD, self::GOOD, 'x@example.com'));
        $this->assertNotNull(PasswordPolicy::problem(self::GOOD, 'other', 'x@example.com'));
        $this->assertNotNull(PasswordPolicy::problem('Short-1', 'Short-1', 'x@example.com'));
        $this->assertNull(PasswordPolicy::problem('Abcde-12345x', 'Abcde-12345x', 'x@example.com'), '12 characters is allowed');
        $this->assertNotNull(PasswordPolicy::problem('Zzzzzzzzzzzzzzzz1', 'Zzzzzzzzzzzzzzzz1', 'x@example.com'), 'too few different characters');
        $this->assertNotNull(PasswordPolicy::problem('My-Welcome-Phrase-1', 'My-Welcome-Phrase-1', 'x@example.com'));
        $this->assertNotNull(PasswordPolicy::problem('Mango-jordan-Tree-7', 'Mango-jordan-Tree-7', 'jordan@example.com'));
        $this->assertNull(PasswordPolicy::problem('Mango-abc-Tree-7-Tree', 'Mango-abc-Tree-7-Tree', 'abc@example.com'), 'a very short email name is not checked');
        $current = Hash::make(self::GOOD);
        $this->assertNotNull(PasswordPolicy::problem(self::GOOD, self::GOOD, 'x@example.com', $current));
    }

    public function test_the_new_password_must_differ_from_the_current_one(): void
    {
        $user = $this->user('teacher', $this->dept, ['password' => Hash::make(self::GOOD)]);
        $token = $this->tokenFor($user);

        $this->setPassword($token)->assertSessionHasErrors('password');
    }

    // ---------- guessing ----------

    public function test_the_set_password_form_is_rate_limited(): void
    {
        $bad = str_repeat('c', 64);
        for ($i = 0; $i < 10; $i++) {
            $this->setPassword($bad)->assertNotFound();
        }
        $this->setPassword($bad)->assertStatus(429);
    }

    // ---------- links are made safely ----------

    public function test_only_the_hash_of_the_token_is_stored(): void
    {
        $user = $this->user('teacher', $this->dept);
        $token = $this->tokenFor($user, $this->su->id);

        $row = DB::table('password_setup_tokens')->where('user_id', $user->id)->first();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertSame('emailed', $row->kind);
        $this->assertSame($this->su->id, (int) $row->created_by);
        $this->assertStringNotContainsString($token, json_encode($row));
        $this->assertSame(64, strlen($token));
    }

    public function test_the_link_is_valid_for_72_hours(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $user = $this->user('teacher', $this->dept);
        $this->tokenFor($user);

        $this->assertSame('2026-12-19 10:00:00', DB::table('password_setup_tokens')->where('user_id', $user->id)->value('expires_at'));
        $this->assertSame(72, PasswordSetupLinks::VALID_HOURS);
    }

    public function test_a_new_link_cancels_the_older_unused_ones_and_only_those(): void
    {
        $user = $this->user('teacher', $this->dept);
        $other = $this->user('teacher', $this->dept);
        $old = $this->tokenFor($user);
        $otherToken = $this->tokenFor($other);
        $new = $this->tokenFor($user);

        $this->get(route('set-password.show', $old))->assertNotFound();
        $this->get(route('set-password.show', $new))->assertOk();
        $this->get(route('set-password.show', $otherToken))->assertOk();
        $this->assertSame(2, DB::table('password_setup_tokens')->where('user_id', $user->id)->count());
    }

    public function test_two_links_are_never_the_same(): void
    {
        $a = $this->tokenFor($this->user('teacher', $this->dept));
        $b = $this->tokenFor($this->user('teacher', $this->dept));

        $this->assertNotSame($a, $b);
    }

    public function test_the_link_address_comes_from_app_url_and_not_from_the_request(): void
    {
        $this->withServerVariables(['HTTP_HOST' => 'evil.example.net', 'HTTP_X_FORWARDED_HOST' => 'evil.example.net']);

        $this->actingAs($this->su)->post(route('admin.store'), $this->newAdminData())->assertSessionHas('success');

        $body = $this->sentEmails()->last()->getHtmlBody();
        $this->assertStringContainsString('https://attend.example.org/set-password/', $body);
        $this->assertStringNotContainsString('evil.example.net', $body);
    }

    public function test_a_trailing_slash_in_app_url_is_handled(): void
    {
        config(['app.url' => 'https://attend.example.org/']);
        $url = $this->links()->issue($this->user('teacher', $this->dept)->id);

        $this->assertStringStartsWith('https://attend.example.org/set-password/', $url);
    }

    // ---------- creating accounts ----------

    public function test_a_new_admin_gets_a_link_and_not_a_password(): void
    {
        $this->actingAs($this->su)->post(route('admin.store'), $this->newAdminData())->assertSessionHas('success');

        $user = DB::table('users')->where('email', 'asha@example.com')->first();
        $token = $this->tokenFromLastEmail();
        $this->assertSame(hash('sha256', $token), DB::table('password_setup_tokens')->where('user_id', $user->id)->value('token_hash'));
        $this->assertSame($this->su->id, (int) DB::table('password_setup_tokens')->where('user_id', $user->id)->value('created_by'));

        // The placeholder from an old template shows nothing, and no password is guessable
        $body = $this->sentEmails()->last()->getHtmlBody();
        $this->assertStringNotContainsString('{{', $body);
        $this->assertStringContainsString('login asha@example.com /  at Test College', $body);

        // The account cannot be entered by any password until the link is used
        $this->app['auth']->forgetGuards();
        foreach (['password', 'Password1', ''] as $guess) {
            $this->post(route('login.post'), ['email' => 'asha@example.com', 'password' => $guess])->assertSessionHasErrors();
        }
        $this->assertGuest();

        $this->setPassword($token)->assertRedirect(route('login'));
        $this->post(route('login.post'), ['email' => 'asha@example.com', 'password' => self::GOOD])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_a_new_teacher_gets_a_link(): void
    {
        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacherData())->assertSessionHas('success');

        $user = DB::table('users')->where('email', 'tara@example.com')->first();
        $this->assertSame(1, DB::table('password_setup_tokens')->where('user_id', $user->id)->count());
        $this->assertSame(hash('sha256', $this->tokenFromLastEmail()), DB::table('password_setup_tokens')->where('user_id', $user->id)->value('token_hash'));
        $this->assertStringContainsString('link is valid for 72 hours', $this->sentEmails()->last()->getHtmlBody());
    }

    public function test_the_standard_block_is_added_when_a_template_has_no_link_keyword(): void
    {
        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacherData());

        $body = $this->sentEmails()->last()->getHtmlBody();
        $this->assertStringContainsString('To set your password, open this link', $body);
        $this->assertSame(1, substr_count($body, 'https://attend.example.org/set-password/') / 2, 'one link, shown as the address and as the text');
    }

    public function test_a_template_with_the_link_keyword_is_used_as_written(): void
    {
        DB::table('email_templates')->where('slug', 'teacher-credentials')->update([
            'subject' => 'Welcome {{first_name}} {{set_password_link}}',
            'content' => '<p>Dear {{first_name}}, <a href="{{set_password_link}}">set it here</a>. Valid {{link_valid_hours}} hours.</p>',
        ]);

        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacherData());

        $mail = $this->sentEmails()->last();
        $this->assertStringNotContainsString('To set your password', $mail->getHtmlBody());
        $this->assertStringContainsString('Valid 72 hours.', $mail->getHtmlBody());
        $this->assertSame(1, substr_count($mail->getHtmlBody(), 'https://attend.example.org/set-password/'));
        $this->assertSame('Welcome Tara ', $mail->getSubject(), 'the link must never go into a subject line');
    }

    public function test_names_in_the_email_are_escaped(): void
    {
        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacherData(['first_name' => 'Ta<b>ra']));

        $body = $this->sentEmails()->last()->getHtmlBody();
        $this->assertStringNotContainsString('Ta<b>ra', $body);
        $this->assertStringContainsString('Ta&lt;b&gt;ra', $body);
    }

    public function test_bulk_upload_sends_each_person_their_own_link(): void
    {
        $csv = "First Name,Middle Name,Last Name,Mobile,Email,Department\n"
            . "Ravi,S,Kale,9111111111,ravi@example.com,BBA\n"
            . "Mina,,Joshi,,mina@example.com,BBA";

        $this->actingAs($this->su)->post(route('admin.upload'), ['csv_file' => UploadedFile::fake()->createWithContent('a.csv', $csv)])
            ->assertSessionHasNoErrors();

        $this->assertCount(2, $this->sentEmails());
        $tokens = $this->sentEmails()->map(function ($m) {
            preg_match('~/set-password/([a-f0-9]{64})~', $m->getHtmlBody(), $x);
            return $x[1];
        });
        $this->assertCount(2, $tokens->unique());
        foreach ($tokens as $token) {
            $this->assertSame(1, DB::table('password_setup_tokens')->where('token_hash', hash('sha256', $token))->count());
        }
        $this->assertSame(0, DB::table('users')->whereIn('email', ['ravi@example.com', 'mina@example.com'])
            ->get()->filter(fn ($u) => Hash::check('password', $u->password))->count());
    }

    public function test_teacher_bulk_upload_sends_each_person_a_link(): void
    {
        $csv = "FN,MN,LN,Sem,Div,Email,Mobile\nAnil,,Pawar,2,a,anil@example.com,9777777771\nBeena,,Rao,,,beena@example.com,9777777772";

        $this->actingAs($this->hod)->post(route('teacher.upload'), ['upload_file' => UploadedFile::fake()->createWithContent('t.csv', $csv)])
            ->assertSessionHasNoErrors();

        $this->assertCount(2, $this->sentEmails());
        $this->assertSame(2, DB::table('password_setup_tokens')->count());
        $this->assertSame(2, DB::table('password_setup_tokens')->whereNull('used_at')->whereNull('revoked_at')->count());

        // Each email carries the link that is stored for that very person
        foreach (['anil@example.com', 'beena@example.com'] as $email) {
            $mail = $this->sentEmails()->first(fn ($m) => $m->getTo()[0]->getAddress() === $email);
            $this->assertSame(1, preg_match('~/set-password/([a-f0-9]{64})~', $mail->getHtmlBody(), $m));
            $userId = DB::table('users')->where('email', $email)->value('id');
            $this->assertSame(hash('sha256', $m[1]), DB::table('password_setup_tokens')->where('user_id', $userId)->value('token_hash'));
        }
    }

    public function test_when_the_email_cannot_be_sent_the_account_exists_and_the_warning_says_how_to_fix_it(): void
    {
        Mail::shouldReceive('html')->andThrow(new \RuntimeException('smtp down'));

        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacherData())
            ->assertSessionHas('warning');

        $this->assertStringContainsString('Reset Password', (string) session('warning'));
        $this->assertDatabaseHas('users', ['email' => 'tara@example.com']);
    }

    // ---------- reset ----------

    public function test_reset_kills_the_old_password_and_the_sessions_at_once_and_sends_a_link(): void
    {
        $teacher = $this->user('teacher', $this->dept);
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $teacher->id, 'ip_address' => '1.1.1.1',
            'user_agent' => 'x', 'payload' => 'x', 'last_activity' => time()]);

        $this->actingAs($this->hod)->post(route('teacher.reset', $teacher->id))->assertSessionHas('success');

        $this->assertFalse(Hash::check('password', DB::table('users')->where('id', $teacher->id)->value('password')), 'the old password must stop working');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $teacher->id)->count());
        $token = $this->tokenFromLastEmail();
        $this->assertSame(hash('sha256', $token), DB::table('password_setup_tokens')->where('user_id', $teacher->id)->value('token_hash'));
        $this->assertContains("Reset password for Teacher: {$teacher->email}", $this->logActions());
    }

    public function test_the_whole_reset_flow_ends_with_the_person_choosing_a_password(): void
    {
        $admin = $this->user('admin', $this->dept, ['email' => 'flow@example.com']);

        $this->actingAs($this->su)->post(route('admin.reset', $admin->id))->assertSessionHas('success');
        $token = $this->tokenFromLastEmail();
        $this->app['auth']->forgetGuards();

        $this->setPassword($token)->assertRedirect(route('login'));
        $this->post(route('login.post'), ['email' => 'flow@example.com', 'password' => self::GOOD])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_a_second_reset_cancels_the_first_link(): void
    {
        $teacher = $this->user('teacher', $this->dept);

        $this->actingAs($this->hod)->post(route('teacher.reset', $teacher->id));
        $first = $this->tokenFromLastEmail();
        $this->actingAs($this->hod)->post(route('teacher.reset', $teacher->id));
        $second = $this->tokenFromLastEmail();

        $this->assertNotSame($first, $second);
        $this->get(route('set-password.show', $first))->assertNotFound();
        $this->get(route('set-password.show', $second))->assertOk();
    }

    public function test_when_the_reset_email_fails_nothing_changes_at_all(): void
    {
        $teacher = $this->user('teacher', $this->dept);
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $teacher->id, 'ip_address' => '1.1.1.1',
            'user_agent' => 'x', 'payload' => 'x', 'last_activity' => time()]);
        $oldLink = $this->tokenFor($teacher);
        $hash = DB::table('users')->where('id', $teacher->id)->value('password');
        Mail::shouldReceive('html')->andThrow(new \RuntimeException('smtp down'));

        $this->actingAs($this->hod)->post(route('teacher.reset', $teacher->id))->assertSessionHas('error');

        $this->assertSame($hash, DB::table('users')->where('id', $teacher->id)->value('password'));
        $this->assertTrue(Hash::check('password', $hash));
        $this->assertSame(1, DB::table('sessions')->where('user_id', $teacher->id)->count());
        $this->assertSame(1, DB::table('password_setup_tokens')->where('user_id', $teacher->id)->count());
        $this->assertNull(DB::table('password_setup_tokens')->where('user_id', $teacher->id)->value('revoked_at'), 'the earlier link must still be open');
        $this->get(route('set-password.show', $oldLink))->assertOk();
        $this->assertNotContains("Reset password for Teacher: {$teacher->email}", $this->logActions());
    }

    public function test_a_missing_template_changes_nothing_on_reset(): void
    {
        DB::table('email_templates')->where('slug', 'teacher-credentials')->delete();
        $teacher = $this->user('teacher', $this->dept);

        $this->actingAs($this->hod)->post(route('teacher.reset', $teacher->id))->assertSessionHas('error');

        $this->assertTrue(Hash::check('password', DB::table('users')->where('id', $teacher->id)->value('password')));
        $this->assertSame(0, DB::table('password_setup_tokens')->count());
    }

    public function test_the_super_admin_is_never_reset_through_a_link(): void
    {
        $other = $this->user('super_admin');
        $this->actingAs($this->su)->post(route('admin.reset', $other->id))->assertNotFound();

        $this->assertSame(0, DB::table('password_setup_tokens')->count());
        $this->assertTrue(Hash::check('password', DB::table('users')->where('id', $other->id)->value('password')));
    }

    // ---------- the table ----------

    public function test_the_token_hash_must_be_unique(): void
    {
        $user = $this->user('teacher', $this->dept);
        $row = ['user_id' => $user->id, 'kind' => 'emailed', 'token_hash' => hash('sha256', 'x'),
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()];
        DB::table('password_setup_tokens')->insert($row);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('password_setup_tokens')->insert($row);
    }

    public function test_only_known_kinds_are_allowed(): void
    {
        $user = $this->user('teacher', $this->dept);
        $row = fn (string $kind, string $h) => ['user_id' => $user->id, 'kind' => $kind, 'token_hash' => hash('sha256', $h),
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()];

        DB::table('password_setup_tokens')->insert($row('emailed', 'a'));
        DB::table('password_setup_tokens')->insert($row('fallback', 'b'));
        $this->assertSame(2, DB::table('password_setup_tokens')->count());

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('password_setup_tokens')->insert($row('sms', 'c'));
    }

    public function test_deleting_a_person_removes_their_links_and_keeps_who_created_them_safe(): void
    {
        $teacher = $this->user('teacher', $this->dept);
        $maker = $this->user('admin', $this->dept);
        $this->tokenFor($teacher, $maker->id);

        DB::table('users')->where('id', $maker->id)->delete();
        $this->assertNull(DB::table('password_setup_tokens')->where('user_id', $teacher->id)->value('created_by'));
        $this->assertSame(1, DB::table('password_setup_tokens')->where('user_id', $teacher->id)->count());

        DB::table('users')->where('id', $teacher->id)->delete();
        $this->assertSame(0, DB::table('password_setup_tokens')->count());
    }

    public function test_a_person_with_an_unused_link_can_still_be_deleted_from_the_screen(): void
    {
        $teacher = $this->user('teacher', $this->dept);
        $this->tokenFor($teacher);

        $this->actingAs($this->hod)->delete(route('teacher.delete', $teacher->id))->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $teacher->id]);
        $this->assertSame(0, DB::table('password_setup_tokens')->count());
    }
}
