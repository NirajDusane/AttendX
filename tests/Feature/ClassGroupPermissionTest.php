<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class ClassGroupPermissionTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private int $deptA;
    private int $deptB;
    private int $groupA;
    private int $groupB;
    private $su;
    private $hodA;
    private $hodB;
    private $teacherA;
    private $teacherB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCollege();
        $this->deptA = $this->course('BCA', 3);
        $this->deptB = $this->course('MCA', 2);
        $this->groupA = $this->classGroup($this->deptA, null, 3, 'A');
        $this->groupB = $this->classGroup($this->deptB, null, 2, 'A');

        $this->su = $this->user('super_admin');
        $this->hodA = $this->user('admin', $this->deptA);
        $this->hodB = $this->user('admin', $this->deptB);
        $this->teacherA = $this->user('teacher', $this->deptA, ['first_name' => 'Amit', 'last_name' => 'Shah']);
        $this->teacherB = $this->user('teacher', $this->deptB, ['first_name' => 'Bharat', 'last_name' => 'Kulkarni']);
    }

    // ---------- 23: Super Admin ----------

    public function test_super_admin_has_full_access_to_every_department(): void
    {
        $this->actingAs($this->su)->get(route('class-groups.index'))->assertOk()->assertSee('BCA')->assertSee('MCA');

        foreach ([[$this->groupA, $this->teacherA], [$this->groupB, $this->teacherB]] as [$group, $teacher]) {
            $this->actingAs($this->su)->get(route('class-groups.history', $group))->assertOk();
            $this->actingAs($this->su)->post(route('class-groups.assign', $group), ['teacher_id' => $teacher->id])->assertSessionHas('success');
            $this->actingAs($this->su)->post(route('class-groups.toggle', $group))->assertSessionHas('success');
        }

        $this->actingAs($this->su)->post(route('class-groups.store'), [
            'department_id' => $this->deptB,
            'academic_session_id' => $this->currentSessionId(),
            'period_number' => 1,
        ])->assertSessionHas('success');

        $this->assertSame(2, DB::table('class_teacher_assignments')->count());
    }

    // ---------- 24-25: HOD ----------

    public function test_hod_only_sees_their_own_departments_class_groups(): void
    {
        $page = $this->actingAs($this->hodA)->get(route('class-groups.index'));
        $page->assertOk();
        $this->assertSame([$this->groupA], $page->viewData('classGroups')->pluck('id')->all());

        // trying to widen the list with a filter changes nothing
        $page = $this->actingAs($this->hodA)->get(route('class-groups.index', ['department_id' => $this->deptB]));
        $this->assertSame([$this->groupA], $page->viewData('classGroups')->pluck('id')->all());
        $this->assertSame([$this->deptA], $page->viewData('departments')->pluck('id')->all());
    }

    public function test_hod_can_manage_own_department(): void
    {
        $this->actingAs($this->hodA)->post(route('class-groups.store'), [
            'academic_session_id' => $this->currentSessionId(),
            'period_number' => 5,
            'division' => 'B',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('class_groups', ['department_id' => $this->deptA, 'period_number' => 5, 'division' => 'B']);

        $this->actingAs($this->hodA)->put(route('class-groups.update', $this->groupA), [
            'academic_session_id' => $this->currentSessionId(), 'period_number' => 4, 'division' => 'A',
        ])->assertSessionHas('success');

        $this->actingAs($this->hodA)->post(route('class-groups.assign', $this->groupA), ['teacher_id' => $this->teacherA->id])->assertSessionHas('success');
        $this->actingAs($this->hodA)->get(route('class-groups.history', $this->groupA))->assertOk()->assertSee('Amit Shah');
        $this->actingAs($this->hodA)->post(route('class-groups.toggle', $this->groupA))->assertSessionHas('success');
    }

    public function test_hod_gets_403_on_another_departments_class_group(): void
    {
        $before = DB::table('class_groups')->where('id', $this->groupB)->first();

        $this->actingAs($this->hodA)->get(route('class-groups.history', $this->groupB))->assertForbidden();
        $this->actingAs($this->hodA)->put(route('class-groups.update', $this->groupB), [
            'academic_session_id' => $this->currentSessionId(), 'period_number' => 1, 'division' => 'Z',
        ])->assertForbidden();
        $this->actingAs($this->hodA)->post(route('class-groups.toggle', $this->groupB))->assertForbidden();
        $this->actingAs($this->hodA)->post(route('class-groups.assign', $this->groupB), ['teacher_id' => $this->teacherB->id])->assertForbidden();
        $this->actingAs($this->hodA)->post(route('class-groups.assign', $this->groupB), ['teacher_id' => $this->teacherA->id])->assertForbidden();

        $this->assertEquals($before, DB::table('class_groups')->where('id', $this->groupB)->first());
        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
    }

    public function test_hod_cannot_create_a_class_group_in_another_department(): void
    {
        $this->actingAs($this->hodA)->post(route('class-groups.store'), [
            'department_id' => $this->deptB,
            'academic_session_id' => $this->currentSessionId(),
            'period_number' => 1,
        ])->assertForbidden();

        $this->assertSame(1, DB::table('class_groups')->where('department_id', $this->deptB)->count());
    }

    public function test_hod_cannot_assign_a_teacher_from_another_department(): void
    {
        $this->actingAs($this->hodA)->post(route('class-groups.assign', $this->groupA), ['teacher_id' => $this->teacherB->id])
            ->assertSessionHasErrors('teacher_id');

        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
    }

    // ---------- 26-27: Teacher ----------

    public function test_teacher_cannot_use_any_management_route(): void
    {
        $this->actingAs($this->teacherA)->get(route('class-groups.index'))->assertForbidden();
        $this->actingAs($this->teacherA)->get(route('class-groups.history', $this->groupA))->assertForbidden();
        $this->actingAs($this->teacherA)->post(route('class-groups.store'), ['academic_session_id' => 1, 'period_number' => 1])->assertForbidden();
        $this->actingAs($this->teacherA)->put(route('class-groups.update', $this->groupA), [])->assertForbidden();
        $this->actingAs($this->teacherA)->post(route('class-groups.toggle', $this->groupA))->assertForbidden();
        $this->actingAs($this->teacherA)->post(route('class-groups.assign', $this->groupA), ['teacher_id' => $this->teacherA->id])->assertForbidden();

        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
        $this->assertDatabaseHas('class_groups', ['id' => $this->groupA, 'is_active' => 1]);
    }

    public function test_teacher_sees_only_their_own_assignments(): void
    {
        $colleague = $this->user('teacher', $this->deptA, ['first_name' => 'Colleague', 'last_name' => 'Secret']);
        $second = $this->classGroup($this->deptA, null, 5, 'B');

        $this->addAssignment($this->groupA, $colleague->id, '2026-01-10 04:00:00', '2026-03-10 04:00:00');
        $this->addAssignment($this->groupA, $this->teacherA->id, '2026-03-10 04:00:00');
        $this->addAssignment($second, $colleague->id, '2026-01-10 04:00:00');

        $page = $this->actingAs($this->teacherA)->get(route('my-class-groups'));

        $page->assertOk()
            ->assertSee('10-03-2026')                 // own assignment
            ->assertDontSee('Colleague')              // other teachers are never shown
            ->assertDontSee('Secret')
            ->assertDontSee('MCA');                   // other department's groups are not listed

        $groups = $page->viewData('classGroups');
        $this->assertCount(2, $groups);
        $this->assertCount(1, $groups->firstWhere('id', $this->groupA)->assignments);
        $this->assertSame($this->teacherA->id, (int) $groups->firstWhere('id', $this->groupA)->assignments[0]->teacher_id);
        $this->assertCount(0, $groups->firstWhere('id', $second)->assignments);
    }

    public function test_teacher_without_a_department_sees_nothing(): void
    {
        $loner = $this->user('teacher', null);

        $this->actingAs($loner)->get(route('my-class-groups'))->assertOk()->assertSee('No class groups found');
    }

    // ---------- 28-29: Student ----------

    public function test_student_sees_only_their_own_class_and_class_teacher(): void
    {
        $other = $this->classGroup($this->deptA, null, 3, 'B');
        $this->addAssignment($this->groupA, $this->teacherA->id);
        $this->addAssignment($other, $this->user('teacher', $this->deptA, ['first_name' => 'Zed', 'last_name' => 'Other'])->id);

        $student = $this->user('student', $this->deptA);
        $this->studentDetails($student, $this->deptA, 3, 'a');

        $page = $this->actingAs($student)->get(route('my-class'));

        $page->assertOk()
            ->assertSee('Semester 3 - Division A')
            ->assertSee('Amit Shah')          // own class teacher
            ->assertDontSee('Zed')            // the other division's teacher
            ->assertDontSee('Division B');
        $this->assertSame($this->groupA, $page->viewData('group')->id);
    }

    public function test_student_in_a_class_without_a_group_gets_a_polite_message(): void
    {
        $student = $this->user('student', $this->deptA);
        $this->studentDetails($student, $this->deptA, 6, null); // no such class group

        $this->actingAs($student)->get(route('my-class'))->assertOk()->assertSee('not in a class group yet');

        $noRecord = $this->user('student', $this->deptA);
        $this->actingAs($noRecord)->get(route('my-class'))->assertOk()->assertSee('not in a class group yet');
    }

    public function test_student_without_a_class_teacher_sees_that_none_is_assigned(): void
    {
        $student = $this->user('student', $this->deptA);
        $this->studentDetails($student, $this->deptA, 3, 'A');

        $this->actingAs($student)->get(route('my-class'))->assertOk()->assertSee('Not assigned yet');
    }

    public function test_student_only_sees_a_group_in_the_current_session(): void
    {
        $oldSession = $this->makeSession('2020-2021');
        $this->classGroup($this->deptA, $oldSession, 5, 'A');

        $student = $this->user('student', $this->deptA);
        $this->studentDetails($student, $this->deptA, 5, 'A'); // only an old-session group exists for 5-A

        $this->assertNull($this->actingAs($student)->get(route('my-class'))->viewData('group'));
    }

    public function test_student_cannot_use_management_or_teacher_routes(): void
    {
        $student = $this->user('student', $this->deptA);

        $this->actingAs($student)->get(route('class-groups.index'))->assertForbidden();
        $this->actingAs($student)->get(route('class-groups.history', $this->groupA))->assertForbidden();
        $this->actingAs($student)->post(route('class-groups.assign', $this->groupA), ['teacher_id' => $this->teacherA->id])->assertForbidden();
        $this->actingAs($student)->get(route('my-class-groups'))->assertForbidden();
    }

    public function test_teacher_and_hod_cannot_open_the_student_page(): void
    {
        $this->actingAs($this->teacherA)->get(route('my-class'))->assertForbidden();
        $this->actingAs($this->hodA)->get(route('my-class'))->assertForbidden();
        $this->actingAs($this->hodA)->get(route('my-class-groups'))->assertForbidden();
    }

    // ---------- 30: Guest ----------

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('class-groups.index'))->assertRedirect(route('login'));
        $this->get(route('class-groups.history', $this->groupA))->assertRedirect(route('login'));
        $this->post(route('class-groups.store'), [])->assertRedirect(route('login'));
        $this->put(route('class-groups.update', $this->groupA), [])->assertRedirect(route('login'));
        $this->post(route('class-groups.toggle', $this->groupA))->assertRedirect(route('login'));
        $this->post(route('class-groups.assign', $this->groupA), [])->assertRedirect(route('login'));
        $this->get(route('my-class-groups'))->assertRedirect(route('login'));
        $this->get(route('my-class'))->assertRedirect(route('login'));
    }

    // ---------- sidebar ----------

    public function test_sidebar_link_shows_for_super_admin_and_hod_only(): void
    {
        $this->actingAs($this->su)->get(route('dashboard'))->assertSee(route('class-groups.index'));
        $this->actingAs($this->hodA)->get(route('admin.dashboard'))->assertSee(route('class-groups.index'));
        $this->actingAs($this->teacherA)->get(route('my-class-groups'))->assertDontSee(route('class-groups.index'));
    }

    // ---------- activity log screen stays scoped ----------

    public function test_class_group_activity_is_logged_with_the_acting_user(): void
    {
        $this->actingAs($this->hodA)->post(route('class-groups.toggle', $this->groupA));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->hodA->id,
            'action' => 'Deactivated class group: BCA - Semester 3 - Division A (2024-2025)',
        ]);
    }
}
