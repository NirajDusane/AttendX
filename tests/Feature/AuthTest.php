<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
    }

    private function login(string $email, string $password = 'password')
    {
        return $this->post(route('login.post'), ['email' => $email, 'password' => $password]);
    }

    public function test_login_page_loads_for_guests(): void
    {
        $this->get('/')->assertOk()->assertSee('Welcome Back');
    }

    public function test_super_admin_login_goes_to_dashboard(): void
    {
        $u = $this->user('super_admin');
        $this->login($u->email)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_admin_login_goes_to_admin_dashboard(): void
    {
        $u = $this->user('admin', $this->dept());
        $this->login($u->email)->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $u = $this->user('admin', $this->dept());
        $this->login($u->email, 'nope')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_blacklisted_user_cannot_log_in(): void
    {
        $u = $this->user('admin', $this->dept(), ['status' => 'blacklisted']);
        $this->login($u->email)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_alumni_user_cannot_log_in(): void
    {
        $u = $this->user('admin', $this->dept(), ['status' => 'alumni']);
        $this->login($u->email)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_teacher_login_goes_to_the_teacher_dashboard(): void
    {
        $u = $this->user('teacher', $this->dept('D-teacher'));
        $this->login($u->email)->assertRedirect(route('teacher.dashboard'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_student_login_goes_to_my_class(): void
    {
        $u = $this->user('student', $this->dept('D-student'));
        $this->login($u->email)->assertRedirect(route('my-class'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_login_is_rate_limited(): void
    {
        $u = $this->user('admin', $this->dept());
        for ($i = 0; $i < 5; $i++) {
            $this->login($u->email, 'wrong')->assertStatus(302);
        }
        $this->login($u->email, 'wrong')->assertStatus(429);
        // Even the right password is blocked while limited
        $this->login($u->email)->assertStatus(429);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.manage'))->assertRedirect(route('login'));
    }

    public function test_logout_ends_the_session(): void
    {
        $u = $this->user('super_admin');
        $this->actingAs($u)->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_error_and_warning_flashes_are_displayed(): void
    {
        $u = $this->user('super_admin');
        $this->actingAs($u)->withSession(['error' => 'Boom happened', 'warning' => 'Careful now'])
            ->get(route('dashboard'))
            ->assertSee('Boom happened')
            ->assertSee('Careful now');
    }
}
