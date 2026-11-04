<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class SetupAndDashboardTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    public function test_dashboard_redirects_to_setup_until_setup_is_done(): void
    {
        $this->seedCollege(setupDone: false);
        $su = $this->user('super_admin');

        $this->actingAs($su)->get(route('dashboard'))->assertRedirect(route('setup.form'));
    }

    public function test_dashboard_does_not_crash_without_college_settings_row(): void
    {
        $su = $this->user('super_admin');

        $this->actingAs($su)->get(route('dashboard'))->assertRedirect(route('setup.form'));
    }

    public function test_setup_saves_college_details(): void
    {
        $this->seedCollege(setupDone: false);
        $su = $this->user('super_admin');

        $this->actingAs($su)->post(route('setup.save'), ['college_name' => 'ABC College', 'address' => 'Nashik'])
            ->assertRedirect(route('dashboard'));

        $row = DB::table('college_settings')->first();
        $this->assertSame('ABC College', $row->college_name);
        $this->assertTrue((bool) $row->setup_completed);
        $this->assertSame(1, DB::table('college_settings')->count());
    }

    public function test_setup_creates_the_row_if_it_is_missing(): void
    {
        $su = $this->user('super_admin');

        $this->actingAs($su)->post(route('setup.save'), ['college_name' => 'ABC College', 'address' => 'Nashik'])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(1, DB::table('college_settings')->count());
        $this->assertTrue((bool) DB::table('college_settings')->value('setup_completed'));
    }

    public function test_setup_validates_input(): void
    {
        $this->seedCollege(setupDone: false);
        $su = $this->user('super_admin');

        $this->actingAs($su)->post(route('setup.save'), ['college_name' => '', 'address' => ''])
            ->assertSessionHasErrors(['college_name', 'address']);
        $this->assertFalse((bool) DB::table('college_settings')->value('setup_completed'));
    }

    public function test_admin_cannot_change_college_setup(): void
    {
        $this->seedCollege(setupDone: false);
        $admin = $this->user('admin', $this->dept());

        $this->actingAs($admin)->post(route('setup.save'), ['college_name' => 'Hacked', 'address' => 'X'])->assertForbidden();
        $this->assertNull(DB::table('college_settings')->value('college_name'));
    }

    public function test_super_admin_sees_dashboard_and_admin_is_redirected_to_theirs(): void
    {
        $this->seedCollege();
        $su = $this->user('super_admin');
        $admin = $this->user('admin', $this->dept());

        $this->actingAs($su)->get(route('dashboard'))->assertOk()->assertSee('Dashboard Overview');
        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('2024-2025');
    }

    public function test_activity_logs_are_scoped_by_role(): void
    {
        $this->seedCollege();
        $deptA = $this->dept('A');
        $deptB = $this->dept('B');
        $su = $this->user('super_admin');
        $adminA = $this->user('admin', $deptA);
        $teacherA = $this->user('teacher', $deptA);
        $teacherB = $this->user('teacher', $deptB);

        foreach ([[$su, 'SU-ACTION'], [$teacherA, 'A-ACTION'], [$teacherB, 'B-ACTION']] as [$u, $action]) {
            DB::table('activity_logs')->insert(['user_id' => $u->id, 'action' => $action, 'ip_address' => '127.0.0.1', 'created_at' => now()]);
        }

        $this->actingAs($su)->get(route('admin.logs'))->assertSee('SU-ACTION')->assertSee('A-ACTION')->assertSee('B-ACTION');
        $this->actingAs($adminA)->get(route('admin.logs'))->assertSee('A-ACTION')->assertDontSee('SU-ACTION')->assertDontSee('B-ACTION');
    }
}
