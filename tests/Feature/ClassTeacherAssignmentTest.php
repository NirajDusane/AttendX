<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class ClassTeacherAssignmentTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private $su;
    private $hod;
    private int $bca;
    private int $mca;
    private int $group;
    private $amit;
    private $rahul;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCollege();
        $this->bca = $this->course('BCA', 3);
        $this->mca = $this->course('MCA', 2);
        $this->su = $this->user('super_admin', null, ['first_name' => 'Sunita', 'last_name' => 'Root']);
        $this->hod = $this->user('admin', $this->bca, ['first_name' => 'Hari', 'last_name' => 'Head']);
        $this->amit = $this->user('teacher', $this->bca, ['first_name' => 'Amit', 'last_name' => 'Shah']);
        $this->rahul = $this->user('teacher', $this->bca, ['first_name' => 'Rahul', 'last_name' => 'Patil']);
        $this->group = $this->classGroup($this->bca, null, 3, 'A');
    }

    private function assign($teacher, ?int $groupId = null, $actor = null)
    {
        return $this->actingAs($actor ?? $this->su)
            ->post(route('class-groups.assign', $groupId ?? $this->group), ['teacher_id' => $teacher->id]);
    }

    private function openCount(?int $groupId = null): int
    {
        return DB::table('class_teacher_assignments')
            ->where('class_group_id', $groupId ?? $this->group)
            ->whereNull('ended_at')
            ->count();
    }

    private function assertDbRejects(callable $statement): void
    {
        try {
            $statement();
        } catch (QueryException) {
            $this->addToAssertionCount(1);
            return;
        }

        $this->fail('The database accepted a row it must refuse.');
    }

    // ---------- 13: first assignment ----------

    public function test_a_valid_class_teacher_can_be_assigned(): void
    {
        $this->assign($this->amit)->assertSessionHas('success');

        $this->assertDatabaseHas('class_teacher_assignments', [
            'class_group_id' => $this->group,
            'teacher_id' => $this->amit->id,
            'ended_at' => null,
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Assigned class teacher: Amit Shah to BCA - Semester 3 - Division A (2024-2025)']);
    }

    // ---------- 14-16: replace, keep history, only one active ----------

    public function test_replacing_a_teacher_closes_the_old_assignment_and_keeps_it(): void
    {
        $this->assign($this->amit)->assertSessionHas('success');
        $this->assign($this->rahul)->assertSessionHas('success');

        $rows = DB::table('class_teacher_assignments')->where('class_group_id', $this->group)->orderBy('id')->get();
        $this->assertCount(2, $rows); // nothing was deleted or overwritten

        $this->assertSame($this->amit->id, (int) $rows[0]->teacher_id);
        $this->assertNotNull($rows[0]->ended_at);
        $this->assertSame($this->rahul->id, (int) $rows[1]->teacher_id);
        $this->assertNull($rows[1]->ended_at);

        $this->assertDatabaseHas('activity_logs', ['action' => 'Ended class teacher assignment: Amit Shah for BCA - Semester 3 - Division A (2024-2025)']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Replaced class teacher: Amit Shah with Rahul Patil for BCA - Semester 3 - Division A (2024-2025)']);
    }

    public function test_only_one_assignment_is_active_after_many_changes(): void
    {
        $this->assign($this->amit);
        $this->assign($this->rahul);
        $this->assign($this->amit); // an earlier teacher can come back
        $this->assign($this->rahul);

        $this->assertSame(1, $this->openCount());
        $this->assertSame(4, DB::table('class_teacher_assignments')->where('class_group_id', $this->group)->count());
        $this->assertSame($this->rahul->id, (int) DB::table('class_teacher_assignments')->where('class_group_id', $this->group)->whereNull('ended_at')->value('teacher_id'));
    }

    public function test_the_current_teacher_cannot_be_assigned_again(): void
    {
        $this->assign($this->amit);
        $this->assign($this->amit)->assertSessionHasErrors('teacher_id');

        $this->assertSame(1, DB::table('class_teacher_assignments')->count());
    }

    // ---------- 17: one teacher, many class groups ----------

    public function test_the_same_teacher_can_be_class_teacher_of_several_groups(): void
    {
        $second = $this->classGroup($this->bca, null, 3, 'B');
        $third = $this->classGroup($this->bca, null, 5, null);

        $this->assign($this->amit)->assertSessionHas('success');
        $this->assign($this->amit, $second)->assertSessionHas('success');
        $this->assign($this->amit, $third)->assertSessionHas('success');

        $this->assertSame(3, DB::table('class_teacher_assignments')->where('teacher_id', $this->amit->id)->whereNull('ended_at')->count());
    }

    // ---------- 18-19: eligibility ----------

    public function test_a_teacher_from_another_department_is_rejected(): void
    {
        $outsider = $this->user('teacher', $this->mca);

        $this->assign($outsider)->assertSessionHasErrors('teacher_id');
        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
    }

    public function test_an_inactive_teacher_is_rejected(): void
    {
        foreach (['alumni', 'blacklisted'] as $status) {
            $teacher = $this->user('teacher', $this->bca, ['status' => $status]);

            $this->assign($teacher)->assertSessionHasErrors('teacher_id');
        }

        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
    }

    public function test_only_teachers_can_be_class_teachers(): void
    {
        $this->assign($this->hod)->assertSessionHasErrors('teacher_id');
        $this->assign($this->user('student', $this->bca))->assertSessionHasErrors('teacher_id');
        $this->actingAs($this->su)->post(route('class-groups.assign', $this->group), ['teacher_id' => 999999])->assertSessionHasErrors('teacher_id');

        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
    }

    public function test_an_inactive_class_group_takes_no_new_teacher(): void
    {
        DB::table('class_groups')->where('id', $this->group)->update(['is_active' => false]);

        $this->assign($this->amit)->assertSessionHasErrors('teacher_id');
        $this->assertSame(0, DB::table('class_teacher_assignments')->count());
    }

    public function test_deactivating_a_group_keeps_its_class_teacher(): void
    {
        $this->assign($this->amit);
        $this->actingAs($this->su)->post(route('class-groups.toggle', $this->group))->assertSessionHas('success');

        $this->assertSame(1, $this->openCount());
    }

    // ---------- 20: dates and who did it ----------

    public function test_assignment_dates_and_assigned_by_are_recorded(): void
    {
        $this->assign($this->amit, null, $this->su);
        $this->assign($this->rahul, null, $this->hod);

        $old = DB::table('class_teacher_assignments')->where('teacher_id', $this->amit->id)->first();
        $new = DB::table('class_teacher_assignments')->where('teacher_id', $this->rahul->id)->first();

        $this->assertSame($this->su->id, (int) $old->assigned_by);
        $this->assertSame($this->hod->id, (int) $new->assigned_by);
        $this->assertNotNull($old->assigned_at);
        $this->assertSame($old->ended_at, $new->assigned_at); // the old one ends exactly when the new one starts
        $this->assertNull($new->ended_at);
    }

    public function test_history_survives_when_the_person_who_assigned_is_deleted(): void
    {
        $this->assign($this->amit, null, $this->hod);
        DB::table('users')->where('id', $this->hod->id)->delete();

        $this->assertDatabaseHas('class_teacher_assignments', ['teacher_id' => $this->amit->id, 'assigned_by' => null]);
    }

    // ---------- 21-22: rollback and concurrency ----------

    public function test_a_failure_part_way_rolls_back_everything(): void
    {
        $this->assign($this->amit)->assertSessionHas('success');
        $before = DB::table('class_teacher_assignments')->get();

        // make the activity log write fail, which happens after the old row was closed and the new row added
        DB::beforeExecuting(function ($query) {
            if (str_contains($query, 'activity_logs')) {
                throw new \RuntimeException('log failed');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->assign($this->rahul);
            $this->fail('The failure should have reached the test.');
        } catch (\RuntimeException $e) {
            $this->assertSame('log failed', $e->getMessage());
        }

        $after = DB::table('class_teacher_assignments')->get();
        $this->assertCount(1, $after);                       // no new row
        $this->assertEquals($before->all(), $after->all());   // old row untouched, still open
        $this->assertSame(1, $this->openCount());
    }

    public function test_database_refuses_a_second_open_assignment_for_one_group(): void
    {
        $this->addAssignment($this->group, $this->amit->id);

        $this->assertDbRejects(fn () => $this->addAssignment($this->group, $this->rahul->id));
        $this->assertDbRejects(fn () => $this->addAssignment($this->group, $this->amit->id));

        // closed rows are history and may pile up; another group may have its own open row
        $this->addAssignment($this->group, $this->rahul->id, now()->subDays(5)->toDateTimeString(), now()->subDays(4)->toDateTimeString());
        $this->addAssignment($this->group, $this->rahul->id, now()->subDays(3)->toDateTimeString(), now()->subDays(2)->toDateTimeString());
        $this->addAssignment($this->classGroup($this->bca, null, 4), $this->amit->id);

        $this->assertSame(1, $this->openCount());
    }

    public function test_a_clashing_request_that_gets_past_the_checks_is_stopped_by_the_database(): void
    {
        $this->assign($this->amit);
        $groupId = $this->group;
        $racer = $this->rahul;
        $armed = true;

        // Just before our insert, another "request" opens an assignment for the same group
        DB::beforeExecuting(function ($query) use (&$armed, $groupId, $racer) {
            if ($armed && str_starts_with($query, 'insert into `class_teacher_assignments`')) {
                $armed = false;
                $this->addAssignment($groupId, $racer->id);
            }
        });

        $third = $this->user('teacher', $this->bca, ['first_name' => 'Tina', 'last_name' => 'Kale']);
        $this->assign($third)->assertSessionHas('error');

        // the whole attempt was undone: Amit is still the single open class teacher
        $this->assertSame(1, $this->openCount());
        $this->assertSame($this->amit->id, (int) DB::table('class_teacher_assignments')->whereNull('ended_at')->value('teacher_id'));
        $this->assertSame(1, DB::table('class_teacher_assignments')->count());
    }

    public function test_end_date_cannot_be_before_start_date(): void
    {
        $this->assertDbRejects(fn () => $this->addAssignment($this->group, $this->amit->id, '2026-06-10 10:00:00', '2026-06-09 10:00:00'));
    }

    public function test_database_keeps_assignment_history_safe(): void
    {
        $this->assign($this->amit);

        $this->assertDbRejects(fn () => DB::table('class_groups')->where('id', $this->group)->delete());
        $this->assertDbRejects(fn () => DB::table('users')->where('id', $this->amit->id)->delete());
        $this->assertDbRejects(fn () => $this->addAssignment(999999, $this->amit->id));
        $this->assertDbRejects(fn () => $this->addAssignment($this->group, 999999));

        $this->assertSame(1, DB::table('class_teacher_assignments')->count());
    }

    // ---------- history page ----------

    public function test_history_page_shows_current_and_previous_teachers_in_ist(): void
    {
        $old = $this->addAssignment($this->group, $this->amit->id, '2026-06-01 20:00:00', '2026-12-31 10:00:00', $this->su->id);
        $this->addAssignment($this->group, $this->rahul->id, '2026-12-31 10:00:00', null, $this->hod->id);

        $response = $this->actingAs($this->su)->get(route('class-groups.history', $this->group));

        $response->assertOk()
            ->assertSee('Amit Shah')->assertSee('Rahul Patil')
            ->assertSee('Previous')->assertSee('Active')
            ->assertSee('02-06-2026 01:30')      // 01-06 20:00 UTC is 02-06 01:30 IST
            ->assertSee('31-12-2026 15:30')
            ->assertSee('Sunita Root')->assertSee('Hari Head');

        $this->assertNotNull($old);
    }

    public function test_history_page_offers_only_eligible_teachers(): void
    {
        $this->user('teacher', $this->mca, ['first_name' => 'Outsider', 'last_name' => 'Other']);
        $this->user('teacher', $this->bca, ['first_name' => 'Gone', 'last_name' => 'Alumnus', 'status' => 'alumni']);
        $this->addAssignment($this->group, $this->amit->id);

        $teachers = $this->actingAs($this->su)->get(route('class-groups.history', $this->group))->viewData('eligibleTeachers');

        $this->assertSame(['Rahul'], $teachers->pluck('first_name')->all()); // not Amit (current), not the other department, not inactive
    }

    // ---------- teacher deletion guard (Phase 1 screen) ----------

    public function test_a_teacher_with_class_teacher_history_cannot_be_deleted(): void
    {
        $this->addAssignment($this->group, $this->amit->id, now()->subDays(5)->toDateTimeString(), now()->subDays(4)->toDateTimeString());

        $this->actingAs($this->hod)->delete(route('teacher.delete', $this->amit->id))->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->amit->id]);
        $this->assertSame(1, DB::table('class_teacher_assignments')->count());

        // a teacher with no history can still be deleted as before
        $this->actingAs($this->hod)->delete(route('teacher.delete', $this->rahul->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $this->rahul->id]);
    }
}
