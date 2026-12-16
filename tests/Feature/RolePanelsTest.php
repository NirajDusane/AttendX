<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SidebarMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P1-05: teachers and students can sign in, each role lands on its own page, and the sidebar shows
 * only what that role may open. "Now" is 2026-03-10 10:00 UTC (15:30 IST).
 */
class RolePanelsTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptA;
    private int $deptB;
    private User $su;
    private User $hod;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-10 10:00:00');
        $this->seedCollege();
        $this->deptA = $this->dept('AlphaDept');
        $this->deptB = $this->dept('BetaDept');
        $this->su = $this->user('super_admin');
        $this->hod = $this->user('admin', $this->deptA);
        $this->teacher = $this->user('teacher', $this->deptA, ['first_name' => 'Tina', 'last_name' => 'Teach']);
        $this->student = $this->user('student', $this->deptA);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------- helpers ----------

    /** The paths of the links inside the sidebar, for the page this user lands on. */
    private function menu(User $user): array
    {
        $home = SidebarMenu::homeRoute($user);
        $html = $this->actingAs($user)->get(route($home))->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<aside class="sidebar".*?</aside>~s', $html, $m));
        preg_match_all('~<a href="([^"]*)"~', $m[0], $links);

        return array_map(fn ($href) => $href === '#' ? '#' : (parse_url($href, PHP_URL_PATH) ?: '/'), $links[1]);
    }

    private function path(string $routeName, array $params = []): string
    {
        return parse_url(route($routeName, $params), PHP_URL_PATH);
    }

    private function roleOnly(array $permissions, ?int $dept = null, ?string $starts = null, ?string $ends = null): int
    {
        return $this->addViceHod($this->teacher->id, $dept ?? $this->deptA, $permissions, $starts, $ends);
    }

    // ---------- sign-in ----------

    public function test_each_role_lands_on_its_own_page(): void
    {
        $expected = ['super_admin' => 'dashboard', 'admin' => 'admin.dashboard', 'teacher' => 'teacher.dashboard', 'student' => 'my-class'];

        foreach ([$this->su, $this->hod, $this->teacher, $this->student] as $user) {
            $this->post(route('login.post'), ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route($expected[$user->role]));
            $this->assertAuthenticatedAs($user);
            $this->app['auth']->forgetGuards();
            $this->flushSession();
        }
    }

    public function test_teachers_and_students_who_are_not_active_still_cannot_sign_in(): void
    {
        foreach (['teacher', 'student'] as $role) {
            foreach (['blacklisted' => 'blacklisted', 'alumni' => 'no longer active'] as $status => $text) {
                $user = $this->user($role, $this->deptA, ['status' => $status]);
                $this->post(route('login.post'), ['email' => $user->email, 'password' => 'password'])
                    ->assertRedirect(route('login'))->assertSessionHasErrors('email');
                $this->assertGuest();
            }
        }
    }

    public function test_a_wrong_password_still_fails_for_teachers_and_students(): void
    {
        foreach ([$this->teacher, $this->student] as $user) {
            $this->post(route('login.post'), ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }

    public function test_an_unknown_role_has_no_home_page(): void
    {
        $this->assertNull(SidebarMenu::homeRoute(new User(['role' => 'visitor'])));
    }

    public function test_the_home_page_for_each_role(): void
    {
        $this->assertSame('dashboard', SidebarMenu::homeRoute($this->su));
        $this->assertSame('admin.dashboard', SidebarMenu::homeRoute($this->hod));
        $this->assertSame('teacher.dashboard', SidebarMenu::homeRoute($this->teacher));
        $this->assertSame('my-class', SidebarMenu::homeRoute($this->student));
    }

    // ---------- teacher home page ----------

    public function test_the_teacher_home_page_shows_name_department_and_a_link(): void
    {
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('Tina Teach')
            ->assertSee('AlphaDept')
            ->assertSee(route('my-class-groups'), false)
            ->assertSee('You do not hold any Vice HOD role');
    }

    public function test_a_teacher_without_a_department_can_sign_in_and_sees_a_plain_message(): void
    {
        $lonely = $this->user('teacher', null, ['first_name' => 'Nodept']);

        $this->post(route('login.post'), ['email' => $lonely->email, 'password' => 'password'])->assertRedirect(route('teacher.dashboard'));
        $this->get(route('teacher.dashboard'))->assertOk()->assertSee('No department assigned yet. Please contact your HOD.');
        $this->get(route('my-class-groups'))->assertOk()->assertSee('No class groups found');
    }

    public function test_the_page_shows_roles_in_effect_and_upcoming_ones_with_their_permissions(): void
    {
        $this->roleOnly(['manage_teachers', 'view_reports'], $this->deptA, '2026-03-01 00:00:00', '2026-03-31 18:30:00');
        $this->roleOnly(['manage_subjects'], $this->deptB, '2026-04-10 18:30:00');

        $html = $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('In effect', $html);
        $this->assertStringContainsString('Add teachers, reset their passwords, delete them', $html);
        $this->assertStringContainsString('View reports', $html);
        $this->assertStringContainsString('to 31-03-2026', $html, 'the last day is shown as a whole IST day');
        $this->assertStringContainsString('BetaDept', $html);
        $this->assertStringContainsString('Starts on 11-04-2026', $html);
        $this->assertStringContainsString('Manage subjects', $html);
        $this->assertStringNotContainsString('You do not hold any Vice HOD role', $html);
    }

    public function test_finished_and_cancelled_roles_are_not_shown(): void
    {
        $this->roleOnly(['view_reports'], $this->deptA, '2026-01-01 00:00:00', '2026-02-01 00:00:00');   // finished
        $this->roleOnly(['manage_subjects'], $this->deptB, '2026-05-01 00:00:00', '2026-05-01 00:00:00'); // cancelled before it began

        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))
            ->assertOk()->assertSee('You do not hold any Vice HOD role')->assertDontSee('View reports')->assertDontSee('Manage subjects');
    }

    public function test_a_teacher_only_sees_their_own_roles(): void
    {
        $other = $this->user('teacher', $this->deptB);
        $this->addViceHod($other->id, $this->deptB, ['view_reports']);

        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))
            ->assertOk()->assertSee('You do not hold any Vice HOD role')->assertDontSee('View reports');
    }

    public function test_the_teacher_page_is_for_teachers_only(): void
    {
        $this->get(route('teacher.dashboard'))->assertRedirect(route('login'));
        foreach ([$this->su, $this->hod, $this->student] as $user) {
            $this->actingAs($user)->get(route('teacher.dashboard'))->assertForbidden();
        }
    }

    // ---------- student page ----------

    public function test_a_student_without_a_class_group_sees_a_plain_message(): void
    {
        $this->actingAs($this->student)->get(route('my-class'))->assertOk()->assertSee('You are not in a class group yet');
    }

    // ---------- sidebar ----------

    public function test_super_admin_sidebar(): void
    {
        $menu = $this->menu($this->su);

        foreach (['dashboard', 'admin.manage', 'templates.index', 'departments.index', 'academic-sessions.index', 'class-groups.index', 'vice-hods.index', 'admin.logs'] as $name) {
            $this->assertContains($this->path($name), $menu, $name);
        }
        foreach (['teacher.manage', 'my-class-groups', 'my-class', 'teacher.dashboard'] as $name) {
            $this->assertNotContains($this->path($name), $menu, $name);
        }
    }

    public function test_hod_sidebar(): void
    {
        $menu = $this->menu($this->hod);

        foreach (['admin.dashboard', 'teacher.manage', 'class-groups.index', 'vice-hods.index', 'admin.logs'] as $name) {
            $this->assertContains($this->path($name), $menu, $name);
        }
        foreach (['admin.manage', 'templates.index', 'departments.index', 'my-class-groups', 'my-class', 'teacher.dashboard'] as $name) {
            $this->assertNotContains($this->path($name), $menu, $name);
        }
    }

    public function test_plain_teacher_sidebar(): void
    {
        $this->assertSame([$this->path('teacher.dashboard'), $this->path('my-class-groups')], $this->menu($this->teacher));
    }

    public function test_student_sidebar_has_only_my_class(): void
    {
        $this->assertSame([$this->path('my-class')], $this->menu($this->student));
    }

    public function test_the_sidebar_shows_the_role_name(): void
    {
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertSee('TEACHER');
        $this->actingAs($this->student)->get(route('my-class'))->assertSee('STUDENT');
    }

    public static function permissionMenus(): array
    {
        return [
            'class groups' => [['manage_class_groups'], ['class-groups.index']],
            'class teachers' => [['assign_class_teachers'], ['class-groups.index']],
            'teachers' => [['manage_teachers'], ['teacher.manage']],
            'both' => [['manage_class_groups', 'manage_teachers'], ['class-groups.index', 'teacher.manage']],
            'no screen yet' => [['manage_students', 'manage_subjects', 'manage_timetable', 'approve_corrections', 'view_reports', 'view_department_dashboard'], []],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('permissionMenus')]
    public function test_a_vice_hod_sees_only_the_screens_their_permissions_open(array $permissions, array $shown): void
    {
        $this->roleOnly($permissions);

        $menu = $this->menu($this->teacher);

        foreach (['class-groups.index', 'teacher.manage'] as $name) {
            in_array($name, $shown, true)
                ? $this->assertContains($this->path($name), $menu, $name)
                : $this->assertNotContains($this->path($name), $menu, $name);
        }
        // Never the admin-only pages
        foreach (['vice-hods.index', 'admin.logs', 'dashboard', 'admin.dashboard', 'admin.manage'] as $name) {
            $this->assertNotContains($this->path($name), $menu, $name);
        }
        $this->assertContains($this->path('teacher.dashboard'), $menu);
        $this->assertContains($this->path('my-class-groups'), $menu);
    }

    public function test_every_link_a_vice_hod_sees_really_opens(): void
    {
        $this->roleOnly(['manage_class_groups', 'manage_teachers']);

        $this->actingAs($this->teacher)->get(route('class-groups.index'))->assertOk();
        $this->actingAs($this->teacher)->get(route('teacher.manage'))->assertOk();
    }

    public function test_an_ended_role_removes_the_menu_items_and_the_pages(): void
    {
        $this->roleOnly(['manage_class_groups', 'manage_teachers'], $this->deptA, '2026-01-01 00:00:00', '2026-03-10 09:59:59');

        $menu = $this->menu($this->teacher);
        $this->assertNotContains($this->path('class-groups.index'), $menu);
        $this->assertNotContains($this->path('teacher.manage'), $menu);
        $this->actingAs($this->teacher)->get(route('class-groups.index'))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('teacher.manage'))->assertForbidden();
    }

    public function test_a_role_that_has_not_started_gives_no_menu_items(): void
    {
        $this->roleOnly(['manage_class_groups', 'manage_teachers'], $this->deptA, '2026-03-11 00:00:00');

        $menu = $this->menu($this->teacher);
        $this->assertNotContains($this->path('class-groups.index'), $menu);
        $this->assertNotContains($this->path('teacher.manage'), $menu);
    }

    public function test_a_role_in_another_department_still_gives_the_menu_item(): void
    {
        $this->roleOnly(['manage_teachers'], $this->deptB);

        $this->assertContains($this->path('teacher.manage'), $this->menu($this->teacher));
    }

    public function test_menu_helper_follows_the_same_rules_as_the_pages(): void
    {
        $this->assertTrue(SidebarMenu::showClassGroups($this->su));
        $this->assertTrue(SidebarMenu::showClassGroups($this->hod));
        $this->assertFalse(SidebarMenu::showClassGroups($this->teacher));
        $this->assertFalse(SidebarMenu::showClassGroups($this->student));
        $this->assertFalse(SidebarMenu::showManageTeachers($this->su));
        $this->assertTrue(SidebarMenu::showManageTeachers($this->hod));
        $this->assertFalse(SidebarMenu::showManageTeachers($this->teacher));
        $this->assertFalse(SidebarMenu::showManageTeachers($this->student));
        $this->assertTrue(SidebarMenu::showDashboard($this->teacher));
        $this->assertFalse(SidebarMenu::showDashboard($this->student));
        $this->assertTrue(SidebarMenu::isAdminSide($this->hod));
        $this->assertFalse(SidebarMenu::isAdminSide($this->teacher));

        // A blacklisted Vice HOD gets nothing from the role
        $this->roleOnly(['manage_class_groups', 'manage_teachers']);
        DB::table('users')->where('id', $this->teacher->id)->update(['status' => 'blacklisted']);
        $fresh = User::find($this->teacher->id);
        $this->assertFalse(SidebarMenu::showClassGroups($fresh));
        $this->assertFalse(SidebarMenu::showManageTeachers($fresh));
    }

    // ---------- what teachers and students still cannot open ----------

    public static function adminOnlyPages(): array
    {
        return [
            'dashboard' => ['dashboard'], 'admin.dashboard' => ['admin.dashboard'], 'admin.logs' => ['admin.logs'],
            'vice-hods.index' => ['vice-hods.index'], 'admin.manage' => ['admin.manage'], 'templates.index' => ['templates.index'],
            'departments.index' => ['departments.index'], 'academic-sessions.index' => ['academic-sessions.index'],
            'class-groups.index' => ['class-groups.index'], 'teacher.manage' => ['teacher.manage'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminOnlyPages')]
    public function test_a_plain_teacher_and_a_student_cannot_open_admin_pages(string $routeName): void
    {
        foreach ([$this->teacher, $this->student] as $user) {
            $this->actingAs($user)->get(route($routeName))->assertForbidden();
        }
    }

    public function test_a_student_cannot_open_teacher_pages_and_a_teacher_cannot_open_the_student_page(): void
    {
        $this->actingAs($this->student)->get(route('my-class-groups'))->assertForbidden();
        $this->actingAs($this->student)->get(route('teacher.dashboard'))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('my-class'))->assertForbidden();
    }

    public function test_a_blacklisted_teacher_is_signed_out_on_the_next_click(): void
    {
        DB::table('users')->where('id', $this->teacher->id)->update(['status' => 'blacklisted']);

        $this->actingAs(User::find($this->teacher->id))->get(route('teacher.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_logout_works_for_teacher_and_student(): void
    {
        foreach ([$this->teacher, $this->student] as $user) {
            $this->actingAs($user)->post(route('logout'))->assertRedirect('/');
            $this->assertGuest();
        }
    }
}
