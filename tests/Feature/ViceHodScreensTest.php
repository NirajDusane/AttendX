<?php

namespace Tests\Feature;

use App\Http\Controllers\ViceHodController;
use App\Models\User;
use App\Support\DepartmentAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P1-09: the HOD / Super Admin screen for Vice HOD rights, and the existing class group and teacher
 * screens opened to teachers who hold the matching permission.
 *
 * "Now" is 2026-03-10 10:00 UTC, which is 15:30 on 10 March in IST.
 */
class ViceHodScreensTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptA;
    private int $deptB;
    private int $deptC;
    private User $superAdmin;
    private User $hodA;
    private User $hodB;
    private User $teacherA;   // plain teacher in A, no role
    private User $teacherB;   // teacher in B
    private User $viceA;      // teacher in A, Vice HOD of A when a test gives the role

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-10 10:00:00');

        $this->seedCollege();
        $this->seedTemplates();
        $this->deptA = $this->dept('AlphaDept');
        $this->deptB = $this->dept('BetaDept');
        $this->deptC = $this->dept('GammaDept');
        $this->superAdmin = $this->user('super_admin');
        $this->hodA = $this->user('admin', $this->deptA, ['first_name' => 'HodAlpha']);
        $this->hodB = $this->user('admin', $this->deptB, ['first_name' => 'HodBeta']);
        $this->teacherA = $this->user('teacher', $this->deptA, ['first_name' => 'Amit', 'last_name' => 'Alpha']);
        $this->teacherB = $this->user('teacher', $this->deptB, ['first_name' => 'Bharat', 'last_name' => 'Beta']);
        $this->viceA = $this->user('teacher', $this->deptA, ['first_name' => 'Vikram', 'last_name' => 'Vice']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function roleCount(): int
    {
        return DB::table('department_role_assignments')->count();
    }

    private function logCount(): int
    {
        return DB::table('activity_logs')->count();
    }

    private function grantPayload(array $override = []): array
    {
        return array_merge([
            'department_id' => $this->deptA,
            'teacher_id' => $this->teacherA->id,
            'permissions' => ['view_reports'],
        ], $override);
    }

    // =====================================================================
    // The Vice HOD screen: who can open it
    // =====================================================================

    public function test_the_super_admin_and_a_hod_can_open_the_screen(): void
    {
        $this->actingAs($this->superAdmin)->get(route('vice-hods.index'))->assertOk()->assertSee('Give Vice HOD Rights');
        $this->actingAs($this->hodA)->get(route('vice-hods.index'))->assertOk()->assertSee('Give Vice HOD Rights');
    }

    /** @return array<string, array{string}> */
    public static function blockedKinds(): array
    {
        return [
            'plain teacher' => ['teacher'],
            'vice hod with every permission' => ['vice'],
            'student' => ['student'],
        ];
    }

    private function blockedUser(string $kind): User
    {
        return match ($kind) {
            'teacher' => $this->teacherA,
            'vice' => tap($this->viceA, fn ($u) => $this->addViceHod($u->id, $this->deptA, DepartmentAccess::PERMISSIONS)),
            'student' => $this->user('student', $this->deptA),
        };
    }

    #[DataProvider('blockedKinds')]
    public function test_nobody_else_can_use_the_screen_in_any_way(string $kind): void
    {
        $user = $this->blockedUser($kind);
        $role = $this->addViceHod($this->teacherB->id, $this->deptA, ['view_reports']);
        $roles = $this->roleCount();
        $logs = $this->logCount();

        $this->actingAs($user)->get(route('vice-hods.index'))->assertForbidden();
        $this->actingAs($user)->post(route('vice-hods.store'), $this->grantPayload())->assertForbidden();
        $this->actingAs($user)->post(route('vice-hods.change', $role), ['permissions' => ['manage_teachers']])->assertForbidden();
        $this->actingAs($user)->post(route('vice-hods.end', $role), ['when' => 'now'])->assertForbidden();

        $this->assertSame($roles, $this->roleCount());
        $this->assertSame($logs, $this->logCount());
        $this->assertNull(DB::table('department_role_assignments')->where('id', $role)->value('ended_by'));
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get(route('vice-hods.index'))->assertRedirect(route('login'));
        $this->post(route('vice-hods.store'), $this->grantPayload())->assertRedirect(route('login'));
    }

    public function test_a_hod_without_a_department_gets_the_usual_message(): void
    {
        $lost = $this->user('admin');

        $this->actingAs($lost)->get(route('vice-hods.index'))->assertRedirect(route('admin.dashboard'))->assertSessionHas('error');
        $this->actingAs($lost)->post(route('vice-hods.store'), $this->grantPayload())->assertSessionHasErrors('department');
        $this->assertSame(0, $this->roleCount());
    }

    public function test_a_blocked_account_with_rights_is_signed_out_before_the_screen(): void
    {
        $blocked = $this->user('admin', $this->deptA, ['status' => 'blacklisted']);

        $this->actingAs($blocked)->get(route('vice-hods.index'))->assertRedirect(route('login'));
    }

    public function test_the_sidebar_link_shows_for_the_super_admin_and_the_hod(): void
    {
        $this->actingAs($this->hodA)->get(route('admin.dashboard'))->assertOk()->assertSee(route('vice-hods.index'));
        $this->actingAs($this->superAdmin)->get(route('dashboard'))->assertOk()->assertSee(route('vice-hods.index'));
    }

    // =====================================================================
    // The Vice HOD screen: what it shows
    // =====================================================================

    public function test_a_hod_sees_only_their_own_departments_roles_and_teachers(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);
        $this->addViceHod($this->teacherB->id, $this->deptB, ['manage_teachers']);

        $page = $this->actingAs($this->hodA)->get(route('vice-hods.index'))->assertOk();

        $page->assertSee('Vikram')->assertSee('Amit');
        $page->assertDontSee('Bharat');
        $page->assertDontSee('BetaDept');
    }

    public function test_the_super_admin_sees_every_department_and_can_filter(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);
        $this->addViceHod($this->teacherB->id, $this->deptB, ['manage_teachers']);

        $this->actingAs($this->superAdmin)->get(route('vice-hods.index'))->assertOk()->assertSee('Vikram')->assertSee('Bharat');

        // (the teacher drop-down lists every teacher for the Super Admin, so check the role lists themselves)
        $filtered = $this->actingAs($this->superAdmin)->get(route('vice-hods.index', ['department_id' => $this->deptB]))->assertOk();
        $this->assertSame(['Bharat'], $filtered->viewData('current')->map(fn ($r) => $r->user->first_name)->all());
    }

    public function test_roles_are_sorted_into_current_upcoming_and_history(): void
    {
        $now = now();
        $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);                                                                  // current
        $upcoming = $this->user('teacher', $this->deptA, ['first_name' => 'Upcoming']);
        $this->addViceHod($upcoming->id, $this->deptA, ['view_reports'], $now->copy()->addDays(3)->toDateTimeString());                       // upcoming
        $ended = $this->user('teacher', $this->deptA, ['first_name' => 'Finished']);
        $this->addViceHod($ended->id, $this->deptA, ['view_reports'], $now->copy()->subDays(9)->toDateTimeString(), $now->copy()->subDays(2)->toDateTimeString());
        $cancelled = $this->user('teacher', $this->deptA, ['first_name' => 'Cancelled']);
        $start = $now->copy()->addDays(5)->toDateTimeString();
        $this->addViceHod($cancelled->id, $this->deptA, ['view_reports'], $start, $start);                                                    // cancelled before it started

        $viewData = $this->actingAs($this->hodA)->get(route('vice-hods.index'))->assertOk()->viewData('current');
        $this->assertSame(['Vikram'], $viewData->map(fn ($r) => $r->user->first_name)->all());
        $page = $this->actingAs($this->hodA)->get(route('vice-hods.index'));
        $this->assertSame(['Upcoming'], $page->viewData('upcoming')->map(fn ($r) => $r->user->first_name)->all());
        $this->assertEqualsCanonicalizing(['Finished', 'Cancelled'], $page->viewData('ended')->map(fn ($r) => $r->user->first_name)->all());
    }

    public function test_the_teacher_list_for_a_hod_is_their_own_active_teachers_only(): void
    {
        $this->user('teacher', $this->deptA, ['first_name' => 'Blocked', 'status' => 'blacklisted']);
        $this->user('student', $this->deptA, ['first_name' => 'Studenty']);

        $page = $this->actingAs($this->hodA)->get(route('vice-hods.index'))->assertOk();

        $names = $page->viewData('teachers')->pluck('first_name')->all();
        $this->assertEqualsCanonicalizing(['Amit', 'Vikram'], $names);
        $page->assertDontSee('Blocked')->assertDontSee('Studenty')->assertDontSee('HodAlpha</option>', false);
    }

    public function test_every_permission_has_a_plain_label_and_all_nine_are_on_the_form(): void
    {
        $this->assertEqualsCanonicalizing(DepartmentAccess::PERMISSIONS, array_keys(ViceHodController::PERMISSION_LABELS));

        $page = $this->actingAs($this->hodA)->get(route('vice-hods.index'))->assertOk();
        foreach (DepartmentAccess::PERMISSIONS as $permission) {
            $page->assertSee('value="' . $permission . '"', false);
        }
        $page->assertSee('screen not built yet');
    }

    // =====================================================================
    // Giving rights
    // =====================================================================

    public function test_a_hod_gives_rights_to_a_teacher_of_their_department(): void
    {
        $this->actingAs($this->hodA)
            ->post(route('vice-hods.store'), $this->grantPayload(['permissions' => ['view_reports', 'manage_teachers']]))
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        $role = DB::table('department_role_assignments')->first();
        $this->assertSame($this->teacherA->id, (int) $role->user_id);
        $this->assertSame($this->deptA, (int) $role->department_id);
        $this->assertSame($this->hodA->id, (int) $role->granted_by);
        $this->assertSame('2026-03-10 10:00:00', $role->starts_at, 'an empty start date means now');
        $this->assertNull($role->ended_at);
        $this->assertEqualsCanonicalizing(['view_reports', 'manage_teachers'], DB::table('department_role_permissions')->pluck('permission')->all());
        $this->assertTrue(DepartmentAccess::allows($this->teacherA, 'manage_teachers', $this->deptA));
        $this->assertStringContainsString('Granted Vice HOD rights', DB::table('activity_logs')->orderByDesc('id')->value('action'));
    }

    public function test_the_super_admin_gives_rights_in_a_chosen_department(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('vice-hods.store'), $this->grantPayload(['department_id' => $this->deptB, 'teacher_id' => $this->teacherB->id]))
            ->assertSessionHas('success');

        $this->assertTrue(DepartmentAccess::allows($this->teacherB, 'view_reports', $this->deptB));
    }

    public function test_the_super_admin_can_pick_a_teacher_of_another_department_from_the_list(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('vice-hods.store'), $this->grantPayload(['department_id' => $this->deptA, 'teacher_id' => $this->teacherB->id]))
            ->assertSessionHas('success');

        $this->assertTrue(DepartmentAccess::allows($this->teacherB, 'view_reports', $this->deptA));
        $this->assertFalse(DepartmentAccess::allows($this->teacherB, 'view_reports', $this->deptB));
    }

    public function test_the_super_admin_must_choose_a_department(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('vice-hods.store'), $this->grantPayload(['department_id' => '']))
            ->assertSessionHasErrors('department');

        $this->assertSame(0, $this->roleCount());
    }

    public function test_a_hod_cannot_aim_the_grant_at_another_department_by_changing_the_form(): void
    {
        // The form field is ignored for a HOD: the grant goes to their own department.
        $this->actingAs($this->hodA)
            ->post(route('vice-hods.store'), $this->grantPayload(['department_id' => $this->deptB]))
            ->assertSessionHas('success');

        $this->assertSame([$this->deptA], DB::table('department_role_assignments')->pluck('department_id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_a_hod_cannot_pick_a_teacher_of_another_department_from_the_list_by_id(): void
    {
        $this->actingAs($this->hodA)
            ->post(route('vice-hods.store'), $this->grantPayload(['teacher_id' => $this->teacherB->id]))
            ->assertSessionHasErrors('teacher');

        $this->assertSame(0, $this->roleCount());
    }

    public function test_a_hod_can_give_rights_to_a_teacher_of_another_department_by_exact_email(): void
    {
        $this->actingAs($this->hodA)
            ->post(route('vice-hods.store'), $this->grantPayload(['teacher_id' => '', 'teacher_email' => '  ' . $this->teacherB->email . ' ']))
            ->assertSessionHas('success');

        $this->assertTrue(DepartmentAccess::allows($this->teacherB, 'view_reports', $this->deptA));
        $this->assertFalse(DepartmentAccess::allows($this->teacherB, 'view_reports', $this->deptB));
    }

    public function test_the_other_departments_teacher_list_is_never_sent_to_a_hod(): void
    {
        $page = $this->actingAs($this->hodA)->get(route('vice-hods.index'))->assertOk();

        $page->assertDontSee($this->teacherB->email);
        $page->assertDontSee('Bharat');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badTeacherChoices(): array
    {
        return [
            'neither picked nor typed' => [['teacher_id' => '', 'teacher_email' => '']],
            'both picked and typed' => [['teacher_id' => 'self', 'teacher_email' => 'self']],
            'an email nobody has' => [['teacher_id' => '', 'teacher_email' => 'nobody@example.test']],
            'an id nobody has' => [['teacher_id' => 99999, 'teacher_email' => '']],
            'text that is not an email' => [['teacher_id' => '', 'teacher_email' => 'not an email']],
        ];
    }

    #[DataProvider('badTeacherChoices')]
    public function test_a_bad_teacher_choice_is_refused_and_writes_nothing(array $choice): void
    {
        foreach ($choice as $key => $value) {
            if ($value === 'self') {
                $choice[$key] = $key === 'teacher_id' ? $this->teacherA->id : $this->teacherA->email;
            }
        }
        $logs = $this->logCount();

        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload($choice))->assertSessionHasErrors('teacher');

        $this->assertSame(0, $this->roleCount());
        $this->assertSame($logs, $this->logCount());
    }

    public function test_an_email_that_belongs_to_a_non_teacher_gets_the_same_answer_as_an_unknown_email(): void
    {
        $student = $this->user('student', $this->deptA);
        $blocked = $this->user('teacher', $this->deptA, ['status' => 'blacklisted']);

        $messages = [];
        foreach ([$student->email, $this->hodB->email, $blocked->email, 'nobody@example.test'] as $email) {
            $response = $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload(['teacher_id' => '', 'teacher_email' => $email]));
            $response->assertSessionHasErrors('teacher');
            $messages[] = session('errors')->first('teacher');
        }

        $this->assertCount(1, array_unique($messages), 'the screen must not reveal who has which account');
        $this->assertSame(0, $this->roleCount());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badPermissionInput(): array
    {
        return [
            'nothing ticked' => [['permissions' => []], 'permissions'],
            'field missing' => [['permissions' => null], 'permissions'],
            'an unknown name' => [['permissions' => ['view_reports', 'delete_college']], 'permissions'],
            'a nested value' => [['permissions' => [['view_reports']]], 'permissions.0'],
        ];
    }

    #[DataProvider('badPermissionInput')]
    public function test_bad_permission_input_is_refused_and_writes_nothing(array $override, string $errorKey): void
    {
        $payload = $this->grantPayload($override);
        if ($override['permissions'] === null) {
            unset($payload['permissions']);
        }

        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $payload)->assertSessionHasErrors($errorKey);

        $this->assertSame(0, $this->roleCount());
        $this->assertSame(0, DB::table('department_role_permissions')->count());
    }

    public function test_a_teacher_who_already_has_a_role_there_is_refused(): void
    {
        $this->addViceHod($this->teacherA->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload(['permissions' => ['manage_teachers']]))->assertSessionHasErrors('teacher');

        $this->assertSame(1, $this->roleCount());
    }

    public function test_an_inactive_department_is_refused(): void
    {
        DB::table('departments')->where('id', $this->deptA)->update(['is_active' => false]);

        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload())->assertSessionHasErrors('department');

        $this->assertSame(0, $this->roleCount());
    }

    // ---------- dates (whole days, IST) ----------

    public function test_a_start_day_in_the_future_starts_at_the_beginning_of_that_day_in_ist(): void
    {
        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload(['starts_on' => '2026-03-12']))->assertSessionHas('success');

        // 12 March 00:00 IST = 11 March 18:30 UTC
        $this->assertSame('2026-03-11 18:30:00', DB::table('department_role_assignments')->value('starts_at'));
        $this->assertFalse(DepartmentAccess::allows($this->teacherA, 'view_reports', $this->deptA));

        Carbon::setTestNow('2026-03-11 18:30:00');
        $this->assertTrue(DepartmentAccess::allows($this->teacherA, 'view_reports', $this->deptA));
    }

    public function test_a_start_day_of_today_means_now(): void
    {
        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload(['starts_on' => '2026-03-10']))->assertSessionHas('success');

        $this->assertSame('2026-03-10 10:00:00', DB::table('department_role_assignments')->value('starts_at'));
        $this->assertTrue(DepartmentAccess::allows($this->teacherA, 'view_reports', $this->deptA));
    }

    public function test_a_start_day_in_the_past_is_refused(): void
    {
        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload(['starts_on' => '2026-03-09']))->assertSessionHasErrors('starts_at');

        $this->assertSame(0, $this->roleCount());
    }

    public function test_the_ist_date_is_used_not_the_utc_date_near_midnight(): void
    {
        // 18:45 UTC on 10 March is 00:15 IST on 11 March. "Today" in IST is therefore 11 March.
        Carbon::setTestNow('2026-03-10 18:45:00');

        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload(['starts_on' => '2026-03-10']))->assertSessionHasErrors('starts_at');
        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload(['starts_on' => '2026-03-11']))->assertSessionHas('success');

        $this->assertSame('2026-03-10 18:45:00', DB::table('department_role_assignments')->value('starts_at'));
    }

    public function test_the_last_day_is_included_and_the_rights_stop_at_the_end_of_it_in_ist(): void
    {
        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload(['ends_on' => '2026-03-15']))->assertSessionHas('success');

        // end of 15 March IST = 16 March 00:00 IST = 15 March 18:30 UTC
        $this->assertSame('2026-03-15 18:30:00', DB::table('department_role_assignments')->value('ended_at'));

        Carbon::setTestNow('2026-03-15 18:29:59');
        $this->assertTrue(DepartmentAccess::allows($this->teacherA, 'view_reports', $this->deptA), 'still the last day in IST');

        Carbon::setTestNow('2026-03-15 18:30:00');
        $this->assertFalse(DepartmentAccess::allows($this->teacherA, 'view_reports', $this->deptA));
    }

    public function test_a_last_day_before_the_first_day_is_refused(): void
    {
        $this->actingAs($this->hodA)
            ->post(route('vice-hods.store'), $this->grantPayload(['starts_on' => '2026-03-20', 'ends_on' => '2026-03-18']))
            ->assertSessionHasErrors('ends_at');

        $this->assertSame(0, $this->roleCount());
    }

    public function test_a_one_day_role_works(): void
    {
        $this->actingAs($this->hodA)
            ->post(route('vice-hods.store'), $this->grantPayload(['starts_on' => '2026-03-12', 'ends_on' => '2026-03-12']))
            ->assertSessionHas('success');

        $this->assertSame('2026-03-11 18:30:00', DB::table('department_role_assignments')->value('starts_at'));
        $this->assertSame('2026-03-12 18:30:00', DB::table('department_role_assignments')->value('ended_at'));
    }

    /** @return array<string, array{string, string}> */
    public static function badDates(): array
    {
        return [
            'start not a date' => ['starts_on', 'tomorrow'],
            'start wrong format' => ['starts_on', '12-03-2026'],
            'end not a date' => ['ends_on', 'never'],
            'impossible day' => ['ends_on', '2026-02-31'],
        ];
    }

    #[DataProvider('badDates')]
    public function test_unreadable_dates_are_refused(string $field, string $value): void
    {
        $this->actingAs($this->hodA)->post(route('vice-hods.store'), $this->grantPayload([$field => $value]))->assertSessionHasErrors($field);

        $this->assertSame(0, $this->roleCount());
    }

    // =====================================================================
    // Changing and ending
    // =====================================================================

    public function test_a_hod_changes_permissions_and_the_history_is_kept(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodA)->post(route('vice-hods.change', $role), ['permissions' => ['manage_teachers', 'manage_students']])
            ->assertSessionHas('success')->assertSessionHasNoErrors();

        $this->assertSame(2, $this->roleCount());
        $this->assertNotNull(DB::table('department_role_assignments')->where('id', $role)->value('ended_at'));
        $this->assertFalse(DepartmentAccess::allows($this->viceA, 'view_reports', $this->deptA));
        $this->assertTrue(DepartmentAccess::allows($this->viceA, 'manage_teachers', $this->deptA));
    }

    public function test_changing_to_the_same_or_to_no_permissions_is_refused(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodA)->post(route('vice-hods.change', $role), ['permissions' => ['view_reports']])->assertSessionHasErrors('permissions');
        $this->actingAs($this->hodA)->post(route('vice-hods.change', $role), ['permissions' => []])->assertSessionHasErrors('permissions');
        $this->actingAs($this->hodA)->post(route('vice-hods.change', $role), ['permissions' => ['bogus']])->assertSessionHasErrors('permissions');

        $this->assertSame(1, $this->roleCount());
    }

    public function test_the_hod_of_another_department_cannot_change_or_end_a_role(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodB)->post(route('vice-hods.change', $role), ['permissions' => ['manage_teachers']])->assertForbidden();
        $this->actingAs($this->hodB)->post(route('vice-hods.end', $role), ['when' => 'now'])->assertForbidden();

        $this->assertSame(1, $this->roleCount());
        $this->assertNull(DB::table('department_role_assignments')->where('id', $role)->value('ended_at'));
    }

    public function test_an_unknown_role_is_a_404(): void
    {
        $this->actingAs($this->hodA)->post(route('vice-hods.change', 99999), ['permissions' => ['view_reports']])->assertNotFound();
        $this->actingAs($this->hodA)->post(route('vice-hods.end', 99999), ['when' => 'now'])->assertNotFound();
    }

    public function test_ending_now_stops_the_rights_at_once(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), ['when' => 'now'])->assertSessionHas('success');

        $row = DB::table('department_role_assignments')->where('id', $role)->first();
        $this->assertSame('2026-03-10 10:00:00', $row->ended_at);
        $this->assertSame($this->hodA->id, (int) $row->ended_by);
        $this->assertFalse(DepartmentAccess::allows($this->viceA, 'view_reports', $this->deptA));
    }

    public function test_the_super_admin_can_end_a_role_in_any_department(): void
    {
        $role = $this->addViceHod($this->teacherB->id, $this->deptB, ['view_reports']);

        $this->actingAs($this->superAdmin)->post(route('vice-hods.end', $role), ['when' => 'now'])->assertSessionHas('success');

        $this->assertFalse(DepartmentAccess::allows($this->teacherB, 'view_reports', $this->deptB));
    }

    public function test_ending_after_a_last_day_keeps_the_rights_until_the_end_of_that_day_in_ist(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), ['when' => 'date', 'ends_on' => '2026-03-12'])->assertSessionHas('success');

        $this->assertSame('2026-03-12 18:30:00', DB::table('department_role_assignments')->where('id', $role)->value('ended_at'));
        $this->assertTrue(DepartmentAccess::allows($this->viceA, 'view_reports', $this->deptA));
        Carbon::setTestNow('2026-03-12 18:30:00');
        $this->assertFalse(DepartmentAccess::allows($this->viceA, 'view_reports', $this->deptA));
    }

    public function test_ending_after_a_date_needs_a_date_and_not_one_in_the_past(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), ['when' => 'date'])->assertSessionHasErrors('ends_on');
        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), ['when' => 'date', 'ends_on' => '2026-03-01'])->assertSessionHasErrors('ends_at');
        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), ['when' => 'later'])->assertSessionHasErrors('when');
        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), [])->assertSessionHasErrors('when');

        $this->assertNull(DB::table('department_role_assignments')->where('id', $role)->value('ended_at'));
    }

    public function test_ending_a_role_that_has_already_ended_is_refused(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports'], now()->subDays(5)->toDateTimeString(), now()->subDay()->toDateTimeString());

        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), ['when' => 'now'])->assertSessionHasErrors('assignment');
    }

    public function test_cancelling_a_role_that_has_not_started_moves_it_to_history(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports'], now()->addDays(4)->toDateTimeString());

        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), ['when' => 'now'])->assertSessionHas('success');

        $page = $this->actingAs($this->hodA)->get(route('vice-hods.index'));
        $this->assertCount(0, $page->viewData('upcoming'));
        $this->assertCount(1, $page->viewData('ended'));
    }

    public function test_the_screen_never_deletes_a_role(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodA)->post(route('vice-hods.change', $role), ['permissions' => ['manage_teachers']]);
        $this->actingAs($this->hodA)->post(route('vice-hods.end', DB::table('department_role_assignments')->max('id')), ['when' => 'now']);

        $this->assertSame(2, $this->roleCount());
        $this->assertSame(2, DB::table('department_role_permissions')->count());
        $this->assertNotNull(DB::table('department_role_assignments')->where('id', $role)->value('id'));
    }

    // =====================================================================
    // Class group screens, opened to permission holders
    // =====================================================================

    /** @return array<string, array{string}> */
    public static function classGroupRoutes(): array
    {
        return [
            'list' => ['index'],
            'add' => ['store'],
            'edit' => ['update'],
            'switch on or off' => ['toggle'],
            'class teacher history' => ['history'],
            'choose class teacher' => ['assign'],
        ];
    }

    private function callClassGroupRoute(User $user, string $which, int $groupId, array $extra = [])
    {
        $request = $this->actingAs($user);

        return match ($which) {
            'index' => $request->get(route('class-groups.index')),
            'store' => $request->post(route('class-groups.store'), array_merge(['department_id' => $this->deptA, 'academic_session_id' => $this->currentSessionId(), 'period_number' => 2, 'division' => 'Z'], $extra)),
            'update' => $request->put(route('class-groups.update', $groupId), array_merge(['academic_session_id' => $this->currentSessionId(), 'period_number' => 3, 'division' => 'Y'], $extra)),
            'toggle' => $request->post(route('class-groups.toggle', $groupId), $extra),
            'history' => $request->get(route('class-groups.history', $groupId)),
            'assign' => $request->post(route('class-groups.assign', $groupId), array_merge(['teacher_id' => $this->teacherA->id], $extra)),
        };
    }

    #[DataProvider('classGroupRoutes')]
    public function test_a_teacher_with_no_role_cannot_use_any_class_group_route(string $which): void
    {
        $group = $this->classGroup($this->deptA);
        $before = DB::table('class_groups')->count();

        $this->callClassGroupRoute($this->teacherA, $which, $group)->assertForbidden();

        $this->assertSame($before, DB::table('class_groups')->count());
        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
    }

    #[DataProvider('classGroupRoutes')]
    public function test_a_permission_for_something_else_opens_nothing_here(string $which): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers', 'view_reports', 'manage_students']);
        $group = $this->classGroup($this->deptA);

        $this->callClassGroupRoute($this->viceA, $which, $group)->assertForbidden();
    }

    /** @return array<string, array{string, bool}> route => allowed with manage_class_groups only */
    public static function manageOnly(): array
    {
        return [
            'list' => ['index', true],
            'add' => ['store', true],
            'edit' => ['update', true],
            'switch on or off' => ['toggle', true],
            'class teacher history' => ['history', false],
            'choose class teacher' => ['assign', false],
        ];
    }

    #[DataProvider('manageOnly')]
    public function test_manage_class_groups_opens_exactly_its_own_routes(string $which, bool $allowed): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups']);
        $group = $this->classGroup($this->deptA);

        $response = $this->callClassGroupRoute($this->viceA, $which, $group);

        $allowed ? $this->assertTrue($response->status() < 400, "$which should be allowed, got {$response->status()}") : $response->assertForbidden();
    }

    /** @return array<string, array{string, bool}> */
    public static function assignOnly(): array
    {
        return [
            'list' => ['index', true],
            'add' => ['store', false],
            'edit' => ['update', false],
            'switch on or off' => ['toggle', false],
            'class teacher history' => ['history', true],
            'choose class teacher' => ['assign', true],
        ];
    }

    #[DataProvider('assignOnly')]
    public function test_assign_class_teachers_opens_exactly_its_own_routes(string $which, bool $allowed): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['assign_class_teachers']);
        $group = $this->classGroup($this->deptA);

        $response = $this->callClassGroupRoute($this->viceA, $which, $group);

        $allowed ? $this->assertTrue($response->status() < 400, "$which should be allowed, got {$response->status()}") : $response->assertForbidden();
    }

    #[DataProvider('classGroupRoutes')]
    public function test_a_group_of_another_department_is_always_refused(string $which): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups', 'assign_class_teachers']);
        $foreign = $this->classGroup($this->deptB);

        if ($which === 'index') {
            $this->callClassGroupRoute($this->viceA, 'index', $foreign)->assertOk()->assertDontSee('BetaDept');

            return;
        }
        if ($which === 'store') {
            $this->callClassGroupRoute($this->viceA, 'store', $foreign, ['department_id' => $this->deptB])->assertForbidden();
            $this->assertSame(1, DB::table('class_groups')->count());

            return;
        }

        $this->callClassGroupRoute($this->viceA, $which, $foreign)->assertForbidden();
        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
    }

    public function test_a_vice_hod_adds_edits_and_switches_class_groups_in_their_department(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups']);

        $this->actingAs($this->viceA)->post(route('class-groups.store'), [
            'academic_session_id' => $this->currentSessionId(), 'period_number' => 2, 'division' => 'a',
        ])->assertSessionHas('success');

        $group = DB::table('class_groups')->first();
        $this->assertSame($this->deptA, (int) $group->department_id, 'a single department is used without being asked');
        $this->assertSame('A', $group->division);

        $this->actingAs($this->viceA)->put(route('class-groups.update', $group->id), [
            'academic_session_id' => $this->currentSessionId(), 'period_number' => 3, 'division' => 'B',
        ])->assertSessionHas('success');
        $this->assertSame(3, (int) DB::table('class_groups')->where('id', $group->id)->value('period_number'));

        $this->actingAs($this->viceA)->post(route('class-groups.toggle', $group->id))->assertSessionHas('success');
        $this->assertSame(0, (int) DB::table('class_groups')->where('id', $group->id)->value('is_active'));

        $logs = DB::table('activity_logs')->where('user_id', $this->viceA->id)->count();
        $this->assertSame(3, $logs, 'the Vice HOD is named in the activity log');
    }

    public function test_a_vice_hod_assigns_a_class_teacher_of_their_department(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['assign_class_teachers']);
        $group = $this->classGroup($this->deptA);

        $this->actingAs($this->viceA)->post(route('class-groups.assign', $group), ['teacher_id' => $this->teacherA->id])->assertSessionHas('success');

        $this->assertSame($this->teacherA->id, (int) DB::table('class_teacher_assignments')->value('teacher_id'));
        $this->assertSame($this->viceA->id, (int) DB::table('class_teacher_assignments')->value('assigned_by'));
    }

    public function test_the_list_shows_only_the_permitted_departments_and_no_controls_without_manage_rights(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['assign_class_teachers']);
        $this->classGroup($this->deptA, null, 1, 'Q');
        $this->classGroup($this->deptB, null, 1, 'Q');

        $page = $this->actingAs($this->viceA)->get(route('class-groups.index'))->assertOk();

        $page->assertSee('AlphaDept')->assertDontSee('BetaDept');
        $page->assertDontSee('Add Class Group');
        $page->assertDontSee('>Save<', false);
        $page->assertDontSee('Deactivate');
        $page->assertSee('>Teacher</a>', false);
    }

    public function test_the_list_shows_edit_controls_but_no_teacher_button_without_assign_rights(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups']);
        $this->classGroup($this->deptA);

        $page = $this->actingAs($this->viceA)->get(route('class-groups.index'))->assertOk();

        $page->assertSee('Add Class Group')->assertSee('>Save<', false)->assertSee('Deactivate');
        $page->assertDontSee('>Teacher</a>', false);
    }

    public function test_rights_in_two_departments_show_both_and_can_be_narrowed(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups']);
        $this->addViceHod($this->viceA->id, $this->deptB, ['manage_class_groups']);
        $this->classGroup($this->deptA);
        $this->classGroup($this->deptB);
        $this->classGroup($this->deptC);

        $all = $this->actingAs($this->viceA)->get(route('class-groups.index'))->assertOk();
        $all->assertSee('AlphaDept')->assertSee('BetaDept')->assertDontSee('GammaDept');

        $only = $this->actingAs($this->viceA)->get(route('class-groups.index', ['department_id' => $this->deptB]))->assertOk();
        $only->assertSee('BetaDept')->assertDontSee('>AlphaDept</td>', false);

        $foreign = $this->actingAs($this->viceA)->get(route('class-groups.index', ['department_id' => $this->deptC]))->assertOk();
        $foreign->assertDontSee('GammaDept');
    }

    public function test_two_departments_need_a_choice_when_adding_a_class_group(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups']);
        $this->addViceHod($this->viceA->id, $this->deptB, ['manage_class_groups']);

        $this->actingAs($this->viceA)->post(route('class-groups.store'), ['academic_session_id' => $this->currentSessionId(), 'period_number' => 1])->assertSessionHasErrors('department_id');
        $this->actingAs($this->viceA)->post(route('class-groups.store'), ['department_id' => $this->deptB, 'academic_session_id' => $this->currentSessionId(), 'period_number' => 1])->assertSessionHas('success');
        $this->actingAs($this->viceA)->post(route('class-groups.store'), ['department_id' => $this->deptC, 'academic_session_id' => $this->currentSessionId(), 'period_number' => 1])->assertForbidden();

        $this->assertSame([$this->deptB], DB::table('class_groups')->pluck('department_id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_a_role_that_has_not_started_or_has_ended_opens_nothing(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups'], now()->addDay()->toDateTimeString());
        $this->actingAs($this->viceA)->get(route('class-groups.index'))->assertForbidden();

        $ended = $this->user('teacher', $this->deptA);
        $this->addViceHod($ended->id, $this->deptA, ['manage_class_groups'], now()->subDays(3)->toDateTimeString(), now()->subDay()->toDateTimeString());
        $this->actingAs($ended)->get(route('class-groups.index'))->assertForbidden();
    }

    public function test_ending_a_role_closes_the_screens_at_once(): void
    {
        $role = $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups', 'manage_teachers']);
        $this->actingAs($this->viceA)->get(route('class-groups.index'))->assertOk();
        $this->actingAs($this->viceA)->get(route('teacher.manage'))->assertOk();

        $this->actingAs($this->hodA)->post(route('vice-hods.end', $role), ['when' => 'now'])->assertSessionHas('success');

        $this->actingAs($this->viceA)->get(route('class-groups.index'))->assertForbidden();
        $this->actingAs($this->viceA)->get(route('teacher.manage'))->assertForbidden();
    }

    public function test_a_blocked_vice_hod_is_signed_out_instead_of_served(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_class_groups']);
        DB::table('users')->where('id', $this->viceA->id)->update(['status' => 'blacklisted']);

        $this->actingAs(User::find($this->viceA->id))->get(route('class-groups.index'))->assertRedirect(route('login'));
    }

    // =====================================================================
    // Teacher screens, opened to manage_teachers
    // =====================================================================

    public function test_a_vice_hod_with_manage_teachers_sees_only_their_departments_teachers(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);

        $page = $this->actingAs($this->viceA)->get(route('teacher.manage'))->assertOk();

        $page->assertSee('Amit')->assertDontSee('Bharat');
    }

    #[DataProvider('everyPermissionButManageTeachers')]
    public function test_other_permissions_do_not_open_teacher_management(string $permission): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, [$permission]);

        $this->actingAs($this->viceA)->get(route('teacher.manage'))->assertForbidden();
        $this->actingAs($this->viceA)->post(route('teacher.store'), ['first_name' => 'N', 'last_name' => 'T', 'email' => 'nt@example.test'])->assertForbidden();
        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->teacherA->id))->assertForbidden();
        $this->actingAs($this->viceA)->delete(route('teacher.delete', $this->teacherA->id))->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function everyPermissionButManageTeachers(): array
    {
        $names = array_values(array_diff(DepartmentAccess::PERMISSIONS, ['manage_teachers']));

        return array_combine($names, array_map(fn ($n) => [$n], $names));
    }

    public function test_a_vice_hod_adds_a_teacher_to_their_department_only(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);

        // A forged department_id changes nothing for someone who has just one department
        $this->actingAs($this->viceA)->post(route('teacher.store'), [
            'first_name' => 'New', 'last_name' => 'Person', 'email' => 'new.person@example.test', 'department_id' => $this->deptB,
        ])->assertSessionHas('success');

        $new = DB::table('users')->where('email', 'new.person@example.test')->first();
        $this->assertSame('teacher', $new->role);
        $this->assertSame($this->deptA, (int) $new->department_id);
        $this->assertSame('active', $new->status);
        $this->assertCount(1, $this->sentEmails());
    }

    public function test_a_vice_hod_can_bulk_upload_teachers_into_their_department(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $csv = "First,Middle,Last,Sem,Div,Email,Mobile\nUma,,Upload,,,uma.upload@example.test,\n";
        $file = UploadedFile::fake()->createWithContent('teachers.csv', $csv);

        $this->actingAs($this->viceA)->post(route('teacher.upload'), ['upload_file' => $file])->assertRedirect();

        $this->assertSame($this->deptA, (int) DB::table('users')->where('email', 'uma.upload@example.test')->value('department_id'));
    }

    public function test_a_vice_hod_resets_and_deletes_an_ordinary_teacher_of_their_department(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $oldHash = DB::table('users')->where('id', $this->teacherA->id)->value('password');

        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->teacherA->id))->assertSessionHas('success');
        $this->assertNotSame($oldHash, DB::table('users')->where('id', $this->teacherA->id)->value('password'));

        $this->actingAs($this->viceA)->delete(route('teacher.delete', $this->teacherA->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $this->teacherA->id]);
    }

    public function test_a_teacher_of_another_department_is_not_found(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $hash = DB::table('users')->where('id', $this->teacherB->id)->value('password');

        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->teacherB->id))->assertNotFound();
        $this->actingAs($this->viceA)->delete(route('teacher.delete', $this->teacherB->id))->assertNotFound();

        $this->assertSame($hash, DB::table('users')->where('id', $this->teacherB->id)->value('password'));
        $this->assertDatabaseHas('users', ['id' => $this->teacherB->id]);
    }

    public function test_a_vice_hod_cannot_touch_a_hod_a_student_or_the_super_admin_through_these_routes(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $student = $this->user('student', $this->deptA);

        foreach ([$this->hodA, $student, $this->superAdmin] as $other) {
            $this->actingAs($this->viceA)->post(route('teacher.reset', $other->id))->assertNotFound();
            $this->actingAs($this->viceA)->delete(route('teacher.delete', $other->id))->assertNotFound();
            $this->assertDatabaseHas('users', ['id' => $other->id]);
        }
    }

    // ---------- protecting teachers who hold Vice HOD rights ----------

    public function test_a_vice_hod_cannot_reset_or_delete_another_vice_hod(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $peer = $this->user('teacher', $this->deptA, ['first_name' => 'Peer']);
        $this->addViceHod($peer->id, $this->deptA, ['view_reports']);
        $hash = DB::table('users')->where('id', $peer->id)->value('password');
        $logs = $this->logCount();

        $message = 'This teacher holds Vice HOD rights, so only the HOD or the Super Admin can reset the password or delete the account.';
        $this->actingAs($this->viceA)->post(route('teacher.reset', $peer->id))->assertSessionHas('error', $message);
        // (the database would also refuse this delete; the message shows the rule itself said no)
        $this->actingAs($this->viceA)->delete(route('teacher.delete', $peer->id))->assertSessionHas('error', $message);

        $this->assertSame($hash, DB::table('users')->where('id', $peer->id)->value('password'));
        $this->assertDatabaseHas('users', ['id' => $peer->id]);
        $this->assertSame($logs, $this->logCount());
        $this->assertCount(0, $this->sentEmails());
    }

    public function test_a_vice_hod_cannot_reset_or_delete_themselves(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);

        $message = 'This teacher holds Vice HOD rights, so only the HOD or the Super Admin can reset the password or delete the account.';
        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->viceA->id))->assertSessionHas('error', $message);
        $this->actingAs($this->viceA)->delete(route('teacher.delete', $this->viceA->id))->assertSessionHas('error', $message);

        $this->assertDatabaseHas('users', ['id' => $this->viceA->id]);
    }

    public function test_a_teacher_with_an_upcoming_role_is_protected_too(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $this->addViceHod($this->teacherA->id, $this->deptA, ['view_reports'], now()->addDays(2)->toDateTimeString());

        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->teacherA->id))->assertSessionHas('error');
    }

    public function test_a_teacher_whose_current_role_has_a_planned_end_is_protected_until_it_ends(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $this->addViceHod($this->teacherA->id, $this->deptA, ['view_reports'], null, now()->addDays(10)->toDateTimeString());

        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->teacherA->id))->assertSessionHas('error');

        Carbon::setTestNow(now()->addDays(10));
        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->teacherA->id))->assertSessionHas('success');
    }

    public function test_a_teacher_with_rights_in_another_department_is_protected_too(): void
    {
        // teacherA lives in A but is Vice HOD of B: taking over their account would give them B's rights
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $this->addViceHod($this->teacherA->id, $this->deptB, ['manage_teachers']);

        $message = 'This teacher holds Vice HOD rights, so only the HOD or the Super Admin can reset the password or delete the account.';
        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->teacherA->id))->assertSessionHas('error', $message);
        $this->actingAs($this->viceA)->delete(route('teacher.delete', $this->teacherA->id))->assertSessionHas('error', $message);
        $this->assertDatabaseHas('users', ['id' => $this->teacherA->id]);
    }

    public function test_a_teacher_whose_role_has_ended_or_was_cancelled_is_not_protected(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $this->addViceHod($this->teacherA->id, $this->deptA, ['view_reports'], now()->subDays(9)->toDateTimeString(), now()->subDays(2)->toDateTimeString());
        $cancelled = $this->user('teacher', $this->deptA);
        $start = now()->addDays(5)->toDateTimeString();
        $this->addViceHod($cancelled->id, $this->deptA, ['view_reports'], $start, $start);

        $this->actingAs($this->viceA)->post(route('teacher.reset', $this->teacherA->id))->assertSessionHas('success');
        $this->actingAs($this->viceA)->post(route('teacher.reset', $cancelled->id))->assertSessionHas('success');
    }

    public function test_the_hod_and_super_admin_can_still_reset_and_delete_a_vice_hod(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $other = $this->user('teacher', $this->deptA);
        $this->addViceHod($other->id, $this->deptA, ['view_reports']);

        $this->actingAs($this->hodA)->post(route('teacher.reset', $this->viceA->id))->assertSessionHas('success');
        // A teacher with role history is kept by the database (RESTRICT), and the screen says so.
        $this->actingAs($this->hodA)->delete(route('teacher.delete', $other->id))->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_the_list_hides_the_buttons_for_protected_teachers_only_for_a_vice_hod(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $peer = $this->user('teacher', $this->deptA, ['first_name' => 'Peer']);
        $this->addViceHod($peer->id, $this->deptA, ['view_reports']);

        $forVice = $this->actingAs($this->viceA)->get(route('teacher.manage'))->assertOk();
        $forVice->assertDontSee(route('teacher.reset', $peer->id), false)->assertDontSee(route('teacher.delete', $peer->id), false);
        $forVice->assertSee(route('teacher.reset', $this->teacherA->id), false);
        $forVice->assertSee('Vice HOD (HOD only)');

        $forHod = $this->actingAs($this->hodA)->get(route('teacher.manage'))->assertOk();
        $forHod->assertSee(route('teacher.reset', $peer->id), false)->assertDontSee('Vice HOD (HOD only)');
    }

    // ---------- a Vice HOD with two departments ----------

    private function viceInTwoDepartments(): User
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['manage_teachers']);
        $this->addViceHod($this->viceA->id, $this->deptB, ['manage_teachers']);

        return $this->viceA;
    }

    public function test_two_departments_open_on_the_first_and_can_be_switched(): void
    {
        $vice = $this->viceInTwoDepartments();

        $first = $this->actingAs($vice)->get(route('teacher.manage'))->assertOk();
        $first->assertSee('Amit')->assertDontSee('Bharat')->assertSee('name="department_id"', false);

        $second = $this->actingAs($vice)->get(route('teacher.manage', ['department_id' => $this->deptB]))->assertOk();
        $second->assertSee('Bharat')->assertDontSee('Amit');
    }

    public function test_a_department_the_vice_hod_does_not_hold_is_refused(): void
    {
        $vice = $this->viceInTwoDepartments();

        $this->actingAs($vice)->get(route('teacher.manage', ['department_id' => $this->deptC]))->assertForbidden();
    }

    public function test_adding_a_teacher_with_two_departments_needs_a_choice(): void
    {
        $vice = $this->viceInTwoDepartments();
        $payload = ['first_name' => 'New', 'last_name' => 'Person', 'email' => 'two.dept@example.test'];

        $this->actingAs($vice)->post(route('teacher.store'), $payload)->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'two.dept@example.test']);

        $this->actingAs($vice)->post(route('teacher.store'), $payload + ['department_id' => $this->deptC])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'two.dept@example.test']);

        $this->actingAs($vice)->post(route('teacher.store'), $payload + ['department_id' => $this->deptB])->assertSessionHas('success');
        $this->assertSame($this->deptB, (int) DB::table('users')->where('email', 'two.dept@example.test')->value('department_id'));
    }

    public function test_resetting_works_in_any_of_the_departments_without_a_choice(): void
    {
        $vice = $this->viceInTwoDepartments();

        $this->actingAs($vice)->post(route('teacher.reset', $this->teacherB->id))->assertSessionHas('success');
        $this->actingAs($vice)->post(route('teacher.reset', $this->user('teacher', $this->deptC)->id))->assertNotFound();
    }

    // ---------- the HOD is exactly as before ----------

    public function test_the_hod_screens_still_work_and_a_forged_department_changes_nothing(): void
    {
        $this->actingAs($this->hodA)->get(route('teacher.manage', ['department_id' => $this->deptB]))->assertOk()->assertSee('Amit')->assertDontSee('Bharat');
        $this->actingAs($this->hodA)->get(route('class-groups.index', ['department_id' => $this->deptB]))->assertOk();

        $this->actingAs($this->hodA)->post(route('teacher.store'), [
            'first_name' => 'H', 'last_name' => 'Added', 'email' => 'hod.added@example.test', 'department_id' => $this->deptB,
        ])->assertSessionHas('success');
        $this->assertSame($this->deptA, (int) DB::table('users')->where('email', 'hod.added@example.test')->value('department_id'));
    }

    public function test_the_super_admin_is_still_kept_out_of_teacher_management(): void
    {
        $this->actingAs($this->superAdmin)->get(route('teacher.manage'))->assertForbidden();
    }

    // ---------- the new check on its own (no role middleware in front of it) ----------

    private function passesCheck(?User $user, string ...$permissions): bool
    {
        $request = \Illuminate\Http\Request::create('/anything');
        $request->setUserResolver(fn () => $user);

        try {
            (new \App\Http\Middleware\EnsureDepartmentPermission())->handle($request, fn () => response('ok'), ...$permissions);

            return true;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());

            return false;
        }
    }

    public function test_the_check_lets_the_super_admin_and_hod_through_and_refuses_everyone_else_alone(): void
    {
        $this->assertTrue($this->passesCheck($this->superAdmin, 'manage_teachers'));
        $this->assertTrue($this->passesCheck($this->hodA, 'manage_teachers'));
        $this->assertTrue($this->passesCheck($this->user('admin'), 'manage_teachers'), 'a HOD with no department still gets the controller\'s own message');

        $this->assertFalse($this->passesCheck($this->user('student', $this->deptA), 'manage_teachers'));
        $this->assertFalse($this->passesCheck(null, 'manage_teachers'));
        $this->assertFalse($this->passesCheck($this->teacherA, 'manage_teachers'));
    }

    public function test_the_check_for_a_teacher_needs_one_of_the_listed_permissions(): void
    {
        $this->addViceHod($this->viceA->id, $this->deptA, ['assign_class_teachers']);

        $this->assertTrue($this->passesCheck($this->viceA, 'manage_class_groups', 'assign_class_teachers'));
        $this->assertTrue($this->passesCheck($this->viceA, 'assign_class_teachers'));
        $this->assertFalse($this->passesCheck($this->viceA, 'manage_class_groups'));
        $this->assertFalse($this->passesCheck($this->viceA, 'manage_teachers', 'view_reports'));
    }

    public function test_students_are_refused_by_the_new_check(): void
    {
        $student = $this->user('student', $this->deptA);

        $this->actingAs($student)->get(route('class-groups.index'))->assertForbidden();
        $this->actingAs($student)->get(route('teacher.manage'))->assertForbidden();
    }
}
